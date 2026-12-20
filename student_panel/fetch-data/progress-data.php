<?php
require_once __DIR__ . '/../../assets/security.php';
b44_require_role('student');

error_reporting(0);
include('../../assets/config.php');

// A student may only read their own marks, whatever id the request sends.
$id = (string) $_SESSION['uid'];
$output = array();

$stmt = $conn->prepare("SELECT * FROM `marks` WHERE `student_id`=? ORDER BY `s_no` DESC LIMIT 10");
$stmt->bind_param("s", $id); 
$stmt->execute();
$result2 = $stmt->get_result();


if ($result2->num_rows > 0) {
    while ($row2 = $result2->fetch_assoc()) {
        $examId = $row2['exam_id'];
        $mark = $row2['marks'];

        $stmt3 = $conn->prepare("SELECT * FROM `exams` WHERE `exam_id` = ? LIMIT 1");
        $stmt3->bind_param("s", $examId);
        $stmt3->execute();
        $result3 = $stmt3->get_result();
        $row3 = $result3->fetch_assoc();
        $stmt3->close();

        // Formatting date
        $dateDB = $row3['timestamp'];
        $formattedDate = date("d-m-Y", strtotime($dateDB));

        // Determining status
        $status = "";
        if ((int)$mark >= (int)$row3['passing_marks']) {
            $status = "Pass";
        } else {
            $status = "Fail";
        }

        // Building the output array
        $output[] = array(
            's_id' => $id,
            'exam_id' => $row3['exam_id'],
            'exam_name' => $row3['exam_title'], 
            'date' => $formattedDate,
            'marks' => $mark,
            'status' => $status
        );
    }

    $output[] = array(
        'error'=>'failed' . $result3->num_rows
       );
}
else{
    $output[] = array(
     'error'=>'failed'
    );
}

echo json_encode($output);
?>
