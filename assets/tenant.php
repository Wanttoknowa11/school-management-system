<?php
/**
 * School (tenant) helpers.
 *
 * Every signed-in user belongs to exactly one school. The school is resolved
 * once at login and kept in the session, so pages can scope their queries with
 * `school_id = b44_school_id()` and print the school's own name/currency
 * instead of a hard-coded one.
 */

if (!function_exists('b44_school_id')) {

    /** Id of the school the current session works in. Falls back to school 1. */
    function b44_school_id(): int
    {
        if (isset($_SESSION['school_id']) && (int) $_SESSION['school_id'] > 0) {
            return (int) $_SESSION['school_id'];
        }
        return 1;
    }

    /** Current school record, cached for the request. */
    function b44_school(): array
    {
        global $conn;

        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $defaults = [
            's_no' => 1,
            'id' => 'SCH000001',
            'name' => 'Demo School',
            'slug' => 'demo-school',
            'motto' => '',
            'address' => '',
            'city' => '',
            'county' => '',
            'phone' => '',
            'email' => '',
            'logo' => '',
            'currency' => 'LRD',
            'academic_year' => '2026/2027',
            'current_term' => 'First Term',
            'terms_per_year' => 3,
            'status' => 'active',
        ];

        if (!isset($conn) || !$conn) {
            $cache = $defaults;
            return $cache;
        }

        $schoolId = b44_school_id();
        $stmt = mysqli_prepare($conn, "SELECT * FROM `schools` WHERE `s_no` = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $schoolId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);

            if ($row) {
                $cache = $row;
                return $cache;
            }
        }

        $cache = $defaults;
        return $cache;
    }

    /** School display name, safe to echo. */
    function b44_school_name(): string
    {
        $school = b44_school();
        return $school['name'] !== '' ? $school['name'] : 'School';
    }

    /**
     * Format an amount in the school's currency (Liberian dollars by default).
     * Example: b44_money(1250) -> "LRD 1,250.00"
     */
    function b44_money($amount, $currency = null): string
    {
        if ($currency === null) {
            $school = b44_school();
            $currency = $school['currency'] !== '' ? $school['currency'] : 'LRD';
        }
        return $currency . ' ' . number_format((float) $amount, 2);
    }
}
