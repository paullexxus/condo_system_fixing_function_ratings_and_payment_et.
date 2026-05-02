<?php
/**
 * Hardened AJAX Handler: Process Unit Moderation Decision
 * Actions: approve, reject, flag
 * Features: Double Validation, CSRF Protection, Audit Logging, and Notifications.
 */
header('Content-Type: application/json');

include '../includes/session.php';
include '../includes/functions.php';
include_once '../config/db.php';
// Email helpers
@include_once __DIR__ . '/../includes/email_integration.php';
@include_once __DIR__ . '/../includes/email_functions.php';

// 1. ELITE SECURITY: Role Protection
checkRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// 2. CSRF & IDEMPOTENCY PROTECTION
$csrf_token = $_POST['csrf_token'] ?? '';
if (!verifyCSRFToken($csrf_token)) {
    echo json_encode(['success' => false, 'message' => 'Security token mismatch. Please refresh.']);
    exit;
}

$idempotency_key = $_POST['idempotency_key'] ?? '';
if (!isIdempotent($idempotency_key, 'unit_moderation')) {
    echo json_encode(['success' => false, 'message' => 'Duplicate request detected. Action already processed.']);
    exit;
}

$admin_id = $_SESSION['user_id'];
$unit_id = isset($_POST['unit_id']) ? intval($_POST['unit_id']) : 0;
$action = $_POST['action'] ?? ''; // approve, reject, flag
$reason = sanitize_input($_POST['reason'] ?? '');
$flag_details = sanitize_input($_POST['flag_details'] ?? '');
$flag_type = sanitize_input($_POST['flag_type'] ?? 'General');

if (!$unit_id || !in_array($action, ['approve', 'reject', 'flag'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required moderation data.']);
    exit;
}

try {
    $conn->begin_transaction();

    // Fetch initial state for audit & host notification
    $unit = get_single_result("SELECT unit_name, host_id, approval_status FROM units WHERE unit_id = ?", [$unit_id]);
    if (!$unit) throw new Exception("Unit not found");

    if ($action === 'approve' || $action === 'reject') {
        $new_status = ($action === 'approve') ? 'approved' : 'rejected';
        
        if ($action === 'reject' && empty($reason)) {
            throw new Exception("Rejection requires a mandatory reason.");
        }

        // [Hardening] Approval Guard: Final Image Verification
        if ($action === 'approve') {
            $imgCount = get_single_result("SELECT COUNT(*) as count FROM unit_images WHERE unit_id = ?", [$unit_id]);
            if ($imgCount['count'] == 0) {
                throw new Exception("Security Violation: Unit must have at least 1 image before approval.");
            }
        }

        // 3. DOUBLE VALIDATION: Ensure status transition only from pending
        $stmt = $conn->prepare("
            UPDATE units 
            SET approval_status = ?, 
                rejection_reason = ?, 
                reviewed_at = NOW(),
                review_locked_by = NULL, 
                review_locked_at = NULL 
            WHERE unit_id = ? AND approval_status = 'pending'
        ");
        $stmt->bind_param("ssi", $new_status, $reason, $unit_id);
        $stmt->execute();

        if ($stmt->affected_rows === 0) {
            throw new Exception("Action failed. Unit may have already been moderated by another admin.");
        }

        // 4. AUDIT LOGGING
        logAudit($admin_id, 'unit_moderation', 'unit', $unit_id, "Decision: " . strtoupper($action) . ". Reason: $reason", $unit['approval_status'], $new_status);

        // 5. NOTIFICATIONS (In-system + Email)
        $unit_name_safe = $unit['unit_name'];
        $host = get_single_result("SELECT email, full_name FROM users WHERE user_id = ?", [$unit['host_id']]);

        if ($action === 'approve') {
            $notif_title = "Unit Approval: {$unit_name_safe} is now Published!";
            $notif_msg = "Good news! The admin has approved your unit '{$unit_name_safe}'. It is now visible and bookable by potential renters on our platform. Good luck!";
            $redirect = SITE_URL . "/host/unit_management.php?unit_id=" . $unit_id;

            // In-system notification
            $notif_ok = sendNotification($unit['host_id'], $notif_title, $notif_msg, 'unit', 'system', null, $redirect, $unit_id, 'normal');
            if (!$notif_ok) {
                error_log("NOTIF_FAIL: Failed to send approval notification to host {$unit['host_id']} for unit {$unit_id}.");
            }

            // Email (HTML) via robust centralized helper
            if ($host && !empty($host['email'])) {
                sendUnitStatusEmail($unit['host_id'], $host['email'], $host['full_name'], $unit_name_safe, 'Approved', '');
            }

        } else {
            // reject
            $notif_title = "Update on your Unit Submission: {$unit_name_safe}";
            $notif_msg = "Thank you for submitting your unit '{$unit_name_safe}'. We're sorry, but we cannot approve it at this time due to the following reason: Reason: {$reason} You may edit and resubmit your listing after correcting the issues.";
            $redirect = SITE_URL . "/host/unit_management.php?unit_id=" . $unit_id . "&edit=1";

            // In-system notification with admin note
            $notif_ok = sendNotification($unit['host_id'], $notif_title, $notif_msg, 'unit', 'system', $reason, $redirect, $unit_id, 'normal');
            if (!$notif_ok) {
                error_log("NOTIF_FAIL: Failed to send rejection notification to host {$unit['host_id']} for unit {$unit_id}. Reason: {$reason}");
            }

            // Email via robust centralized helper
            if ($host && !empty($host['email'])) {
                sendUnitStatusEmail($unit['host_id'], $host['email'], $host['full_name'], $unit_name_safe, 'Rejected', $reason);
            }
        }

    } else if ($action === 'flag') {
        if (empty($flag_details)) throw new Exception("Flagging requires prohibited content details.");

        // Insert into flags table (does not change approval_status)
        execute_query("INSERT INTO unit_flags (unit_id, flag_type, details, flagged_by) VALUES (?, ?, ?, ?)", 
            [$unit_id, $flag_type, $flag_details, $admin_id]);

        // Log the flag in audit
        logAudit($admin_id, 'unit_flagged', 'unit', $unit_id, "Flagged for: $flag_type. Details: $flag_details");
        
        // Lock remains active for further review or we can release it
        // User requirements imply "Takeover/Expiration" so we might release it 
        // after flagging if the admin is done "flagging" and moving on.
        execute_query("UPDATE units SET review_locked_by = NULL, review_locked_at = NULL WHERE unit_id = ?", [$unit_id]);
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => "Unit successfully " . ($action === 'flag' ? 'flagged' : $action . 'd') . "."]);

} catch (Exception $e) {
    if (isset($conn) && method_exists($conn, 'rollback')) {
        try { $conn->rollback(); } catch (Throwable $ex) { /* ignore rollback errors */ }
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
