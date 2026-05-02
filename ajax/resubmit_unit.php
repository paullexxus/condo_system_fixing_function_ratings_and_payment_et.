<?php
// Ajax handler for unit resubmission
include '../includes/session.php';
include '../includes/functions.php';
include_once '../config/db.php';
checkRole(['host', 'manager']);

header('Content-Type: application/json');

$host_id = $_SESSION['user_id'];
$unit_id = isset($_POST['unit_id']) ? (int)$_POST['unit_id'] : 0;

if (!$unit_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid unit ID.']);
    exit;
}

try {
    // 1. Ownership & Status Check
    $unit = get_single_result("SELECT unit_name, approval_status FROM units WHERE unit_id = ? AND host_id = ?", [$unit_id, $host_id]);
    if (!$unit) {
        throw new Exception("Unit not found or unauthorized.");
    }

    if ($unit['approval_status'] !== 'rejected') {
        throw new Exception("Only rejected units can be resubmitted.");
    }

    // 2. Hardened Validation: Minimum 1 Image Required
    $imgCount = get_single_result("SELECT COUNT(*) as count FROM unit_images WHERE unit_id = ?", [$unit_id]);
    if ($imgCount['count'] == 0) {
        throw new Exception("Validation Failed: At least 1 image is required before resubmitting for approval.");
    }

    $updated_by_role = $_SESSION['role'];
    $updated_by_id = $_SESSION['user_id'];

    $stmt = $conn->prepare("
        UPDATE units 
        SET approval_status = 'pending', 
            rejection_reason = NULL, 
            review_locked_by = NULL, 
            review_locked_at = NULL,
            updated_by_role = ?,
            updated_by_id = ?,
            updated_at = NOW()
        WHERE unit_id = ? AND host_id = ?
    ");
    $stmt->bind_param("siii", $updated_by_role, $updated_by_id, $unit_id, $host_id);
    
    if ($stmt->execute()) {
        // Log Audit
        // Fetch current unit snapshot to store in audit metadata (so admins can see what changed)
        $current_unit = get_single_result("SELECT * FROM units WHERE unit_id = ?", [$unit_id]);
        $meta = [
            'snapshot' => $current_unit,
            'note' => "Resubmission by host (cleared rejection_reason)."
        ];
        logAudit($host_id, 'unit_resubmission', 'unit', $unit_id, "Unit '{$unit['unit_name']}' resubmitted for approval after rejection.", 'rejected', 'pending', $meta);
        // Notify all admins about the resubmission
        $admins = get_multiple_results("SELECT user_id, full_name FROM users WHERE role = 'admin' AND is_active = 1");
        $host_info = get_single_result("SELECT full_name, email FROM users WHERE user_id = ?", [$host_id]);
        $host_name = $host_info['full_name'] ?? ('Host ' . $host_id);
        $title = "Unit Resubmission: {$unit['unit_name']}";
        $message = "{$host_name} has resubmitted Unit #{$unit_id} ('{$unit['unit_name']}') for moderation. Please review the changes.";
        $redirect = SITE_URL . "/admin/pending_units.php?unit_id=" . $unit_id;
        foreach ($admins as $adm) {
            sendNotification($adm['user_id'], $title, $message, 'approval', 'system', null, $redirect, $unit_id, 'urgent');
        }

        echo json_encode([
            'success' => true, 
            'message' => 'Unit resubmitted successfully! It is now back in the moderation queue.'
        ]);
    } else {
        throw new Exception("Database update failed.");
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
