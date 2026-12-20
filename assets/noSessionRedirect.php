<?php
  require_once __DIR__ . '/security.php';
  b44_start_session();
  if (!isset($_SESSION['uid'])) {
        header("Location: ../");
        exit();
  }

?>