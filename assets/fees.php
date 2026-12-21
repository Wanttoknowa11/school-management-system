<?php
/**
 * Fees, manual payments and receipts.
 *
 * Each school sets one fee per class for the term, records the money it
 * collects by hand (cash, mobile money, bank or cheque) and prints a receipt
 * for every payment. Amounts are kept in the school's own currency, LRD by
 * default, so a payment typed as 2,500 is 2,500 Liberian dollars.
 *
 * Every query is scoped to the school in the session (see assets/tenant.php),
 * so one school never sees or changes another school's fees.
 */

if (!function_exists('fee_methods')) {

    /** The ways a school can collect a payment by hand. */
    function fee_methods(): array
    {
        return [
            'cash' => 'Cash',
            'mobile_money' => 'Mobile money',
            'bank_transfer' => 'Bank transfer',
            'cheque' => 'Cheque',
            'other' => 'Other',
        ];
    }

    function fee_method_label($method): string
    {
        $methods = fee_methods();
        return isset($methods[$method]) ? $methods[$method] : 'Other';
    }

    /** Classes the school teaches, keyed by the value stored on a student. */
    function fee_class_options(): array
    {
        return [
            '12c' => '12 (Commerce)',
            '11c' => '11 (Commerce)',
            '12s' => '12 (Science)',
            '11s' => '11 (Science)',
            '10' => '10',
            '9' => '9',
            '8' => '8',
            '7' => '7',
            '6' => '6',
            '5' => '5',
            '4' => '4',
            '3' => '3',
            '2' => '2',
            '1' => '1',
            'pg' => 'Nursery',
            'lkg' => 'LKG',
            'ukg' => 'UKG',
        ];
    }

    function fee_class_label($class): string
    {
        $options = fee_class_options();
        $key = strtolower(trim((string) $class));
        if (isset($options[$key])) {
            return $options[$key];
        }
        return $key === '' ? 'Not set' : strtoupper($key);
    }

    function fee_sections(): array
    {
        return ['A', 'B', 'C'];
    }

    /** Term fee set for a class, 0 when the school has not set one yet. */
    function fee_structure_amount($conn, $class, $term, $year): float
    {
        $schoolId = b44_school_id();
        $stmt = mysqli_prepare($conn, "SELECT `amount` FROM `fee_structure`
            WHERE `school_id` = ? AND `class` = ? AND `term` = ? AND `academic_year` = ?");
        if (!$stmt) {
            return 0.0;
        }
        mysqli_stmt_bind_param($stmt, "isss", $schoolId, $class, $term, $year);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        return $row ? (float) $row['amount'] : 0.0;
    }

    /** Every class fee set for the term, keyed by class. */
    function fee_structure_list($conn, $term, $year): array
    {
        $schoolId = b44_school_id();
        $fees = [];

        $stmt = mysqli_prepare($conn, "SELECT `class`, `amount` FROM `fee_structure`
            WHERE `school_id` = ? AND `term` = ? AND `academic_year` = ? ORDER BY `s_no` ASC");
        if (!$stmt) {
            return $fees;
        }
        mysqli_stmt_bind_param($stmt, "iss", $schoolId, $term, $year);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $fees[$row['class']] = (float) $row['amount'];
            }
        }
        mysqli_stmt_close($stmt);

        return $fees;
    }

    /** Set (or replace) the term fee of one class. */
    function fee_structure_save($conn, $class, $term, $year, float $amount): bool
    {
        $schoolId = b44_school_id();
        $stmt = mysqli_prepare($conn, "INSERT INTO `fee_structure`
                (`school_id`, `class`, `term`, `academic_year`, `amount`)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE `amount` = VALUES(`amount`), `updated_at` = CURRENT_TIMESTAMP");
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, "isssd", $schoolId, $class, $term, $year, $amount);
        $saved = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $saved;
    }

    /** Students of one class and section in this school. */
    function fee_class_students($conn, $class, $section): array
    {
        $schoolId = b44_school_id();
        $students = [];

        $stmt = mysqli_prepare($conn, "SELECT `id`, `fname`, `lname`, `class`, `section`
            FROM `students` WHERE `school_id` = ? AND `class` = ? AND `section` = ?
            ORDER BY `fname` ASC, `lname` ASC");
        if (!$stmt) {
            return $students;
        }
        mysqli_stmt_bind_param($stmt, "iss", $schoolId, $class, $section);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $students[] = $row;
            }
        }
        mysqli_stmt_close($stmt);

        return $students;
    }

    /** Everything one student has paid for a term. */
    function fee_term_paid($conn, $studentId, $term, $year): float
    {
        $schoolId = b44_school_id();
        $paid = 0.0;

        $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(`amount`), 0) AS paid FROM `fee_payments`
            WHERE `school_id` = ? AND `student_id` = ? AND `term` = ? AND `academic_year` = ?");
        if (!$stmt) {
            return $paid;
        }
        mysqli_stmt_bind_param($stmt, "isss", $schoolId, $studentId, $term, $year);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        return $row ? (float) $row['paid'] : 0.0;
    }

    /**
     * Term fee, paid so far and what is still owed for one student row
     * (`id`, `class` as stored in `students`).
     */
    function fee_student_term_summary($conn, array $student, $term, $year): array
    {
        $class = isset($student['class']) ? $student['class'] : '';
        $expected = fee_structure_amount($conn, $class, $term, $year);
        $paid = fee_term_paid($conn, isset($student['id']) ? $student['id'] : '', $term, $year);

        return [
            'expected' => $expected,
            'paid' => $paid,
            'balance' => max(0, round($expected - $paid, 2)),
        ];
    }

    /** Amount each student of a class has paid for the term, keyed by student id. */
    function fee_term_paid_map($conn, $class, $section, $term, $year): array
    {
        $schoolId = b44_school_id();
        $paid = [];

        $stmt = mysqli_prepare($conn, "SELECT p.`student_id`, SUM(p.`amount`) AS paid
            FROM `fee_payments` p
            JOIN `students` s ON s.`id` = p.`student_id` AND s.`school_id` = p.`school_id`
            WHERE p.`school_id` = ? AND p.`term` = ? AND p.`academic_year` = ?
              AND s.`class` = ? AND s.`section` = ?
            GROUP BY p.`student_id`");
        if (!$stmt) {
            return $paid;
        }
        mysqli_stmt_bind_param($stmt, "issss", $schoolId, $term, $year, $class, $section);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $paid[$row['student_id']] = (float) $row['paid'];
            }
        }
        mysqli_stmt_close($stmt);

        return $paid;
    }

    /** Payment history of one student, newest first. */
    function fee_student_payments($conn, $studentId, int $limit = 100): array
    {
        $schoolId = b44_school_id();
        $payments = [];

        $stmt = mysqli_prepare($conn, "SELECT * FROM `fee_payments`
            WHERE `school_id` = ? AND `student_id` = ?
            ORDER BY `paid_on` DESC, `s_no` DESC LIMIT ?");
        if (!$stmt) {
            return $payments;
        }
        mysqli_stmt_bind_param($stmt, "isi", $schoolId, $studentId, $limit);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $payments[] = $row;
            }
        }
        mysqli_stmt_close($stmt);

        return $payments;
    }

    /** Next receipt number for this school, e.g. RCP-000012. */
    function fee_next_receipt_no($conn): string
    {
        $schoolId = b44_school_id();
        $next = 1;

        $stmt = mysqli_prepare($conn, "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`receipt_no`, '-', -1) AS UNSIGNED)), 0) AS last_no
            FROM `fee_payments` WHERE `school_id` = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $schoolId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);
            if ($row) {
                $next = (int) $row['last_no'] + 1;
            }
        }

        return 'RCP-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Store one hand-collected payment and give it a receipt number.
     * Returns ['ok' => true, 'id' => ..., 'receipt_no' => ...] or an error.
     */
    function fee_record_payment($conn, array $data): array
    {
        $schoolId = b44_school_id();
        $studentId = trim(isset($data['student_id']) ? (string) $data['student_id'] : '');
        $amount = round((float) (isset($data['amount']) ? $data['amount'] : 0), 2);
        $method = isset($data['method']) ? (string) $data['method'] : 'cash';
        $term = trim(isset($data['term']) ? (string) $data['term'] : '');
        $year = trim(isset($data['academic_year']) ? (string) $data['academic_year'] : '');
        $paidOn = trim(isset($data['paid_on']) ? (string) $data['paid_on'] : '');
        $note = trim(isset($data['note']) ? (string) $data['note'] : '');
        $recordedBy = isset($data['recorded_by']) ? (string) $data['recorded_by'] : '';

        if (!isset(fee_methods()[$method])) {
            $method = 'cash';
        }
        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'Enter the amount the school received.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidOn)) {
            $paidOn = date('Y-m-d');
        }

        // The student has to belong to this school.
        $stmt = mysqli_prepare($conn, "SELECT `id` FROM `students` WHERE `id` = ? AND `school_id` = ?");
        if (!$stmt) {
            return ['ok' => false, 'error' => 'We could not check that student. Please try again.'];
        }
        mysqli_stmt_bind_param($stmt, "si", $studentId, $schoolId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $student = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        if (!$student) {
            return ['ok' => false, 'error' => 'That student is not in this school.'];
        }

        $school = b44_school();
        $currency = $school['currency'] !== '' ? $school['currency'] : 'LRD';

        // Two clerks can save at the same moment, so retry on a taken receipt number.
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $receiptNo = fee_next_receipt_no($conn);
            $paymentId = 'P' . time() . substr(bin2hex(random_bytes(3)), 0, 6);

            $stmt = mysqli_prepare($conn, "INSERT INTO `fee_payments`
                    (`id`, `receipt_no`, `school_id`, `student_id`, `amount`, `currency`,
                     `method`, `term`, `academic_year`, `paid_on`, `note`, `recorded_by`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) {
                return ['ok' => false, 'error' => 'We could not save the payment. Please try again.'];
            }
            mysqli_stmt_bind_param(
                $stmt,
                "ssisssssssss",
                $paymentId,
                $receiptNo,
                $schoolId,
                $studentId,
                $amount,
                $currency,
                $method,
                $term,
                $year,
                $paidOn,
                $note,
                $recordedBy
            );
            $saved = mysqli_stmt_execute($stmt);
            $error = mysqli_error($conn);
            mysqli_stmt_close($stmt);

            if ($saved) {
                return ['ok' => true, 'id' => $paymentId, 'receipt_no' => $receiptNo];
            }
            if (stripos($error, 'Duplicate') === false) {
                break;
            }
        }

        return ['ok' => false, 'error' => 'We could not save the payment. Please try again.'];
    }

    /** One payment with its student, or null when it is not this school's. */
    function fee_payment($conn, $paymentId)
    {
        $schoolId = b44_school_id();

        $stmt = mysqli_prepare($conn, "SELECT p.*, s.`fname`, s.`lname`, s.`class`, s.`section`
            FROM `fee_payments` p
            JOIN `students` s ON s.`id` = p.`student_id` AND s.`school_id` = p.`school_id`
            WHERE p.`id` = ? AND p.`school_id` = ?");
        if (!$stmt) {
            return null;
        }
        mysqli_stmt_bind_param($stmt, "si", $paymentId, $schoolId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        return $row ?: null;
    }

    /** Latest payments of the school, optionally only one class. */
    function fee_recent_payments($conn, $class = '', int $limit = 25): array
    {
        $schoolId = b44_school_id();
        $payments = [];
        $class = trim((string) $class);

        $sql = "SELECT p.*, s.`fname`, s.`lname`, s.`class`, s.`section`
            FROM `fee_payments` p
            JOIN `students` s ON s.`id` = p.`student_id` AND s.`school_id` = p.`school_id`
            WHERE p.`school_id` = ?";
        if ($class !== '') {
            $sql .= " AND s.`class` = ?";
        }
        $sql .= " ORDER BY p.`paid_on` DESC, p.`s_no` DESC LIMIT ?";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return $payments;
        }
        if ($class !== '') {
            mysqli_stmt_bind_param($stmt, "isi", $schoolId, $class, $limit);
        } else {
            mysqli_stmt_bind_param($stmt, "ii", $schoolId, $limit);
        }
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $payments[] = $row;
            }
        }
        mysqli_stmt_close($stmt);

        return $payments;
    }

    /**
     * Printable receipt body for one payment. Self-contained styling so the
     * admin panel and the student panel can print the same receipt.
     */
    function fee_receipt_markup(array $payment, array $school, float $balance): string
    {
        $currency = isset($payment['currency']) && $payment['currency'] !== '' ? $payment['currency'] : null;
        $address = trim(implode(', ', array_filter([
            isset($school['address']) ? $school['address'] : '',
            isset($school['city']) ? $school['city'] : '',
            isset($school['county']) ? $school['county'] : '',
        ])));
        $schoolName = isset($school['name']) && $school['name'] !== '' ? $school['name'] : 'School';
        $studentName = trim((isset($payment['fname']) ? $payment['fname'] : '') . ' ' . (isset($payment['lname']) ? $payment['lname'] : ''));
        $term = isset($payment['term']) ? trim($payment['term'] . ' ' . (isset($payment['academic_year']) ? $payment['academic_year'] : '')) : '';
        $paidOn = isset($payment['paid_on']) && $payment['paid_on'] !== '' ? date('d M Y', strtotime($payment['paid_on'])) : '';

        $rows = [
            'Receipt no.' => isset($payment['receipt_no']) ? $payment['receipt_no'] : '',
            'Date paid' => $paidOn,
            'Received from' => $studentName,
            'Student ID' => isset($payment['student_id']) ? $payment['student_id'] : '',
            'Class' => fee_class_label(isset($payment['class']) ? $payment['class'] : '') . (isset($payment['section']) && $payment['section'] !== '' ? ' ' . $payment['section'] : ''),
            'Term' => $term,
            'Payment method' => fee_method_label(isset($payment['method']) ? $payment['method'] : ''),
            'Recorded by' => isset($payment['recorded_by']) ? $payment['recorded_by'] : '',
        ];

        $html = '<div class="fee-receipt">';
        $html .= '<style>
            .fee-receipt{max-width:640px;margin:0 auto;padding:24px;border:1px solid #d8d8d8;border-radius:10px;background:#fff;color:#111;font-family:Georgia,\'Times New Roman\',serif;}
            .fee-receipt .fr-head{text-align:center;border-bottom:2px solid #111;padding-bottom:12px;margin-bottom:16px;}
            .fee-receipt .fr-head h1{margin:0;font-size:22px;letter-spacing:.5px;text-transform:uppercase;}
            .fee-receipt .fr-head p{margin:4px 0 0;font-size:13px;color:#444;}
            .fee-receipt .fr-title{margin:0 0 14px;font-size:15px;letter-spacing:2px;text-transform:uppercase;text-align:center;}
            .fee-receipt table{width:100%;border-collapse:collapse;font-size:14px;}
            .fee-receipt th,.fee-receipt td{text-align:left;padding:7px 4px;border-bottom:1px solid #eee;vertical-align:top;}
            .fee-receipt th{width:42%;font-weight:normal;color:#555;}
            .fee-receipt .fr-amount{display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin-top:16px;padding:12px;border-radius:8px;background:#f4f6f8;}
            .fee-receipt .fr-amount strong{font-size:20px;}
            .fee-receipt .fr-foot{margin-top:18px;font-size:12px;color:#555;text-align:center;}
            .fee-receipt .fr-note{margin-top:12px;font-size:13px;color:#444;}
        </style>';

        $html .= '<div class="fr-head"><h1>' . htmlspecialchars($schoolName) . '</h1>';
        if ($address !== '') {
            $html .= '<p>' . htmlspecialchars($address) . '</p>';
        }
        $contact = trim(implode(' · ', array_filter([
            isset($school['phone']) ? $school['phone'] : '',
            isset($school['email']) ? $school['email'] : '',
        ])));
        if ($contact !== '') {
            $html .= '<p>' . htmlspecialchars($contact) . '</p>';
        }
        $html .= '</div>';

        $html .= '<p class="fr-title">Official fee receipt</p>';
        $html .= '<table><tbody>';
        foreach ($rows as $label => $value) {
            if ($value === '') {
                continue;
            }
            $html .= '<tr><th>' . htmlspecialchars($label) . '</th><td>' . htmlspecialchars($value) . '</td></tr>';
        }
        $html .= '</tbody></table>';

        $html .= '<div class="fr-amount"><span>Amount paid</span><strong>'
            . htmlspecialchars(b44_money(isset($payment['amount']) ? $payment['amount'] : 0, $currency))
            . '</strong></div>';
        $html .= '<div class="fr-amount"><span>Balance for the term</span><strong>'
            . htmlspecialchars(b44_money($balance, $currency))
            . '</strong></div>';

        if (isset($payment['note']) && trim($payment['note']) !== '') {
            $html .= '<p class="fr-note"><strong>Note:</strong> ' . htmlspecialchars($payment['note']) . '</p>';
        }

        $html .= '<p class="fr-foot">Received with thanks. Keep this receipt for your records.</p>';
        $html .= '</div>';

        return $html;
    }
}
