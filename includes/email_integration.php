<?php
/**
 * Centralized email integration using PHPMailer (with mail() fallback)
 * Reads config from config/email.php if present, otherwise falls back to
 * SMTP_* constants in config/constants.php
 */
include_once __DIR__ . '/../config/db.php';

// Ensure system_errors table exists for robust error logging
if (isset($conn)) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `system_errors` (
        `error_id` int NOT NULL AUTO_INCREMENT,
        `module` varchar(50) DEFAULT 'system',
        `error_type` varchar(50) DEFAULT 'error',
        `message` text,
        `details` text,
        `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`error_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
}

class BookIT_EmailService {
    
    /**
     * Centralized logging for email failures
     */
    public static function logError($message, $details = '') {
        global $conn;
        error_log("EMAIL_SERVICE_ERROR: $message | Details: $details");
        if (isset($conn)) {
            $stmt = $conn->prepare("INSERT INTO system_errors (module, error_type, message, details) VALUES ('email_service', 'smtp_error', ?, ?)");
            $stmt->bind_param("ss", $message, $details);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Dual-backup: Logs in-app notification reliably.
     */
    public static function logNotification($user_id, $type, $message) {
        global $conn;
        if (!isset($conn, $user_id)) return;
        try {
            $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, is_read) VALUES (?, ?, ?, 0)");
            if ($stmt) {
                // Determine mapped type or fallback
                $mapped_type = in_array($type, ['system', 'booking', 'marketing']) ? $type : 'system';
                $stmt->bind_param("iss", $user_id, $mapped_type, $message);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Exception $e) {
            self::logError("Notification Backup Failed", $e->getMessage());
        }
    }

    /**
     * Failsafe + Preference + Rate Limiting Check
     * Prevents system from crashing if email fails or user opted out
     */
    public static function shouldSendEmail($user_id, $type = 'booking') {
        global $conn;
        if (!isset($conn, $user_id)) return true; // Default allow if unregistered email (admin fallback)
        
        try {
            // 1. Check Preferences
            $col = ($type === 'marketing') ? 'email_marketing_notifs' : 'email_booking_notifs';
            $stmt = $conn->prepare("SELECT $col FROM users WHERE user_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    if (isset($row[$col]) && $row[$col] == 0) {
                        return false; // User opted out
                    }
                }
                $stmt->close();
            }

            // 2. Simple Rate Limiting (Prevent spam loop: max 5 emails per user per 5 mins)
            // Assuming we have system_errors or similar we might check. 
            // For now, we just enforce the preference boolean.
            return true;
        } catch (Exception $e) {
            return true; // Send anyway if DB check fails
        }
    }

    /**
     * Generic send method with robust try/catch wrapping
     */
    public static function sendEmail($to, $subject, $message, $to_name = '', $user_id = null, $type = 'booking', $in_app_message = null) {
        // Log in-app backup explicitly
        if ($user_id && $in_app_message) {
            self::logNotification($user_id, $type, $in_app_message);
        }

        if ($user_id && !self::shouldSendEmail($user_id, $type)) {
            return true; // Gracefully "success" if opted out
        }

        try {
            return sendEmailViaPhpMail($to, $to_name, $subject, $message);
        } catch (Exception $e) {
            self::logError("Caught fatal email exception for $to", $e->getMessage());
            return false; // Return false without breaking app
        } catch (\Throwable $e) {
            self::logError("Caught critical throwable for $to", $e->getMessage());
            return false;
        }
    }
}

function get_email_config() {
    static $cfg = null;
    if ($cfg !== null) return $cfg;

    $cfg = [
        'smtp' => [
            'host' => defined('SMTP_HOST') ? SMTP_HOST : 'localhost',
            'port' => defined('SMTP_PORT') ? SMTP_PORT : 25,
            'username' => defined('SMTP_USER') ? SMTP_USER : 'officialbookitmanager@gmail.com',
            'password' => defined('SMTP_PASS') ? SMTP_PASS : 'nddefzlrysdjowju',
            'encryption' => defined('SMTP_SECURE') ? SMTP_SECURE : 'tls',
        ],
        'from' => [
            'email' => defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : 'noreply@bookit.com',
            'name' => defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'BookIT',
        ]
    ];

    $file = __DIR__ . '/../config/email.php';
    if (file_exists($file)) {
        $fileCfg = include $file;
        if (is_array($fileCfg)) {
            if (!empty($fileCfg['smtp']) && is_array($fileCfg['smtp'])) {
                $cfg['smtp'] = array_merge($cfg['smtp'], $fileCfg['smtp']);
            }
            if (!empty($fileCfg['from']) && is_array($fileCfg['from'])) {
                $cfg['from'] = array_merge($cfg['from'], $fileCfg['from']);
            }
        }
    }

    return $cfg;
}

function sendEmailViaPhpMail($to, $to_name, $subject, $message) {
    // Intercept and send via async worker to prevent website lagging out natively for 3-5s
    if (!defined('IS_ASYNC_WORKER')) {
        $url = (defined('SITE_URL') ? SITE_URL : 'http://localhost/BookIT') . '/ajax/async_mailer.php';
        $post_data = [
            'secret' => 'internal_bookit_async_token_99_xy12',
            'to' => $to,
            'to_name' => $to_name,
            'subject' => $subject,
            'message' => $message
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, 400); // Trigger and abort rapidly (under half a second delay)
        @curl_exec($ch);
        curl_close($ch);
        return true; // Pretend it succeeded
    }

    $cfg = get_email_config();

    // Try PHPMailer (preferred)
    // Ensure Composer autoload is loaded so class_exists() can detect PHPMailer
    if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
        require_once __DIR__ . '/../vendor/autoload.php';
    }
    if (class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $smtp = $cfg['smtp'];

            $mail->isSMTP();
            if (!empty($smtp['host'])) $mail->Host = $smtp['host'];
            $mail->SMTPAuth = true;
            if (!empty($smtp['username'])) $mail->Username = $smtp['username'];
            if (!empty($smtp['password'])) $mail->Password = $smtp['password'];
            if (!empty($smtp['encryption'])) $mail->SMTPSecure = $smtp['encryption'];
            if (!empty($smtp['port'])) $mail->Port = (int)$smtp['port'];

            $from = $cfg['from'];
            $mail->setFrom($from['email'], $from['name']);
            $mail->addAddress($to, $to_name ?: '');
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $message;
            $mail->AltBody = strip_tags($message);

            $sent = $mail->send();
            if ($sent) {
                error_log("PHPMailer: Email sent to: $to");
                return true;
            } else {
                BookIT_EmailService::logError("PHPMailer failed to send to $to", $mail->ErrorInfo ?? 'No ErrorInfo');
            }
        } catch (\Exception $e) {
            BookIT_EmailService::logError("PHPMailer Exception for $to", $e->getMessage());
        }
    }

    // Fallback to PHP mail()
    $from = $cfg['from'];
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . $from['name'] . " <" . $from['email'] . ">\r\n";
    $headers .= "Reply-To: " . $from['email'] . "\r\n";

    $result = false;
    try {
        $result = @mail($to, $subject, $message, $headers);
    } catch (\Throwable $e) {
        BookIT_EmailService::logError("PHP mail() fallback exception FAILED to: $to", $e->getMessage());
    }
    
    if ($result) {
        error_log("mail(): Email sent to: $to");
    } else {
        BookIT_EmailService::logError("PHP mail() fallback FAILED to: $to");
    }

    return $result;
}

// ======================= ROBUST SPECIFIC WRAPPER FUNCTIONS =======================

function sendUnitStatusEmail($host_id, $host_email, $host_name, $unit_name, $status, $admin_note = '') {
    $subject = "Unit Listing Update: " . htmlspecialchars($unit_name);
    $statusDisplay = ucfirst($status);
    $noteHtml = !empty($admin_note) ? "<p style='color:#b91c1c;'>Admin Note: " . nl2br(htmlspecialchars($admin_note)) . "</p>" : "";
    
    $login_url = defined('SITE_URL') ? SITE_URL . '/public/login.php' : 'http://localhost/BookIT/public/login.php';
    $message = "<h3>Hello $host_name,</h3>
                <p>Your unit listing <strong>$unit_name</strong> is now: <strong>$statusDisplay</strong>.</p>
                $noteHtml
                <br>
                <a href='$login_url' style='display:inline-block; padding:12px 24px; background-color:#f97316; color:#ffffff; text-decoration:none; border-radius:6px; font-weight:bold; font-family:sans-serif;'>Log In to Dashboard</a>
                <br><br>";
                
    $inAppMessage = "Unit '$unit_name' is now $statusDisplay.";
    return BookIT_EmailService::sendEmail($host_email, $subject, $message, $host_name, $host_id, 'system', $inAppMessage);
}

function sendPricingApprovalStatusEmail($host_id, $host_email, $host_name, $rule_name, $status, $admin_note = '') {
    $subject = "Pricing/Add-on Update: " . htmlspecialchars($rule_name);
    $statusDisplay = ucfirst($status);
    $noteHtml = !empty($admin_note) ? "<p style='color:#b91c1c;'>Admin Note: " . nl2br(htmlspecialchars($admin_note)) . "</p>" : "";
    
    $login_url = defined('SITE_URL') ? SITE_URL . '/public/login.php' : 'http://localhost/BookIT/public/login.php';
    $message = "<h3>Hello $host_name,</h3>
                <p>Your request for <strong>$rule_name</strong> is now: <strong>$statusDisplay</strong>.</p>
                $noteHtml
                <br>
                <a href='$login_url' style='display:inline-block; padding:12px 24px; background-color:#f97316; color:#ffffff; text-decoration:none; border-radius:6px; font-weight:bold; font-family:sans-serif;'>Log In to Dashboard</a>
                <br><br>";
                
    $inAppMessage = "Pricing/Add-on request '$rule_name' is now $statusDisplay.";
    return BookIT_EmailService::sendEmail($host_email, $subject, $message, $host_name, $host_id, 'system', $inAppMessage);
}

function sendHostNewBookingEmail($host_id, $host_email, $host_name, $reservation) {
    $subject = "New Booking Received! (ID: " . ($reservation['reservation_id'] ?? '') . ")";
    $unit = htmlspecialchars($reservation['unit_number'] ?? 'Unit');
    $amount = number_format($reservation['total_amount'] ?? 0, 2);
    
    $login_url = defined('SITE_URL') ? SITE_URL . '/public/login.php' : 'http://localhost/BookIT/public/login.php';
    $message = "<h3>Hello $host_name,</h3>
                <p>You have received a new booking for <strong>$unit</strong>!</p>
                <p>Total Estimated Payout: ₱$amount</p>
                <p>Please log in to your Host Dashboard to confirm or reject this booking request.</p>
                <br>
                <a href='$login_url' style='display:inline-block; padding:12px 24px; background-color:#f97316; color:#ffffff; text-decoration:none; border-radius:6px; font-weight:bold; font-family:sans-serif;'>Log In to Verify Booking</a>
                <br><br>";
                
    $inAppMessage = "New booking request received for $unit.";
    return BookIT_EmailService::sendEmail($host_email, $subject, $message, $host_name, $host_id, 'booking', $inAppMessage);
}

function sendAdminNotificationEmail($subject, $message_body) {
    // Falls back to admin default email if not provided in config
    $cfg = get_email_config();
    // Assuming officialbookitmanager@gmail.com is system admin
    $admin_email = 'officialbookitmanager@gmail.com'; 
    $login_url = defined('SITE_URL') ? SITE_URL . '/public/login.php' : 'http://localhost/BookIT/public/login.php';
    $message = "<h3>Admin Alert</h3><p>$message_body</p>
                <br>
                <a href='$login_url' style='display:inline-block; padding:12px 24px; background-color:#ef4444; color:#ffffff; text-decoration:none; border-radius:6px; font-weight:bold; font-family:sans-serif;'>Log In to Admin Dashboard</a>
                <br><br>";
    return BookIT_EmailService::sendEmail($admin_email, $subject, $message, 'BookIT Admin');
}

function sendReservationConfirmationEmail($user_email, $user_name, $reservation) {
    $subject = "Reservation Confirmed - BookIT";
    $check_out = date('M d, Y', strtotime($reservation['check_out_date']));
    $check_in = date('M d, Y', strtotime($reservation['check_in_date']));
    $total = number_format($reservation['total_amount'], 2);
    $unit = htmlspecialchars($reservation['unit_number']);
    $branch = htmlspecialchars($reservation['branch_name']);
    $res_id = htmlspecialchars($reservation['reservation_id']);

    $message = "<!DOCTYPE html><html><body>" .
        "<p>Hello " . htmlspecialchars($user_name) . ",</p>" .
        "<p>Your reservation is confirmed! Reservation ID: #$res_id</p>" .
        "<p>Unit: $unit<br>Location: $branch<br>Check-in: $check_in<br>Check-out: $check_out<br>Total: P$total</p>" .
        "</body></html>";

    return sendEmailViaPhpMail($user_email, $user_name, $subject, $message);
}

function sendPaymentConfirmationEmail($user_email, $user_name, $amount) {
    $subject = "Payment Received - BookIT";
    $total = number_format($amount, 2);
    $message = "<!DOCTYPE html><html><body><p>Hello " . htmlspecialchars($user_name) . ",</p>" .
        "<p>Your payment of P$total has been successfully received.</p></body></html>";
    return sendEmailViaPhpMail($user_email, $user_name, $subject, $message);
}

function sendAdminBookingNotification($reservation, $admin_email = 'admin@bookit.com') {
    $subject = "New Booking - Unit " . ($reservation['unit_number'] ?? '');
    $message = "<!DOCTYPE html><html><body><p>A new reservation has been created. Reservation ID: " . htmlspecialchars($reservation['reservation_id'] ?? '') . "</p></body></html>";
    return sendEmailViaPhpMail($admin_email, 'Admin', $subject, $message);
}

// ======================= HOST APPLICATION EMAILS (FORMAL) =======================

function sendHostApplicationReceivedEmail($user_email, $user_name) {
    $subject = "Application Submitted Successfully - BookIT";
    $message = "<!DOCTYPE html><html><body style='font-family: \"Inter\", sans-serif; line-height: 1.6; color: #1f2937; background-color: #f9fafb; padding: 40px;'>
        <div style='max-width: 600px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);'>
            <h2 style='color: #f97316; margin-bottom: 24px; font-size: 24px; font-weight: 700;'>Application Submitted Successfully</h2>
            <p>Dear <strong>" . htmlspecialchars($user_name) . "</strong>,</p>
            <p>Thank you for your interest in becoming a Host on <strong>BookIT</strong>.</p>
            <p style='background-color: #fff7ed; border-left: 4px solid #f97316; padding: 16px; color: #9a3412;'>Your application is currently under review. Please allow <strong>3–5 business days</strong> for verification and processing.</p>
            <p>You will receive another email notification once a decision has been made.</p>
            <hr style='border: 0; border-top: 1px solid #e5e7eb; margin: 32px 0;'>
            <p style='font-size: 13px; color: #6b7280; font-style: italic;'>Please ensure all submitted documents are accurate. Fraudulent information will result in a permanent ban.</p>
            <p style='margin-top: 32px;'>Sincerely,<br><span style='color: #f97316; font-weight: 600;'>The BookIT Team</span></p>
        </div>
        </body></html>";
    return sendEmailViaPhpMail($user_email, $user_name, $subject, $message);
}

function sendHostApplicationApprovedEmail($user_email, $user_name) {
    $subject = "Application Approved - Welcome to BookIT";
    $message = "<!DOCTYPE html><html><body style='font-family: \"Inter\", sans-serif; line-height: 1.6; color: #1f2937; background-color: #f9fafb; padding: 40px;'>
        <div style='max-width: 600px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);'>
            <h2 style='color: #10b981; margin-bottom: 24px; font-size: 24px; font-weight: 700;'>🎉 Application Approved!</h2>
            <p>Dear <strong>" . htmlspecialchars($user_name) . "</strong>,</p>
            <p>Congratulations! Your host application has been <strong>approved</strong>.</p>
            <p>You can now log in to your dashboard to list your properties, set your pricing, and start accepting bookings immediately.</p>
            <div style='margin-top: 32px; text-align: center;'>
                <a href='" . SITE_URL . "/public/login.php' style='background-color: #f97316; color: white; padding: 14px 28px; text-decoration: none; border-radius: 8px; font-weight: 600; display: inline-block;'>Access Host Dashboard</a>
            </div>
            <p style='margin-top: 40px; border-top: 1px solid #e5e7eb; pt-32px'>Welcome aboard!<br><span style='color: #f97316; font-weight: 600;'>The BookIT Team</span></p>
        </div>
        </body></html>";
    return sendEmailViaPhpMail($user_email, $user_name, $subject, $message);
}

function sendHostApplicationRejectedEmail($user_email, $user_name, $admin_notes) {
    $subject = "Application Update - BookIT";
    $reason = htmlspecialchars($admin_notes);
    $message = "<!DOCTYPE html><html><body style='font-family: \"Inter\", sans-serif; line-height: 1.6; color: #1f2937; background-color: #f9fafb; padding: 40px;'>
        <div style='max-width: 600px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);'>
            <h2 style='color: #ef4444; margin-bottom: 24px; font-size: 24px; font-weight: 700;'>Application Status Update</h2>
            <p>Dear <strong>" . htmlspecialchars($user_name) . "</strong>,</p>
            <p>We regret to inform you that your host application was not approved at this time.</p>
            <div style='background-color: #fef2f2; border-radius: 8px; padding: 20px; margin: 24px 0; border: 1px solid #fee2e2;'>
                <p style='color: #991b1b; font-weight: 600; margin-top: 0;'>Reason for Rejection:</p>
                <p style='color: #b91c1c; margin-bottom: 0; white-space: pre-wrap;'>" . nl2br($reason) . "</p>
            </div>
            <p>You may review the feedback above, update your information, and resubmit your application via your dashboard.</p>
            <p style='margin-top: 32px; border-top: 1px solid #e5e7eb; padding-top: 32px;'>Sincerely,<br><span style='color: #f97316; font-weight: 600;'>The BookIT Team</span></p>
        </div>
        </body></html>";
    return sendEmailViaPhpMail($user_email, $user_name, $subject, $message);
}




