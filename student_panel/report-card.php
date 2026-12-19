<?php include("../assets/noSessionRedirect.php"); ?>

<?php include("./verifyRoleRedirect.php"); ?>

<?php
include_once("../assets/config.php");
include_once("../assets/reportCard.php");

rc_ensure_schema($conn);

$id = $_SESSION['uid'];
$sessions = rc_sessions($conn);
$sessionYear = isset($_GET['session']) ? (int)$_GET['session'] : rc_current_session_year();
if (!in_array($sessionYear, $sessions, true)) {
    $sessionYear = rc_current_session_year();
}
$student = rc_student($conn, $id);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Card</title>

    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <link rel="shortcut icon" href="../images/1.png">
    <link rel="stylesheet" href="style.css">

    <style>
        body {
            overflow-y: scroll;
        }

        .rc-page {
            width: 92%;
            margin: 2rem auto;
        }

        .rc-year-form {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .rc-year-form label {
            font-weight: 600;
        }

        .rc-year-form select {
            padding: 6px 10px;
            border-radius: 8px;
            border: 1px solid #ccc;
        }
    </style>
</head>

<body>
    <header>
        <div class="logo">
            <img src="./images/logo.png" alt="">
            <h2>E<span class="danger">R</span>P</h2>
        </div>
        <div class="navbar">
            <a href="index.php">
                <span class="material-icons-sharp">home</span>
                <h3>Home</h3>
            </a>
            <a href="timetable.php">
                <span class="material-icons-sharp">today</span>
                <h3>Time Table</h3>
            </a>
            <a href="exam.php">
                <span class="material-icons-sharp">grid_view</span>
                <h3>Examination</h3>
            </a>
            <a href="report-card.php" class="active">
                <span class="material-icons-sharp">description</span>
                <h3>Report Card</h3>
            </a>
            <a href="workspace.php">
                <span class="material-icons-sharp">folder</span>
                <h3>Workspace</h3>
            </a>
            <a href="password.php">
                <span class="material-icons-sharp">password</span>
                <h3>Change Password</h3>
            </a>
            <a href="logout.php">
                <span class="material-icons-sharp">logout</span>
                <h3>Logout</h3>
            </a>
        </div>
        <div class="theme-toggler">
            <span class="material-icons-sharp active">light_mode</span>
            <span class="material-icons-sharp">dark_mode</span>
        </div>
    </header>

    <main>
        <div class="rc-page">
            <h2>Report Card</h2>
            <form method="get" action="report-card.php" class="rc-year-form">
                <label for="session">School Year</label>
                <select name="session" id="session" onchange="this.form.submit()">
                    <?php foreach ($sessions as $year): ?>
                        <option value="<?php echo $year; ?>" <?php echo $year === $sessionYear ? 'selected' : ''; ?>>
                            <?php echo rc_session_label($year); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php
            if ($student) {
                echo rc_render_card($conn, $student, $sessionYear);
            } else {
                echo '<p>Student record not found.</p>';
            }
            ?>
        </div>
    </main>
</body>

<script src="app.js"></script>

</html>
