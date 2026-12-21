<?php
/**
 * Report card / grading helpers for the Future Foundation LAMPACK SCHOOL SYSTEM.
 *
 * The school's printed report cards use six grading periods plus two semester
 * exams. Marks are stored as percentages so the same scale can be applied to
 * every exam, whatever its total marks:
 *
 *   period 1-6 : 1st - 6th Period tests
 *   period 7   : First Semester Exam
 *   period 8   : Second Semester Exam
 *
 * First semester average  = average(1st, 2nd, 3rd Pd., Sem. Exam)
 * Second semester average = average(4th, 5th, 6th Pd., Sem. Exam)
 * Yearly average          = average(First Sem. Ave, Second Sem. Ave)
 *
 * Pre-primary uses the assessment symbols printed on the card:
 *   7 = 95-100 Excellent, 6 = 90-94 Very Good, 5 = 85-89 Good,
 *   4 = 80-84 Pass, 3 = 75-79 Pass, 2 = 70-74 Pass, 1 = Below 70 Fail.
 */

function rc_ensure_schema($conn)
{
    mysqli_query($conn, "ALTER TABLE `exams` ADD COLUMN IF NOT EXISTS `period` TINYINT(2) NOT NULL DEFAULT 0");
}

function rc_period_options()
{
    return array(
        1 => '1st Period',
        2 => '2nd Period',
        3 => '3rd Period',
        4 => '4th Period',
        5 => '5th Period',
        6 => '6th Period',
        7 => 'First Semester Exam',
        8 => 'Second Semester Exam',
    );
}

function rc_level($class)
{
    $class = strtolower(trim((string)$class));
    if (in_array($class, array('pg', 'nursery', 'lkg', 'ukg', 'kg', 'pre-k', 'preprimary', 'pre-primary'), true)) {
        return 'pre_primary';
    }
    if (preg_match('/^\d+/', $class, $matches)) {
        $number = (int)$matches[0];
        if ($number <= 6) {
            return 'elementary';
        }
        if ($number <= 9) {
            return 'junior_high';
        }
        return 'senior_high';
    }
    return 'junior_high';
}

function rc_level_title($level)
{
    $titles = array(
        'pre_primary' => 'PRE-PRIMARY',
        'elementary' => 'ELEMENTARY',
        'junior_high' => 'JUNIOR HIGH',
        'senior_high' => 'SENIOR HIGH',
    );
    return isset($titles[$level]) ? $titles[$level] : 'JUNIOR HIGH';
}

function rc_class_label($class)
{
    $labels = array(
        '12c' => '12 (Commerce)',
        '11c' => '11 (Commerce)',
        '12s' => '12 (Science)',
        '11s' => '11 (Science)',
        'pg' => 'Nursery',
        'lkg' => 'LKG',
        'ukg' => 'UKG',
    );
    return isset($labels[$class]) ? $labels[$class] : strtoupper(trim((string)$class));
}

function rc_default_subjects($level)
{
    $pre_primary = array(
        'Bible Knowledge', 'Reading Readiness', 'Writing', 'Reading', 'Phonic Skills',
        'Math Readiness', 'Counting', 'Shapes And Colors', 'S. R. A.', 'Social Studies',
        'Health Science', 'Physical Education', 'Computer', 'Arts/Drawing/Music',
    );
    $elementary = array(
        'BIBLE', 'ENGLISH', 'PHONICS', 'Dictation Spelling', 'READING', 'HANDWRITING',
        'GENERAL SCIENCE', 'SOCIAL STUDIES', 'MATHEMATICS', 'CIVICS', 'COUNTING',
        'S. R. A.', 'COMPUTER', 'Physical Education',
    );
    $junior_high = array(
        'Bible', 'English', 'Vocabulary', 'Handwriting', 'General Science', 'History',
        'Mathematics', 'Civics', 'Literature', 'Geography', 'Physical Education', 'Computer',
    );

    if ($level === 'pre_primary') {
        return $pre_primary;
    }
    if ($level === 'elementary') {
        return $elementary;
    }
    return $junior_high;
}

/**
 * Subjects configured for the class, or the template list for its level.
 */
function rc_subjects($conn, $class, $level)
{
    $subjects = array();
    $stmt = mysqli_prepare($conn, "SELECT `subject_name` FROM `subjects` WHERE `class` = ? ORDER BY `s_no` ASC");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $class);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $name = trim($row['subject_name']);
            if ($name !== '') {
                $subjects[] = $name;
            }
        }
        mysqli_stmt_close($stmt);
    }
    if (empty($subjects)) {
        $subjects = rc_default_subjects($level);
    }
    return $subjects;
}

function rc_current_session_year()
{
    $year = (int)date('Y');
    return ((int)date('n') >= 4) ? $year : $year - 1;
}

function rc_session_label($year)
{
    return $year . '-' . substr((string)($year + 1), 2, 2);
}

function rc_session_bounds($year)
{
    return array(
        sprintf('%04d-04-01 00:00:00', $year),
        sprintf('%04d-04-01 00:00:00', $year + 1),
    );
}

function rc_sessions($conn)
{
    $current = rc_current_session_year();
    $earliest = $current;

    $result = mysqli_query($conn, "SELECT MIN(`timestamp`) AS first_exam FROM `exams`");
    if ($result && ($row = mysqli_fetch_assoc($result)) && !empty($row['first_exam'])) {
        $firstYear = (int)date('Y', strtotime($row['first_exam']));
        if ((int)date('n', strtotime($row['first_exam'])) < 4) {
            $firstYear--;
        }
        if ($firstYear < $earliest) {
            $earliest = $firstYear;
        }
    }

    $sessions = array();
    for ($year = $current; $year >= $earliest; $year--) {
        $sessions[] = $year;
    }
    return $sessions;
}

/**
 * Assessment symbol printed on the pre-primary card.
 */
function rc_symbol($percent)
{
    if ($percent === null || $percent === '') {
        return array('', '');
    }
    if ($percent >= 95) {
        return array(7, 'Excellent');
    }
    if ($percent >= 90) {
        return array(6, 'Very Good');
    }
    if ($percent >= 85) {
        return array(5, 'Good');
    }
    if ($percent >= 80) {
        return array(4, 'Pass');
    }
    if ($percent >= 75) {
        return array(3, 'Pass');
    }
    if ($percent >= 70) {
        return array(2, 'Pass');
    }
    return array(1, 'Fail');
}

function rc_avg($values)
{
    $valid = array();
    foreach ($values as $value) {
        if ($value !== null && $value !== '') {
            $valid[] = (float)$value;
        }
    }
    if (empty($valid)) {
        return null;
    }
    return round(array_sum($valid) / count($valid), 1);
}

/**
 * Percent marks for one student, keyed by subject and period.
 */
function rc_collect_marks($conn, $studentId, $class, $section, $sessionYear)
{
    list($start, $end) = rc_session_bounds($sessionYear);

    $sql = "SELECT e.`exam_id`, e.`subject` AS exam_subject, e.`total_marks`, e.`period`,
                   m.`subject` AS mark_subject, m.`marks`
            FROM `exams` e
            INNER JOIN `marks` m ON m.`exam_id` = e.`exam_id`
            WHERE m.`student_id` = ? AND e.`class` = ? AND e.`section` = ?
              AND e.`period` BETWEEN 1 AND 8
              AND e.`timestamp` >= ? AND e.`timestamp` < ?";

    $collected = array();
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "sssss", $studentId, $class, $section, $start, $end);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $subject = ($row['exam_subject'] === 'ALL') ? $row['mark_subject'] : $row['exam_subject'];
            $subject = trim((string)$subject);
            $total = (float)$row['total_marks'];
            $mark = trim((string)$row['marks']);
            if ($subject === '' || $total <= 0 || $mark === '') {
                continue;
            }
            $collected[$subject][(int)$row['period']][] = ((float)$mark / $total) * 100;
        }
        mysqli_stmt_close($stmt);
    }

    $marks = array();
    foreach ($collected as $subject => $periods) {
        foreach ($periods as $period => $values) {
            $marks[$subject][$period] = round(array_sum($values) / count($values), 1);
        }
    }
    return $marks;
}

/**
 * One subject row in card order:
 * 1st, 2nd, 3rd Pd., Sem. Exam, Sem. Ave, 4th, 5th, 6th Pd., Sem. Exam, Sem. Ave, Yearly Ave.
 */
function rc_row($subjectMarks)
{
    $value = function ($period) use ($subjectMarks) {
        return isset($subjectMarks[$period]) ? $subjectMarks[$period] : null;
    };

    $firstSemester = rc_avg(array($value(1), $value(2), $value(3), $value(7)));
    $secondSemester = rc_avg(array($value(4), $value(5), $value(6), $value(8)));

    return array(
        $value(1), $value(2), $value(3), $value(7), $firstSemester,
        $value(4), $value(5), $value(6), $value(8), $secondSemester,
        rc_avg(array($firstSemester, $secondSemester)),
    );
}

function rc_student($conn, $studentId)
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM `students` WHERE `id` = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    mysqli_stmt_bind_param($stmt, "s", $studentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $student = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    return $student ? $student : null;
}

function rc_class_students($conn, $class, $section)
{
    $students = array();
    $stmt = mysqli_prepare($conn, "SELECT * FROM `students` WHERE `class` = ? AND `section` = ? AND `school_id` = ? ORDER BY `fname` ASC, `lname` ASC");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ssi", $class, $section, b44_school_id());
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $students[] = $row;
        }
        mysqli_stmt_close($stmt);
    }
    return $students;
}

function rc_student_year_average($conn, $studentId, $class, $section, $sessionYear)
{
    $marks = rc_collect_marks($conn, $studentId, $class, $section, $sessionYear);
    $yearly = array();
    foreach ($marks as $subjectMarks) {
        $row = rc_row($subjectMarks);
        $yearly[] = $row[10];
    }
    return rc_avg($yearly);
}

/**
 * Rank of every student with marks in the class and section for the session.
 * Returns array(student_id => rank, count of ranked students).
 */
function rc_class_ranking($conn, $class, $section, $sessionYear)
{
    $averages = array();
    foreach (rc_class_students($conn, $class, $section) as $student) {
        $average = rc_student_year_average($conn, $student['id'], $class, $section, $sessionYear);
        if ($average !== null) {
            $averages[$student['id']] = $average;
        }
    }

    arsort($averages);
    $ranks = array();
    $position = 0;
    $previous = null;
    $rank = 0;
    foreach ($averages as $studentId => $average) {
        $position++;
        if ($previous === null || $average < $previous) {
            $rank = $position;
            $previous = $average;
        }
        $ranks[$studentId] = $rank;
    }
    return array($ranks, count($averages));
}

function rc_days_absent($conn, $studentId, $sessionYear)
{
    list($start, $end) = rc_session_bounds($sessionYear);
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS days FROM `attendence` WHERE `student_id` = ? AND `attendence` = '0' AND `school_id` = ? AND `date` >= ? AND `date` < ?");
    if (!$stmt) {
        return 0;
    }
    mysqli_stmt_bind_param($stmt, "siss", $studentId, b44_school_id(), $start, $end);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    return $row ? (int)$row['days'] : 0;
}

function rc_fmt($value)
{
    if ($value === null || $value === '') {
        return '';
    }
    $formatted = number_format((float)$value, 1, '.', '');
    if (substr($formatted, -2) === '.0') {
        $formatted = substr($formatted, 0, -2);
    }
    return $formatted;
}

/**
 * Printable report card for one student and one school year.
 */
function rc_render_card($conn, $student, $sessionYear)
{
    $level = rc_level($student['class']);
    $levelTitle = rc_level_title($level);
    $subjects = rc_subjects($conn, $student['class'], $level);
    $marks = rc_collect_marks($conn, $student['id'], $student['class'], $student['section'], $sessionYear);

    $rows = array();
    foreach ($subjects as $subject) {
        $rows[$subject] = rc_row(isset($marks[$subject]) ? $marks[$subject] : array());
    }
    foreach ($marks as $subject => $subjectMarks) {
        if (!isset($rows[$subject])) {
            $rows[$subject] = rc_row($subjectMarks);
        }
    }

    $columnAverages = array();
    for ($column = 0; $column < 11; $column++) {
        $values = array();
        foreach ($rows as $row) {
            $values[] = $row[$column];
        }
        $columnAverages[$column] = rc_avg($values);
    }
    $yearlyAverage = $columnAverages[10];

    list($ranks, $rankedCount) = rc_class_ranking($conn, $student['class'], $student['section'], $sessionYear);
    $rank = isset($ranks[$student['id']]) ? $ranks[$student['id']] : null;
    $daysAbsent = rc_days_absent($conn, $student['id'], $sessionYear);

    $name = ucwords(strtolower(trim($student['fname'] . ' ' . $student['lname'])));
    $classLabel = rc_class_label($student['class']);

    $subjectRows = '';
    foreach ($rows as $subject => $row) {
        $subjectRows .= '<tr><td class="rc-subject">' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</td>';
        foreach ($row as $value) {
            $subjectRows .= '<td>' . rc_fmt($value) . '</td>';
        }
        $subjectRows .= '</tr>';
    }

    $averageCells = '';
    foreach ($columnAverages as $value) {
        $averageCells .= '<td>' . rc_fmt($value) . '</td>';
    }

    $scale = '';
    if ($level === 'pre_primary') {
        $scale = '<div class="rc-scale"><b>Assessment Symbol</b> &nbsp;'
            . '7 = 95 – 100 (Excellent) &nbsp;&nbsp; 6 = 90 – 94 (Very Good) &nbsp;&nbsp;'
            . '5 = 85 – 89 (Good) &nbsp;&nbsp; 4 = 80 – 84 (Pass) &nbsp;&nbsp;'
            . '3 = 75 – 79 (Pass) &nbsp;&nbsp; 2 = 70 – 74 (Pass) &nbsp;&nbsp;'
            . '1 = Below 70 (Fail)</div>';
    }

    $periods = array('1st Period', '2nd Period', '3rd Period', '4th Period', '5th Period', '6th Period');
    $signatureRows = '';
    foreach ($periods as $period) {
        $signatureRows .= '<tr><td class="rc-left">' . $period . '</td><td></td><td></td></tr>';
    }

    $traits = ($level === 'pre_primary')
        ? array('Friendly', 'Independent Worker', 'Takes Initiative', 'Attention Span')
        : array('Conduct', 'Participation', 'Attitude');
    $traitRows = '';
    foreach ($traits as $trait) {
        $traitRows .= '<tr><td class="rc-left">' . $trait . '</td>' . str_repeat('<td></td>', 6) . '</tr>';
    }

    if ($yearlyAverage === null) {
        $promotion = 'This certifies that <b>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</b> has no recorded marks for the '
            . rc_session_label($sessionYear) . ' school year yet.';
    } elseif ($yearlyAverage >= 70) {
        $promotion = 'This certifies that <b>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</b> <b>Has</b> satisfactorily completed the prescribed work of '
            . '<b>' . htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') . '</b> by acquiring the requisite Mental, Social and Physical Acceptance and is '
            . '<b>Promoted to the next class</b>.';
    } else {
        $promotion = 'This certifies that <b>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</b> <b>Has not</b> satisfactorily completed the prescribed work of '
            . '<b>' . htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') . '</b> by acquiring the requisite Mental, Social and Physical Acceptance and is '
            . '<b>Required to repeat ' . htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') . '</b>.';
    }

    $rankText = ($rank !== null) ? ($rank . ' of ' . $rankedCount) : '';

    $html = '<style>
.rc-card { background:#fff; color:#111; font-family: Georgia, "Times New Roman", serif; max-width: 1040px; margin: 0 auto 24px; padding: 26px 28px; border:1px solid #c9c9c9; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
.rc-head { text-align:center; }
.rc-head h1 { font-size: 19px; margin: 0; letter-spacing: .6px; }
.rc-head p { margin: 2px 0; font-size: 10.5px; line-height: 1.35; }
.rc-motto { font-style: italic; }
.rc-head h2 { font-size: 15px; margin: 12px 0 4px; letter-spacing: 1px; }
.rc-meta { display:flex; flex-wrap:wrap; gap: 10px 26px; font-size: 12px; margin: 12px 0 10px; }
.rc-meta b { border-bottom: 1px solid #111; padding: 0 6px; font-weight: 600; }
.rc-table-wrap { overflow-x: auto; }
.rc-table, .rc-sign, .rc-traits { width:100%; border-collapse: collapse; font-size: 11px; }
.rc-table th, .rc-table td, .rc-sign th, .rc-sign td, .rc-traits th, .rc-traits td { border:1px solid #111; padding: 3px 4px; text-align:center; }
.rc-table th, .rc-sign th, .rc-traits th { background:#f0f0f0; font-weight:700; }
.rc-table td.rc-subject { text-align:left; font-weight:600; }
.rc-left { text-align:left !important; }
.rc-scale { font-size: 10px; margin-top: 8px; line-height: 1.6; }
.rc-promo { border:1px solid #111; padding: 10px 12px; margin-top: 10px; font-size: 11.5px; line-height: 1.7; }
.rc-promo h3 { margin: 0 0 6px; font-size: 12px; letter-spacing: 1px; text-align:center; }
.rc-sign { margin-top: 10px; }
.rc-traits { margin-top: 10px; }
.rc-foot { margin-top: 10px; font-size: 10px; text-align:center; font-weight:700; letter-spacing: .5px; }
.rc-actions { max-width: 1040px; margin: 0 auto 10px; text-align:right; }
.rc-print-btn { background:#0d6efd; color:#fff; border:0; border-radius:6px; padding:8px 16px; font-size:13px; cursor:pointer; }
@media print {
  body * { visibility: hidden; }
  #rc-card-print, #rc-card-print * { visibility: visible; }
  #rc-card-print { position:absolute; left:0; top:0; width:100%; border:0; box-shadow:none; padding:0; }
  .rc-actions { display:none; }
}
</style>
<div class="rc-actions"><button type="button" class="rc-print-btn" onclick="window.print()">Print / Save as PDF</button></div>
<div class="rc-card" id="rc-card-print">
  <div class="rc-head">
    <h1>FUTURE FOUNDATION LAMPACK SCHOOL SYSTEM</h1>
    <p>Redemption Avenue behind Jah Tondo Town, Nasscrop Village Road, Brewerville City, Montserrado County, Liberia</p>
    <p>Est. February 2015</p>
    <p class="rc-motto">&ldquo;Building a Solid Foundation for the Future&rdquo;</p>
    <h2>' . $levelTitle . ' REPORT CARD</h2>
  </div>
  <div class="rc-meta">
    <span>Pupil&rsquo;s Name: <b>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</b></span>
    <span>Class: <b>' . htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8') . '</b></span>
    <span>Year: <b>' . rc_session_label($sessionYear) . '</b></span>
  </div>
  <div class="rc-table-wrap">
  <table class="rc-table">
    <thead>
      <tr>
        <th rowspan="2">SUBJECT</th>
        <th colspan="5">FIRST SEMESTER</th>
        <th colspan="5">SECOND SEMESTER</th>
        <th rowspan="2">Yearly Ave</th>
      </tr>
      <tr>
        <th>1st Pd.</th><th>2nd Pd.</th><th>3rd Pd.</th><th>Sem. Exam</th><th>Sem. Ave</th>
        <th>4th Pd.</th><th>5th Pd.</th><th>6th Pd.</th><th>Sem. Exam</th><th>Sem. Ave</th>
      </tr>
    </thead>
    <tbody>
      ' . $subjectRows . '
      <tr><td class="rc-subject">AVERAGE</td>' . $averageCells . '</tr>
      <tr><td class="rc-subject">RANK</td><td colspan="10">' . $rankText . '</td></tr>
      <tr><td class="rc-subject">DAY(S) ABSENT</td><td colspan="10">' . $daysAbsent . '</td></tr>
      <tr><td class="rc-subject">Remarks</td><td colspan="10"></td></tr>
    </tbody>
  </table>
  </div>
  ' . $scale . '
  <table class="rc-sign">
    <thead><tr><th>PERIOD</th><th>TEACHER</th><th>PARENT/GUARDIAN</th></tr></thead>
    <tbody>' . $signatureRows . '</tbody>
  </table>
  <table class="rc-traits">
    <thead><tr><th>Remarks</th><th>1st Pd.</th><th>2nd Pd.</th><th>3rd Pd.</th><th>4th Pd.</th><th>5th Pd.</th><th>6th Pd.</th></tr></thead>
    <tbody>' . $traitRows . '</tbody>
  </table>
  <div class="rc-promo">
    <h3>PROMOTION STATEMENT</h3>
    <p>' . $promotion . '</p>
    <p>Having conditions in: ______________________________ &nbsp;&nbsp; Asked not to Enroll Next Year: ____________________</p>
    <p>Signed: Registrar ________________________ &nbsp;&nbsp; Approved: Principal ________________________ &nbsp;&nbsp; Dated: ______________</p>
  </div>
  <div class="rc-foot">*ANY ALTERATION ON THIS CARD RENDERS IT INVALID.</div>
</div>';

    return $html;
}
