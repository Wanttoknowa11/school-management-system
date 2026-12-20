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

    // Panel pages start the session in their header, but the AJAX endpoints in
    // assets/ include this file directly. Without a session the school lookup
    // below would fall back to school 1 and mix schools' records.
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    require_once __DIR__ . '/migrations.php';
    require_once __DIR__ . '/tenant.php';

    // Bring an existing installation up to date (no-op once applied).
    b44_run_migrations($conn);


?>