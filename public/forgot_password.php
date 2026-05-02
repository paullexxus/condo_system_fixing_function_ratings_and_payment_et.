<?php
// Forgot Password - Send OTP
// Form to request a password reset OTP sent to registered email

include_once '../includes/public_session.php';
include_once '../includes/functions.php';
include_once '../config/file_paths.php';
// Ensure mail helper is available
include_once __DIR__ . '/../includes/email_integration.php';
// No role check here — allow guests to request OTP

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_otp'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Security validation failed. Please try again.';
    } else {
        $email = sanitize_input($_POST['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Check if user exists (include role and active status)
            $user = get_single_result("SELECT user_id, email, full_name, role, is_active FROM users WHERE email = ?", [$email]);
            if (!$user) {
                $error = 'No account found with that email.';
            } else {
                // For privileged roles, enforce stricter checks
                if (in_array($user['role'], ['admin', 'host'])) {
                    if (empty($user['is_active'])) {
                        $error = 'Account is inactive. Contact support.';
                    } else {
                        // Check if email verification column exists and require it if present
                        global $conn;
                        $colRes = $conn->query("SHOW COLUMNS FROM users LIKE 'email_verified'");
                        if ($colRes && $colRes->num_rows > 0) {
                            $meta = get_single_result("SELECT email_verified FROM users WHERE user_id = ?", [$user['user_id']]);
                            if (empty($meta['email_verified'])) {
                                $error = 'Account email is not verified. Please verify email before resetting password.';
                            }
                        }
                    }
                }

                // If an error was set above for privileged users, stop before generating OTP
                if (!empty($error)) {
                    // log the blocked reset attempt for auditing
                    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                    $log = sprintf("[%s] BLOCKED_RESET_REQUEST user_id=%s email=%s role=%s ip=%s\n", date('c'), $user['user_id'], $user['email'], $user['role'] ?? 'unknown', $ip);
                    @file_put_contents(__DIR__ . '/../logs/reset_attempts.log', $log, FILE_APPEND);
                }

                // Generate 6-digit OTP (plaintext for email only)
                try {
                    $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                } catch (Exception $e) {
                    $otp = rand(100000, 999999);
                }

                // Expiry: 10 minutes from now
                $expirySeconds = 10 * 60;
                $otpExpiry = date('Y-m-d H:i:s', time() + $expirySeconds);

                // Hash the OTP before saving (do not store plaintext)
                $otpHash = password_hash($otp, PASSWORD_DEFAULT);

                // Save hashed OTP into `otp_verifications` table (separate table for OTPs)
                // purpose = 'reset_password', attempts = 0, is_used = 0
                $saved = execute_query(
                    "INSERT INTO otp_verifications (user_id, email, otp_code, purpose, expires_at, attempts, is_used) VALUES (?, ?, ?, 'reset_password', ?, 0, 0)",
                    [$user['user_id'], $user['email'], $otpHash, $otpExpiry]
                );

                if ($saved) {
                    // Save email and user_id in session for next steps
                    $_SESSION['reset_user_id'] = $user['user_id'];
                    $_SESSION['reset_email'] = $user['email'];

                    // Send OTP via email (uses mail(); configure SMTP on server)
                    $to = $user['email'];
                    $subject = 'Your BookIT Password Reset Code';
                    $messageBody = "Hello " . ($user['full_name'] ?? '') . ",\n\n" .
                        "We received a request to reset your password. Use the following OTP (one-time code) to verify your identity:\n\n" .
                        "OTP: " . $otp . "\n\n" .
                        "This code will expire in 10 minutes. If you did not request this, please ignore this email.\n\n" .
                        "— BookIT Team";

                    $headers = 'From: no-reply@localhost' . "\r\n" .
                        'Reply-To: no-reply@localhost' . "\r\n" .
                        'X-Mailer: PHP/' . phpversion();

                    // Send via PHPMailer helper (falls back to mail())
                    if (function_exists('sendEmailViaPhpMail')) {
                        $mailSent = sendEmailViaPhpMail($to, $user['full_name'], $subject, nl2br(htmlspecialchars($messageBody)) );
                    } else {
                        $mailSent = @mail($to, $subject, $messageBody, $headers);
                    }

                    // Log the OTP issuance for auditing (timestamp + IP)
                    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                    $log = sprintf("[%s] OTP_ISSUED user_id=%s email=%s role=%s ip=%s mail_sent=%s\n", date('c'), $user['user_id'], $user['email'], $user['role'] ?? 'unknown', $ip, $mailSent ? '1' : '0');
                    @file_put_contents(__DIR__ . '/../logs/reset_attempts.log', $log, FILE_APPEND);

                    if ($mailSent) {
                        $message = 'OTP sent to your email. Please check your inbox.';
                    } else {
                        $message = 'OTP generated and saved. (Mail delivery failed - check server SMTP settings.)';
                    }

                    // Redirect user to verify page to enter OTP
                    header('Location: verify_otp.php');
                    exit;
                } else {
                    $error = 'Failed to save OTP. Please try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Forgot Password</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui']
                    }
                }
            }
        }
    </script>
</head>
<body class="min-h-screen bg-gradient-to-br from-orange-50 via-red-50 to-orange-50 font-sans">
    <div class="flex items-center justify-center min-h-screen px-4 py-8">
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl overflow-hidden">
            <!-- Header Section -->
            <div class="bg-gradient-to-r from-orange-500 via-red-500 to-orange-600 px-8 py-12 text-white">
                <div class="flex flex-col items-center mb-4">
                    <h1 class="text-3xl font-bold">Forgot Password?</h1>
                    <p class="text-sm text-white/90 text-center mt-1">We'll send a code to reset your password</p>
                </div>
            </div>

            <div class="p-8 sm:p-10">
                <?php if ($error): ?>
                    <div class="mb-4 rounded-lg bg-red-50 border-l-4 border-red-500 p-4 text-sm text-red-700 flex items-start">
                        <svg class="w-5 h-5 mr-3 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                        </svg>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($message): ?>
                    <div class="mb-4 rounded-lg bg-green-50 border-l-4 border-green-500 p-4 text-sm text-green-700 flex items-start">
                        <svg class="w-5 h-5 mr-3 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                        <span><?php echo htmlspecialchars($message); ?></span>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" class="space-y-5" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div>
                        <label for="email" class="block text-sm font-semibold text-gray-700 mb-2">Registered Email Address</label>
                        <input id="email" name="email" type="email" required
                            class="w-full rounded-lg border border-gray-300 px-4 py-3 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent placeholder-gray-400 transition"
                            placeholder="name@example.com">
                    </div>

                    <div class="pt-2">
                        <button type="submit" name="send_otp" class="w-full inline-flex items-center justify-center rounded-lg px-4 py-3 text-white font-semibold shadow-lg hover:shadow-xl transition bg-gradient-to-r from-orange-500 to-red-500 hover:from-orange-600 hover:to-red-600">
                            Send OTP
                        </button>
                    </div>

                    <!-- Divider -->
                    <div class="my-6 border-t border-gray-300"></div>

                    <!-- Links -->
                    <div class="text-center space-y-3">
                        <div class="text-sm text-gray-600">
                            Remembered your password?
                            <a href="login.php" class="text-orange-600 hover:text-orange-700 hover:underline font-semibold transition">Back to Login</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
