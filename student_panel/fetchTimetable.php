<?php
require_once __DIR__ . '/../assets/security.php';
b44_require_role('student');

include('../assets/config.php');
$response = array();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = $_SESSION['uid'];
    $stmt = mysqli_prepare($conn, "SELECT `class`,`section` FROM `students` WHERE `id` = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "s", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result->fetch_assoc();

    $class = $row['class'];
    $section = $row['section'];

    $stmt = mysqli_prepare($conn, "SELECT * FROM `time_table` WHERE `class` = ? AND `section` = ?");
    mysqli_stmt_bind_param($stmt, "ss", $class, $section);
    mysqli_stmt_execute($stmt);
    $result2 = mysqli_stmt_get_result($stmt);

    $daysOfWeek = array('mon', 'tue', 'wed', 'thu', 'fri', 'sat');
    $response['status'] = "success";
    $timetable = array();

    while ($row2 = $result2->fetch_assoc()) {
        foreach ($daysOfWeek as $day) {
            $timetable[$day][] = array(
                "start_time" => $row2['start_time'],
                "subject" => $row2[$day],
                "end_time"=> $row2['end_time']
                
            );
        }
    }

    $response['data'] = $timetable;
} else {
    $response['status'] = "error";
}

echo json_encode($response);
?>
