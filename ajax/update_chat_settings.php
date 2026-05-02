<?php
include_once '../includes/session.php';
include_once '../includes/functions.php';
include_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_SESSION['user_id'];
    
    // Optional checks defaults to null if not passed
    $show_online_status = isset($_POST['show_online_status']) ? (int)$_POST['show_online_status'] : null;
    $show_last_seen = isset($_POST['show_last_seen']) ? (int)$_POST['show_last_seen'] : null;
    $read_receipts = isset($_POST['read_receipts']) ? (int)$_POST['read_receipts'] : null;
    
    $updates = [];
    $params = [];
    
    if ($show_online_status !== null) {
        $updates[] = "show_online_status = ?";
        $params[] = $show_online_status;
    }
    if ($show_last_seen !== null) {
        $updates[] = "show_last_seen = ?";
        $params[] = $show_last_seen;
    }
    if ($read_receipts !== null) {
        $updates[] = "read_receipts = ?";
        $params[] = $read_receipts;
    }
    
    if (empty($updates)) {
        echo json_encode(['success' => true, 'message' => 'No changes submitted.']);
        exit;
    }
    
    $params[] = $user_id; // For WHERE clause
    
    $sql = "UPDATE users SET " . implode(", ", $updates) . " WHERE user_id = ?";
    
    if (execute_query($sql, $params)) {
        // Also update session variables if we want immediate reflection without db hit
        if ($show_online_status !== null) $_SESSION['show_online_status'] = $show_online_status;
        if ($show_last_seen !== null) $_SESSION['show_last_seen'] = $show_last_seen;
        if ($read_receipts !== null) $_SESSION['read_receipts'] = $read_receipts;
        
        // Push status to pusher/webhook if available (optional)
        echo json_encode(['success' => true, 'message' => 'Settings updated successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update settings.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
}
?>
