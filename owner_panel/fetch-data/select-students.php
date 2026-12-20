<?php
require_once __DIR__ . '/../../assets/security.php';
b44_require_role('owner');

 include("../../assets/config.php");
$class = isset($_POST['select']) ? (string) $_POST['select'] : '';
if ($class !== "") {
    $stmt = mysqli_prepare($conn, "SELECT * FROM students WHERE class = ?");
    mysqli_stmt_bind_param($stmt, "s", $class);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = mysqli_query($conn, "SELECT * FROM students");
}

if (mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
        $row = array_map('b44_e', $row);
        echo "<tr>
              <th scope='row'>" . $row['s_no'] . "</th>
              <td>" . $row['fname'] . "  " . $row['lname'] . "</td>
              <td>" . $row['class'] . " " . $row['section'] . "</td>
              <td>
                  <a href='modal-student.php?id=" . $row['id'] . "'>
                      <button id='view-more' data-id='" . $row['id'] . "' style='height: 35px; width: 100px; background-color: skyblue; color: white; border: none; border-radius: 8px; text-decoration: none;'>View More</button>
                  </a>
              </td>
              </tr>";
    }
}
?>
