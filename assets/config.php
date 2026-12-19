<?php
    $server = "localhost";
   
    $user = "root";
    $password = "";
    $db = "_sms";
    
    $conn = mysqli_connect($server, $user, $password, $db);

    if (!$conn) {
        header('Location: ../errors/error.html');
        exit();
    }

    require_once __DIR__ . '/migrations.php';
    require_once __DIR__ . '/tenant.php';

    // Bring an existing installation up to date (no-op once applied).
    b44_run_migrations($conn);


?>