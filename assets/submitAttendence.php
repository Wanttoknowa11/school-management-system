<?php
include('config.php');
session_start();

$response = "Something went wrong!";

if ($_SERVER['REQUEST_METHOD'] == "POST" && isset($_SESSION['uid'])) {

    $schoolId = b44_school_id();
    $decodedData = json_decode(file_get_contents('php://input'), true);

    // Payload: { "date": "2026-12-20", "students": { "<student id>": { "attendence": 1 } } }
    // A bare map of students (older callers) is still accepted and means today.
    $rows = [];
    if (is_array($decodedData)) {
        $rows = isset($decodedData['students']) && is_array($decodedData['students'])
            ? $decodedData['students']
            : $decodedData;
        unset($rows['date']);
    }

    $date = isset($decodedData['date']) ? trim((string) $decodedData['date']) : '';
    if ($date === '') {
        $date = date('Y-m-d');
    }

    $dateObject = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        echo "Invalid date!";
        exit();
    }
    $date = $dateObject->format('Y-m-d');

    if (count($rows) === 0) {
        echo "No students to save!";
        exit();
    }

    // The class and section come from the student's own record, so a register
    // can only ever be written for students of the signed-in school.
    $studentQuery = "SELECT `class`, `section` FROM `students` WHERE `id` = ? AND `school_id` = ?";
    $studentStmt = mysqli_prepare($conn, $studentQuery);

    // One row per student per day: re-submitting corrects the existing register.
    $saveQuery = "INSERT INTO `attendence` (`school_id`, `student_id`, `attendence`, `class`, `section`, `date`)
                  VALUES (?, ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE
                    `attendence` = VALUES(`attendence`),
                    `class` = VALUES(`class`),
                    `section` = VALUES(`section`)";
    $saveStmt = mysqli_prepare($conn, $saveQuery);

    if (!$studentStmt || !$saveStmt) {
        echo "Unable to save attendence!";
        exit();
    }

    $saved = 0;
    foreach ($rows as $studentId => $value) {
        $studentId = (string) $studentId;

        mysqli_stmt_bind_param($studentStmt, "si", $studentId, $schoolId);
        mysqli_stmt_execute($studentStmt);
        $studentResult = mysqli_stmt_get_result($studentStmt);
        $student = $studentResult ? mysqli_fetch_assoc($studentResult) : null;

        if (!$student) {
            continue; // not a student of this school
        }

        $attendence = (isset($value['attendence']) && (int) $value['attendence'] === 1) ? "1" : "0";
        $class = (string) $student['class'];
        $section = (string) $student['section'];

        mysqli_stmt_bind_param($saveStmt, "isssss", $schoolId, $studentId, $attendence, $class, $section, $date);

        if (mysqli_stmt_execute($saveStmt)) {
            $saved++;
        }
    }

    mysqli_stmt_close($studentStmt);
    mysqli_stmt_close($saveStmt);

    $response = $saved > 0 ? "success" : "No students to save!";
} else if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $response = "Session expired, please sign in again.";
}

echo $response;
?>
