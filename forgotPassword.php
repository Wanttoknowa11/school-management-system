<?php
/**
 * Password reset: request an OTP by email, verify it, then set a new password.
 *
 * The reset state lives in the session and is bound to the requested address:
 * a password can only be changed after the OTP mailed to that same address was
 * verified, within 10 minutes and 5 attempts. SMTP credentials come from the
 * environment (B44_SMTP_*), never from this file.
 */
error_reporting(0);

require_once __DIR__ . '/assets/security.php';
b44_start_session();

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/assets/config.php';

const B44_OTP_TTL = 600;      // seconds an OTP stays valid
const B44_OTP_MAX_ATTEMPTS = 5;
const B44_OTP_RESEND_SECONDS = 60;

$response = ['status' => '', 'message' => ''];

/** Reset state for this session, or null when there is none. */
function b44_reset_state(): ?array
{
    if (!isset($_SESSION['reset']) || !is_array($_SESSION['reset'])) {
        return null;
    }
    $state = $_SESSION['reset'];
    if (!isset($state['expires']) || (int) $state['expires'] < time()) {
        unset($_SESSION['reset']);
        return null;
    }
    return $state;
}

function b44_clear_reset(): void
{
    unset($_SESSION['reset']);
}

if (isset($_POST['otp'], $_POST['email'])) {
    // Step 2: verify the mailed code.
    $email = (string) $_POST['email'];
    $otp = trim((string) $_POST['otp']);
    $state = b44_reset_state();

    if ($state === null || !hash_equals((string) $state['email'], $email)) {
        $response['status'] = 'ERROR';
        $response['message'] = 'Your code expired. Please request a new one.';
    } elseif ((int) $state['attempts'] >= B44_OTP_MAX_ATTEMPTS) {
        b44_clear_reset();
        $response['status'] = 'ERROR';
        $response['message'] = 'Too many attempts. Please request a new code.';
    } elseif (!hash_equals((string) $state['otp_hash'], hash('sha256', $otp))) {
        $_SESSION['reset']['attempts'] = (int) $state['attempts'] + 1;
        $response['status'] = 'ERROR';
        $response['message'] = 'Invalid OTP!';
    } else {
        $_SESSION['reset']['verified'] = true;
        $_SESSION['reset']['attempts'] = 0;
        $response['status'] = 'success';
        $response['message'] = 'otp matched';
    }
} elseif (isset($_POST['password'], $_POST['email'])) {
    // Step 3: set the new password, only after the OTP was verified.
    $email = (string) $_POST['email'];
    $password = (string) $_POST['password'];
    $state = b44_reset_state();

    if ($state === null || empty($state['verified']) || !hash_equals((string) $state['email'], $email)) {
        $response['status'] = 'ERROR';
        $response['message'] = 'Verify your email code before changing the password.';
    } elseif (strlen($password) < 8) {
        $response['status'] = 'ERROR';
        $response['message'] = 'Use a password with at least 8 characters.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = mysqli_prepare($conn, 'UPDATE `users` SET `password_hash` = ? WHERE `email` = ?');
        $updated = false;
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ss', $passwordHash, $email);
            mysqli_stmt_execute($stmt);
            $updated = mysqli_stmt_affected_rows($stmt) > 0;
            mysqli_stmt_close($stmt);
        }

        if ($updated) {
            b44_clear_reset();
            session_regenerate_id(true);
            $response['status'] = 'update_success';
            $response['message'] = 'Password successfully updated';
        } else {
            $response['status'] = 'ERROR';
            $response['message'] = 'Unable to update password...!';
        }
    }
} elseif (isset($_POST['email'])) {
    // Step 1: mail a fresh code.
    $email = trim((string) $_POST['email']);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !b44_domain_exists($email)) {
        $response['status'] = 'ERROR';
        $response['message'] = 'Invalid email!';
    } else {
        $lastSent = isset($_SESSION['reset']['sent_at']) ? (int) $_SESSION['reset']['sent_at'] : 0;
        $sameEmail = isset($_SESSION['reset']['email']) && $_SESSION['reset']['email'] === $email;

        if ($sameEmail && (time() - $lastSent) < B44_OTP_RESEND_SECONDS) {
            $response['status'] = 'ERROR';
            $response['message'] = 'Please wait a minute before requesting another code.';
        } else {
            $stmt = mysqli_prepare($conn, 'SELECT `id` FROM `users` WHERE `email` = ? LIMIT 1');
            $exists = false;
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $email);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $exists = $result && mysqli_num_rows($result) > 0;
                mysqli_stmt_close($stmt);
            }

            if (!$exists) {
                $response['status'] = 'ERROR';
                $response['message'] = 'Email not found!';
            } else {
                $otp = (string) random_int(100000, 999999);
                $_SESSION['reset'] = [
                    'email' => $email,
                    'otp_hash' => hash('sha256', $otp),
                    'expires' => time() + B44_OTP_TTL,
                    'attempts' => 0,
                    'verified' => false,
                    'sent_at' => time(),
                ];

                $sent = b44_send_otp_email($email, $otp);
                if ($sent === true) {
                    $response['status'] = 'success';
                    $response['email'] = $email;
                } else {
                    b44_clear_reset();
                    $response['status'] = 'ERROR';
                    $response['message'] = 'Something went wrong!';
                }
            }
        }
    }
} else {
    $response['status'] = 'ERROR';
    $response['message'] = 'Something went wrong!';
}

echo json_encode($response);

function b44_domain_exists(string $email): bool
{
    $parts = explode('@', $email);
    if (count($parts) !== 2 || $parts[1] === '') {
        return false;
    }
    return checkdnsrr($parts[1], 'MX');
}

/**
 * Send the OTP with the SMTP account configured in the environment.
 * Returns true when the mail was accepted, or a string explaining why not.
 */
function b44_send_otp_email(string $receiver, string $otp)
{
    $host = (string) getenv('B44_SMTP_HOST');
    $user = (string) getenv('B44_SMTP_USERNAME');
    $pass = (string) getenv('B44_SMTP_PASSWORD');
    $from = (string) getenv('B44_SMTP_FROM');

    if ($host === '' || $user === '' || $pass === '') {
        error_log('[base44] password reset email not sent: B44_SMTP_* is not configured');
        return 'SMTP is not configured';
    }

    require_once __DIR__ . '/phpmailer/src/Exception.php';
    require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
    require_once __DIR__ . '/phpmailer/src/SMTP.php';

    $port = (int) (getenv('B44_SMTP_PORT') ?: 587);
    $secure = strtolower((string) (getenv('B44_SMTP_SECURE') ?: 'tls'));

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $port;
        $mail->setFrom($from !== '' ? $from : $user);
        $mail->addAddress($receiver);
        $mail->isHTML(true);
        $mail->Subject = 'OTP Verification email';
        $mail->Body = '<h3>OTP Verification email</h3><p>Your one time password is <b>' . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') . '</b>. It expires in 10 minutes.</p><p>This email is computer generated so please do not reply this email.</p>';
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('[base44] password reset email failed: ' . $mail->ErrorInfo);
        return 'send failed';
    }
}
