<?php
/**
 * Lightweight, idempotent schema migrations.
 *
 * The app ships as one SQL dump (database/_sms.sql) that the container seeds on
 * first boot. Every later schema change lives here so an existing installation
 * upgrades itself on the next request instead of needing a manual import.
 *
 * Rules:
 *  - Each version is a list of statements, applied once and recorded in
 *    `schema_migrations`.
 *  - Statements must be safe to re-run (IF NOT EXISTS / conditional inserts).
 *  - A failing statement stops that version so it is retried next request.
 */

if (!function_exists('b44_run_migrations')) {

    /**
     * Tables that hold school-owned records. Each gets a `school_id` so a
     * second school can be onboarded without mixing its data with school 1.
     */
    function b44_tenant_tables(): array
    {
        return [
            'users', 'admins', 'teachers', 'students', 'classes', 'subjects',
            'exams', 'marks', 'attendence', 'notice', 'fee_record', 'notes',
            'syllabus', 'time_table', 'buses',
        ];
    }

    function b44_migrations(): array
    {
        $tenancy = [
            "CREATE TABLE IF NOT EXISTS `schools` (
                `s_no` int(11) NOT NULL AUTO_INCREMENT,
                `id` varchar(40) NOT NULL,
                `name` varchar(150) NOT NULL,
                `slug` varchar(80) NOT NULL,
                `motto` varchar(200) NOT NULL DEFAULT '',
                `address` varchar(200) NOT NULL DEFAULT '',
                `city` varchar(80) NOT NULL DEFAULT '',
                `county` varchar(80) NOT NULL DEFAULT '',
                `phone` varchar(30) NOT NULL DEFAULT '',
                `email` varchar(150) NOT NULL DEFAULT '',
                `logo` varchar(80) NOT NULL DEFAULT '',
                `currency` varchar(8) NOT NULL DEFAULT 'LRD',
                `academic_year` varchar(20) NOT NULL DEFAULT '2026/2027',
                `current_term` varchar(20) NOT NULL DEFAULT 'First Term',
                `terms_per_year` tinyint(2) NOT NULL DEFAULT 3,
                `status` varchar(20) NOT NULL DEFAULT 'active',
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`s_no`),
                UNIQUE KEY `schools_public_id` (`id`),
                UNIQUE KEY `schools_slug` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            // Existing records belong to school 1 (the school this install was
            // built for), so a single-school rollout keeps working unchanged.
            "INSERT INTO `schools`
                (`s_no`, `id`, `name`, `slug`, `motto`, `city`, `county`,
                 `currency`, `academic_year`, `current_term`)
             SELECT 1, 'SCH000001', 'Demo School', 'demo-school',
                    'Knowledge and Service', 'Monrovia', 'Montserrado',
                    'LRD', '2026/2027', 'First Term'
             FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM `schools` WHERE `s_no` = 1)",
        ];

        foreach (b44_tenant_tables() as $table) {
            $tenancy[] = "ALTER TABLE `$table`
                ADD COLUMN IF NOT EXISTS `school_id` int(11) NOT NULL DEFAULT 1";
        }

        // Attendance holds one register per student per day. The original schema
        // stored a timestamp and allowed a re-submit to insert a second row, so
        // percentages could exceed 100%. Normalise the date, drop the duplicate
        // rows and let the database enforce one row per student per day.
        $attendance = [
            function ($conn) {
                mysqli_query($conn, "DELETE a FROM `attendence` a
                    JOIN `attendence` b
                      ON a.`student_id` = b.`student_id`
                     AND a.`school_id` = b.`school_id`
                     AND DATE(a.`date`) = DATE(b.`date`)
                     AND a.`s_no` < b.`s_no`");
                return mysqli_query($conn, "UPDATE `attendence` SET `date` = DATE(`date`)");
            },
            function ($conn) {
                if (b44_index_exists($conn, 'attendence', 'attendence_student_day')) {
                    return true;
                }
                return mysqli_query($conn, "ALTER TABLE `attendence`
                    ADD UNIQUE KEY `attendence_student_day` (`school_id`, `student_id`, `date`)");
            },
            function ($conn) {
                if (b44_index_exists($conn, 'attendence', 'attendence_class_day')) {
                    return true;
                }
                return mysqli_query($conn, "ALTER TABLE `attendence`
                    ADD KEY `attendence_class_day` (`school_id`, `class`, `section`, `date`)");
            },
        ];

        // Fees: one fee per class per term, and one row per payment collected
        // by hand. Both are created with `school_id` so they never mix schools.
        $fees = [
            "CREATE TABLE IF NOT EXISTS `fee_structure` (
                `s_no` int(11) NOT NULL AUTO_INCREMENT,
                `school_id` int(11) NOT NULL DEFAULT 1,
                `class` varchar(20) NOT NULL,
                `term` varchar(20) NOT NULL,
                `academic_year` varchar(20) NOT NULL,
                `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`s_no`),
                UNIQUE KEY `fee_structure_term` (`school_id`, `class`, `term`, `academic_year`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            "CREATE TABLE IF NOT EXISTS `fee_payments` (
                `s_no` int(11) NOT NULL AUTO_INCREMENT,
                `id` varchar(30) NOT NULL,
                `receipt_no` varchar(20) NOT NULL,
                `school_id` int(11) NOT NULL DEFAULT 1,
                `student_id` varchar(40) NOT NULL,
                `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                `currency` varchar(8) NOT NULL DEFAULT 'LRD',
                `method` varchar(20) NOT NULL DEFAULT 'cash',
                `term` varchar(20) NOT NULL DEFAULT '',
                `academic_year` varchar(20) NOT NULL DEFAULT '',
                `paid_on` date NOT NULL,
                `note` varchar(255) NOT NULL DEFAULT '',
                `recorded_by` varchar(40) NOT NULL DEFAULT '',
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`s_no`),
                UNIQUE KEY `fee_payments_public_id` (`id`),
                UNIQUE KEY `fee_receipt_no` (`school_id`, `receipt_no`),
                KEY `fee_payments_student` (`school_id`, `student_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        ];

        return [
            '2026_12_19_tenancy' => $tenancy,
            '2026_12_20_attendance' => $attendance,
            '2026_12_21_fees' => $fees,
        ];
    }

    /** True when `$table` already has an index called `$index`. */
    function b44_index_exists($conn, string $table, string $index): bool
    {
        $tableName = mysqli_real_escape_string($conn, $table);
        $indexName = mysqli_real_escape_string($conn, $index);

        $result = mysqli_query($conn, "SHOW INDEX FROM `$tableName` WHERE `Key_name` = '$indexName'");
        if (!$result) {
            return false;
        }

        $exists = mysqli_num_rows($result) > 0;
        mysqli_free_result($result);
        return $exists;
    }

    function b44_run_migrations($conn): void
    {
        static $ran = false;
        if ($ran) {
            return;
        }
        $ran = true;

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `schema_migrations` (
            `version` varchar(64) NOT NULL,
            `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        $applied = [];
        $result = mysqli_query($conn, "SELECT `version` FROM `schema_migrations`");
        if ($result) {
            while ($row = mysqli_fetch_row($result)) {
                $applied[$row[0]] = true;
            }
            mysqli_free_result($result);
        }

        foreach (b44_migrations() as $version => $statements) {
            if (isset($applied[$version])) {
                continue;
            }

            foreach ($statements as $statement) {
                // A statement is either SQL or a callable for steps that need to
                // inspect the schema first (e.g. adding a missing index).
                $applied = is_callable($statement) ? (bool) $statement($conn) : mysqli_query($conn, $statement);
                if (!$applied) {
                    error_log('[base44] migration ' . $version . ' failed: ' . mysqli_error($conn));
                    return; // stop here; the next request retries this version
                }
            }

            $escaped = mysqli_real_escape_string($conn, $version);
            mysqli_query($conn, "INSERT INTO `schema_migrations` (`version`) VALUES ('$escaped')");
        }
    }
}
