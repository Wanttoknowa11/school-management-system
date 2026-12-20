<?php
include('config.php');
$response = array();

if ($_SERVER['REQUEST_METHOD'] == "POST") {

    $jsonData = file_get_contents('php://input');
    $decodedData = json_decode($jsonData, true); 

    $class = $decodedData['class'];
    $section = $decodedData['section'];
    $date = $decodedData['date'];
    $begin = (int) ($decodedData['begin']);
    $limit = (int) ($decodedData['limit']);

    $schoolId = b44_school_id();
    $dateObject = new DateTime($date);      // the day the register was taken
    $date = $dateObject->format('Y-m-d');

    $limitStringPart = "LIMIT ?";       // you can make query at whole

    $query = "SELECT * FROM `attendence` WHERE (`school_id`=? AND `class`=? AND `section`=?) AND `date`=? ORDER BY `s_no` ASC ". $limitStringPart ." OFFSET ? ";
   
    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "isssii", $schoolId, $class, $section, $date, $limit, $begin);

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);

    $sql = "SELECT COUNT(*) FROM `attendence` WHERE (`school_id`=? AND `class`=? AND `section`=?) AND `date`=?";
    $stmt1 = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt1, "isss", $schoolId, $class, $section, $date);
    mysqli_stmt_execute($stmt1);
    mysqli_stmt_bind_result($stmt1, $rowCount);
    mysqli_stmt_fetch($stmt1);

    $response[0] = $rowCount;
    mysqli_stmt_close($stmt1);

    if(mysqli_num_rows($result) > 0){
       
        $counter = 1;
        while($row = mysqli_fetch_assoc($result)){

            $studentId = $row['student_id'];

            $query2 = "SELECT `fname`, `lname`, `image` FROM `students` WHERE `id`=? AND `school_id`=?";
            $stmt2 = mysqli_prepare($conn, $query2);
            mysqli_stmt_bind_param($stmt2, "si", $studentId, $schoolId);
        
            mysqli_stmt_execute($stmt2);
            $result2 = mysqli_stmt_get_result($stmt2);
            mysqli_stmt_close($stmt2);

            if(mysqli_num_rows($result2) > 0){
                $row2 = mysqli_fetch_assoc($result2);


                $pathToFile = ".." . DIRECTORY_SEPARATOR . "studentUploads" . DIRECTORY_SEPARATOR . $row2['image'];

                if (!file_exists($pathToFile)) {
                    $pathToFile = "../images/user.png";
                }

                $status = $row['attendence'] == "0" ? ' <div class="absent">Absent</div>':' <div class="present">Present</div>';

                $response[$counter] = '  <tr>
                <td>'.((int)$begin) + 1 .'.&nbsp;&nbsp;</td>
                <td>'.$studentId.'</td>
                <td class="user">
                    <img src="'.$pathToFile.'">
                    <p>' . ucfirst(strtolower($row2['fname'])). " " .strtolower($row2['lname']) . '</p>
                </td>

                <td>
                    '.$status.'
                </td>
            </tr>';
            }else{
                $response[0] = "No_Data";
            }
            $counter++;
            $begin++;
        }
    }else{

        $response[0] = "No_Data";
    }


} else {
    $response[0] = "Something went wrong!2";
}


echo json_encode($response);


?>