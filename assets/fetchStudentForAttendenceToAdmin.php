<?php
include("config.php");
session_start();
error_reporting(1);

$response = array();
if ($_SERVER['REQUEST_METHOD'] == "POST" && isset($_SESSION['uid'])) {

    $schoolId = b44_school_id();
    $decodedData = json_decode(file_get_contents('php://input'), true);

    $class = $decodedData['class'];
    $section = $decodedData['section'];

    $date = isset($decodedData['date']) ? trim((string) $decodedData['date']) : '';
    $dateObject = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        $dateObject = new DateTime();
    }
    $date = $dateObject->format('Y-m-d');

    // The register already stored for this class on the chosen day, so an
    // existing register opens with the marks that were saved instead of
    // being blocked.
    $registerQuery = "SELECT `student_id`, `attendence` FROM `attendence`
                      WHERE `school_id` = ? AND `class` = ? AND `section` = ? AND `date` = ?";
    $registerStmt = mysqli_prepare($conn, $registerQuery);
    mysqli_stmt_bind_param($registerStmt, "isss", $schoolId, $class, $section, $date);
    mysqli_stmt_execute($registerStmt);
    $registerResult = mysqli_stmt_get_result($registerStmt);
    $register = array();
    if ($registerResult) {
        while ($registerRow = mysqli_fetch_assoc($registerResult)) {
            $register[$registerRow['student_id']] = $registerRow['attendence'];
        }
    }
    mysqli_stmt_close($registerStmt);

    // Working days are the days this class actually had a register taken.
    $workingDaysQuery = "SELECT COUNT(DISTINCT `date`) FROM `attendence`
                         WHERE `school_id` = ? AND `class` = ? AND `section` = ? AND `date` <= ?";
    $stmt3 = mysqli_prepare($conn, $workingDaysQuery);
    mysqli_stmt_bind_param($stmt3, "isss", $schoolId, $class, $section, $date);
    mysqli_stmt_execute($stmt3);
    mysqli_stmt_bind_result($stmt3, $workingDays);
    mysqli_stmt_fetch($stmt3);
    mysqli_stmt_close($stmt3);

    $query = "SELECT * FROM `students`
              WHERE `class` = ? AND `section` = ? AND `school_id` = ?
              ORDER BY `fname` ASC, `lname` ASC;";

    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "ssi", $class, $section, $schoolId);

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($result) > 0) {
        $response[0] = count($register) > 0 ? "ALREADY_TAKEN" : "READY_TO_TAKE";

        $count = 1;
        $response[1] = "";
        while ($row = mysqli_fetch_assoc($result)) {

            $pathToFile = ".." . DIRECTORY_SEPARATOR . "studentUploads" . DIRECTORY_SEPARATOR . $row['image'];

            if (!file_exists($pathToFile)) {
                $pathToFile = "../images/user.png";
            }

            $presentquery = "SELECT COUNT(*)
                             FROM `attendence`
                             WHERE `student_id` = ?
                             AND `attendence` = ?
                             AND `school_id` = ?
                             AND `date` <= ?";
            $stmt2 = mysqli_prepare($conn, $presentquery);
            $temp = "1";
            mysqli_stmt_bind_param($stmt2, "ssis", $row['id'], $temp, $schoolId, $date);
            mysqli_stmt_execute($stmt2);
            mysqli_stmt_bind_result($stmt2, $presentCount);
            mysqli_stmt_fetch($stmt2);
            mysqli_stmt_close($stmt2);

            $present = (int) $presentCount;
            $percent = 0;
            if ($workingDays != 0) {
                $percent = (int) (($present / $workingDays) * 100);
            }

            $isPresent = isset($register[$row['id']]) && (string) $register[$row['id']] === "1";
            $checked = $isPresent ? " checked" : "";

            $response[1] .= '<tr>
                                <td>' . $count . '.&nbsp;&nbsp;</td>
                                <td class="student_id">' . $row['id'] . '</td>
                                <td class="user">
                                    <img src="' . $pathToFile . '">
                                    <p>' . ucfirst(strtolower($row['fname'])) . " " . strtolower($row['lname']) . '</p>
                                </td>
                                <td class="text-center"> ' . $workingDays . '</td>
                                <td class="text-center"> ' . $present . '</td>
                                <td class="text-center">' . $percent . '%</td>
                                <td>
                                    <label class="switch">
                                        <input type="checkbox" class="attendenceCheckbox"' . $checked . '>
                                        <span class="slider round"></span>
                                    </label>
                                </td>
                            </tr>';
            $count++;
        }
    } else {
        $response[0] = "READY_TO_TAKE";
        $response[1] = "No Data";
    }

    $response[2] = $date;
} else {
    $response[0] = "Something went wrong!";
}
echo json_encode($response);

?>
