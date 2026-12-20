<?php
require_once __DIR__ . '/security.php';
b44_require_login();

include("config.php");

if(isset($_SESSION['uid'])){

    if(isset($_POST['theme'])){
        // Only the two themes the UI knows can be stored or echoed back.
        $theme = in_array($_POST['theme'], ['light', 'dark'], true) ? $_POST['theme'] : 'light';
        $uid = $_SESSION['uid'];
        echo $theme;

        // Using prepared statement
        $query = "UPDATE `users` SET `theme` = ? WHERE `users`.`id` = ?";
        $stmt = mysqli_prepare($conn, $query);

        // Bind parameters
        mysqli_stmt_bind_param($stmt, "ss", $theme, $uid);

        // Execute the prepared statement
        mysqli_stmt_execute($stmt);

        // Close the prepared statement
        mysqli_stmt_close($stmt);
    }
}
?>
