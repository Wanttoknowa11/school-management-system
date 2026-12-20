<?php
/**
 * Public school registration: creates a school workspace plus its first
 * administrator account, then signs that administrator in.
 *
 * Self-contained on purpose (no CDN assets) so it stays usable on the slow
 * connections the platform targets.
 */
error_reporting(0);
require_once __DIR__ . '/assets/security.php';
b44_start_session();

require_once __DIR__ . '/assets/config.php';

$counties = [
    'Bomi', 'Bong', 'Gbarpolu', 'Grand Bassa', 'Grand Cape Mount', 'Grand Gedeh',
    'Grand Kru', 'Lofa', 'Margibi', 'Maryland', 'Montserrado', 'Nimba',
    'River Cess', 'River Gee', 'Sinoe',
];

$errors = [];
$form = [
    'school_name' => '',
    'county' => 'Montserrado',
    'city' => '',
    'school_phone' => '',
    'admin_fname' => '',
    'admin_lname' => '',
    'email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $value) {
        $form[$key] = isset($_POST[$key]) ? trim($_POST[$key]) : '';
    }
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $confirm = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if ($form['school_name'] === '') {
        $errors[] = 'Enter the school name.';
    }
    if ($form['admin_fname'] === '') {
        $errors[] = 'Enter your first name.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Use a password with at least 6 characters.';
    } elseif ($password !== $confirm) {
        $errors[] = 'The two passwords do not match.';
    }

    if (!$errors) {
        $check = mysqli_prepare($conn, "SELECT `id` FROM `users` WHERE `email` = ? LIMIT 1");
        if ($check) {
            mysqli_stmt_bind_param($check, 's', $form['email']);
            mysqli_stmt_execute($check);
            $checkResult = mysqli_stmt_get_result($check);
            if ($checkResult && mysqli_num_rows($checkResult) > 0) {
                $errors[] = 'An account with this email already exists. Try signing in instead.';
            }
            mysqli_stmt_close($check);
        }
    }

    if (!$errors) {
        // Readable, unique URL slug from the school name.
        $base = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $form['school_name']), '-'));
        if ($base === '') {
            $base = 'school';
        }
        $slug = $base;
        $suffix = 1;
        while (true) {
            $takenStmt = mysqli_prepare($conn, "SELECT `s_no` FROM `schools` WHERE `slug` = ? LIMIT 1");
            $isTaken = false;
            if ($takenStmt) {
                mysqli_stmt_bind_param($takenStmt, 's', $slug);
                mysqli_stmt_execute($takenStmt);
                $takenResult = mysqli_stmt_get_result($takenStmt);
                $isTaken = $takenResult && mysqli_num_rows($takenResult) > 0;
                mysqli_stmt_close($takenStmt);
            }
            if (!$isTaken) {
                break;
            }
            $suffix++;
            $slug = $base . '-' . $suffix;
        }

        $publicId = 'SCH' . date('ymd') . random_int(100, 999);
        $userId = 'A' . date('ymd') . random_int(1000, 9999);
        $hash = password_hash($password, PASSWORD_DEFAULT);

        mysqli_begin_transaction($conn);

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO `schools`
                (`id`, `name`, `slug`, `city`, `county`, `phone`, `email`,
                 `currency`, `academic_year`, `current_term`, `terms_per_year`)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'LRD', '2026/2027', 'First Term', 3)"
        );
        mysqli_stmt_bind_param(
            $stmt,
            'sssssss',
            $publicId,
            $form['school_name'],
            $slug,
            $form['city'],
            $form['county'],
            $form['school_phone'],
            $form['email']
        );
        $schoolOk = mysqli_stmt_execute($stmt);
        $schoolNo = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        $userOk = false;
        if ($schoolOk) {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO `users` (`id`, `email`, `password_hash`, `role`, `theme`, `school_id`)
                 VALUES (?, ?, ?, 'admin', 'light', ?)"
            );
            mysqli_stmt_bind_param($stmt, 'sssi', $userId, $form['email'], $hash, $schoolNo);
            $userOk = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        $adminOk = false;
        if ($userOk) {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO `admins`
                    (`id`, `fname`, `lname`, `dob`, `phone`, `gender`, `address`, `school_id`)
                 VALUES (?, ?, ?, '', ?, '', '', ?)"
            );
            mysqli_stmt_bind_param($stmt, 'ssssi', $userId, $form['admin_fname'], $form['admin_lname'], $form['school_phone'], $schoolNo);
            $adminOk = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        if ($schoolOk && $userOk && $adminOk) {
            mysqli_commit($conn);
            session_regenerate_id(true);
            $_SESSION['uid'] = $userId;
            $_SESSION['role'] = 'admin';
            $_SESSION['school_id'] = (int) $schoolNo;
            header('Location: admin_panel/dashboard.php');
            exit();
        }

        mysqli_rollback($conn);
        $errors[] = 'We could not create the school. Please try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register your school</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: #f4f6f9;
            color: #1f2933;
            padding: 24px 16px 48px;
        }
        .card {
            max-width: 560px;
            margin: 0 auto;
            background: #fff;
            border-radius: 14px;
            padding: 24px 20px 28px;
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.08);
        }
        h1 { font-size: 1.35rem; margin: 0 0 4px; }
        p.lead { margin: 0 0 20px; color: #52606d; font-size: 0.95rem; }
        h2 {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #7b8794;
            margin: 22px 0 10px;
        }
        label { display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 4px; }
        input, select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #cbd2d9;
            border-radius: 8px;
            font-size: 1rem;
            margin-bottom: 12px;
            background: #fff;
        }
        input:focus, select:focus { outline: 2px solid #ffb703; border-color: #ffb703; }
        .row { display: flex; gap: 12px; }
        .row > div { flex: 1; }
        button {
            width: 100%;
            padding: 13px;
            border: 0;
            border-radius: 8px;
            background: #ffb703;
            color: #1f2933;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 8px;
        }
        .errors {
            background: #ffe3e3;
            color: #a4161a;
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 0.9rem;
            margin-bottom: 16px;
        }
        .errors ul { margin: 0; padding-left: 18px; }
        .foot { text-align: center; margin-top: 18px; font-size: 0.9rem; color: #52606d; }
        .foot a { color: #0b6e4f; font-weight: 600; }
        @media (max-width: 480px) {
            .row { flex-direction: column; gap: 0; }
        }
    </style>
</head>

<body>
    <div class="card">
        <h1>Register your school</h1>
        <p class="lead">Set up your school workspace and an administrator account. Fees are recorded in Liberian dollars.</p>

        <?php if ($errors): ?>
            <div class="errors">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="register-school.php">
            <h2>School</h2>
            <label for="school_name">School name</label>
            <input type="text" id="school_name" name="school_name" required
                value="<?php echo htmlspecialchars($form['school_name']); ?>">

            <div class="row">
                <div>
                    <label for="county">County</label>
                    <select id="county" name="county">
                        <?php foreach ($counties as $county): ?>
                            <option value="<?php echo htmlspecialchars($county); ?>"
                                <?php echo $form['county'] === $county ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($county); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="city">City or town</label>
                    <input type="text" id="city" name="city" value="<?php echo htmlspecialchars($form['city']); ?>">
                </div>
            </div>

            <label for="school_phone">School phone</label>
            <input type="tel" id="school_phone" name="school_phone"
                value="<?php echo htmlspecialchars($form['school_phone']); ?>">

            <h2>Administrator account</h2>
            <div class="row">
                <div>
                    <label for="admin_fname">First name</label>
                    <input type="text" id="admin_fname" name="admin_fname" required
                        value="<?php echo htmlspecialchars($form['admin_fname']); ?>">
                </div>
                <div>
                    <label for="admin_lname">Last name</label>
                    <input type="text" id="admin_lname" name="admin_lname"
                        value="<?php echo htmlspecialchars($form['admin_lname']); ?>">
                </div>
            </div>

            <label for="email">Email</label>
            <input type="email" id="email" name="email" required
                value="<?php echo htmlspecialchars($form['email']); ?>">

            <label for="password">Password</label>
            <input type="password" id="password" name="password" minlength="6" required>

            <label for="confirm_password">Confirm password</label>
            <input type="password" id="confirm_password" name="confirm_password" minlength="6" required>

            <button type="submit">Create school workspace</button>
        </form>

        <div class="foot">Already registered? <a href="login.php">Sign in</a></div>
    </div>
</body>

</html>
