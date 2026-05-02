<?php
// ajax/async_mailer.php
// Standalone Async Worker for Email Dispatch
// Doesn't start a session to prevent session lock blocking!

ignore_user_abort(true);
set_time_limit(0);

// Close connection Early (Works on some FastCGI setups)
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    // Standard Output Buffer Workaround
    ob_end_clean();
    header("Connection: close");
    ignore_user_abort(true); 
    ob_start();
    echo '{"status": "queued"}';
    $size = ob_get_length();
    header("Content-Length: $size");
    ob_end_flush();
    flush();
    if (session_id()) session_write_close(); // release any locks if somehow started
}

// Security Check
$secret = $_POST['secret'] ?? '';
if ($secret !== 'internal_bookit_async_token_99_xy12') {
    die();
}

$to = $_POST['to'] ?? '';
$to_name = $_POST['to_name'] ?? '';
$subject = $_POST['subject'] ?? '';
$message = $_POST['message'] ?? '';

if (empty($to) || empty($message)) die();

// Flag to tell email_integration.php NOT to loop back to cURL
define('IS_ASYNC_WORKER', true);

require_once dirname(__DIR__) . '/includes/email_integration.php';

// Actually execute PHPMailer in the background
sendEmailViaPhpMail($to, $to_name, $subject, $message);
?>
