<?php
/**
 * Shared security helpers.
 *
 * Endpoints and pages include this file so that:
 *  - sessions are started with hardened cookie flags in one place,
 *  - unauthenticated requests are rejected before any query or upload runs,
 *  - uploaded files are validated against an extension/MIME allowlist,
 *  - output can be escaped consistently with b44_e().
 *
 * config.php is loaded here so role checks can fall back to the database for
 * sessions created before the role was stored in the session.
 */

require_once __DIR__ . '/config.php';

if (!function_exists('b44_e')) {

    /** Escape a value for HTML text and quoted attribute contexts. */
    function b44_e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Start the session with hardened cookie flags (safe to call repeatedly). */
    function b44_start_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $https = isset($_SERVER['HTTPS']) ? strtolower((string) $_SERVER['HTTPS']) : '';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => ($https !== '' && $https !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
    }

    /** Reject the request unless a user is signed in. */
    function b44_require_login(): void
    {
        b44_start_session();
        if (empty($_SESSION['uid'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Please sign in to continue.']);
            exit();
        }
    }

    /** Role of the signed-in user, cached in the session. */
    function b44_current_role(): string
    {
        b44_start_session();
        if (isset($_SESSION['role']) && is_string($_SESSION['role']) && $_SESSION['role'] !== '') {
            return $_SESSION['role'];
        }
        if (empty($_SESSION['uid'])) {
            return '';
        }

        global $conn;
        $role = '';
        if (isset($conn) && $conn) {
            $stmt = mysqli_prepare($conn, 'SELECT `role` FROM `users` WHERE `id` = ? LIMIT 1');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $_SESSION['uid']);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $row = $result ? mysqli_fetch_assoc($result) : null;
                mysqli_stmt_close($stmt);
                if ($row) {
                    $role = (string) $row['role'];
                    $_SESSION['role'] = $role;
                }
            }
        }
        return $role;
    }

    /** Reject the request unless the signed-in user has one of $roles. */
    function b44_require_role($roles): void
    {
        b44_require_login();
        $roles = (array) $roles;
        if (!in_array(b44_current_role(), $roles, true)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'You do not have access to this action.']);
            exit();
        }
    }

    /**
     * Validate an uploaded file and return its lowercase extension.
     *
     * Returns null when the upload failed, is too large, has an extension that
     * is not allowed, or its detected MIME type does not match that extension.
     * Callers build the stored filename themselves from the returned extension,
     * so a user-supplied name can never become a .php file in a served folder.
     */
    function b44_upload_extension($file, array $allowed, int $maxBytes = 20971520): ?string
    {
        if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name'], $file['size'])) {
            return null;
        }
        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            return null;
        }
        if (!is_uploaded_file((string) $file['tmp_name'])) {
            return null;
        }
        if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxBytes) {
            return null;
        }

        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            return null;
        }

        $mimeMap = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'txt' => ['text/plain'],
            'csv' => ['text/plain', 'text/csv', 'application/csv'],
            'zip' => ['application/zip', 'application/x-zip-compressed'],
            'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        ];

        if (isset($mimeMap[$ext]) && function_exists('mime_content_type')) {
            $detected = mime_content_type((string) $file['tmp_name']);
            if (is_string($detected) && $detected !== '' && !in_array($detected, $mimeMap[$ext], true)) {
                return null;
            }
        }

        return $ext;
    }
}
