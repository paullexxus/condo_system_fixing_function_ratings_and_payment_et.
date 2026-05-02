<?php
require_once '../config/db.php';
require_once '../includes/session.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
// Role standardizer
$role = (isset($_SESSION['role']) && $_SESSION['role'] === 'renter') ? 'renter' : 'host';
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'initiate':
        $receiver_id = (int)($_POST['receiver_id'] ?? 0);
        if (!$receiver_id) {
            echo json_encode(['success' => false, 'message' => 'Receiver ID required']);
            exit;
        }
        
        // Check for active booking
        // If renter calling host: reservations where user_id = caller, unit's host_id = receiver
        // If host calling renter: reservations where user_id = receiver, unit's host_id = caller
        if ($role === 'renter') {
            $sql = "SELECT r.reservation_id FROM reservations r JOIN units u ON r.unit_id = u.unit_id 
                    WHERE r.user_id = ? AND u.host_id = ? AND r.status IN ('confirmed', 'checked_in') LIMIT 1";
            $booking = get_single_result($sql, [$user_id, $receiver_id]);
        } else {
            $sql = "SELECT r.reservation_id FROM reservations r JOIN units u ON r.unit_id = u.unit_id 
                    WHERE r.user_id = ? AND u.host_id = ? AND r.status IN ('confirmed', 'checked_in') LIMIT 1";
            $booking = get_single_result($sql, [$receiver_id, $user_id]);
        }
        
        if (!$booking) {
            echo json_encode(['success' => false, 'message' => 'Calls are only permitted for active, confirmed bookings.']);
            exit;
        }
        
        // Prevent multiple ringing calls
        $active_call = get_single_result("SELECT call_id FROM calls WHERE booking_id = ? AND status IN ('ringing', 'answered')", [$booking['reservation_id']]);
        if ($active_call) {
            echo json_encode(['success' => false, 'message' => 'A call is already active for this booking.']);
            exit;
        }

        // Insert call
        $sql = "INSERT INTO calls (booking_id, caller_id, receiver_id, caller_role, call_type, status, created_at) 
                VALUES (?, ?, ?, ?, 'voice', 'ringing', NOW())";
        if (execute_query($sql, [$booking['reservation_id'], $user_id, $receiver_id, $role])) {
            $call_id = $conn->insert_id;
            echo json_encode(['success' => true, 'call_id' => $call_id]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to initiate call. Database error.']);
        }
        break;

    case 'check_incoming':
        // Mark stale ringing calls as missed (older than 45 seconds)
        execute_query("UPDATE calls SET status = 'missed' WHERE status = 'ringing' AND created_at < DATE_SUB(NOW(), INTERVAL 45 SECOND)");
        
        // Check for ringing calls where I am the receiver
        $sql = "SELECT c.call_id, c.caller_id, c.caller_role, u.full_name as caller_name 
                FROM calls c JOIN users u ON c.caller_id = u.user_id 
                WHERE c.receiver_id = ? AND c.status = 'ringing' LIMIT 1";
        $call = get_single_result($sql, [$user_id]);
        
        if ($call) {
            echo json_encode(['success' => true, 'has_call' => true, 'call' => $call]);
        } else {
            echo json_encode(['success' => true, 'has_call' => false]);
        }
        break;

    case 'accept':
        $call_id = (int)($_POST['call_id'] ?? 0);
        if (execute_query("UPDATE calls SET status = 'answered', answered_at = NOW(), started_at = NOW() WHERE call_id = ? AND receiver_id = ? AND status = 'ringing'", [$call_id, $user_id])) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false]);
        }
        break;

    case 'decline':
        $call_id = (int)($_POST['call_id'] ?? 0);
        execute_query("UPDATE calls SET status = 'declined', ended_at = NOW() WHERE call_id = ? AND receiver_id = ? AND status = 'ringing'", [$call_id, $user_id]);
        echo json_encode(['success' => true]);
        break;

    case 'end':
        $call_id = (int)($_POST['call_id'] ?? 0);
        // Compute duration if it was answered
        $sql = "UPDATE calls SET status = 'ended', ended_at = NOW(), 
                duration_seconds = IF(status = 'answered', TIMESTAMPDIFF(SECOND, answered_at, NOW()), duration_seconds) 
                WHERE call_id = ? AND (caller_id = ? OR receiver_id = ?) AND status IN ('ringing', 'answered')";
        execute_query($sql, [$call_id, $user_id, $user_id]);
        echo json_encode(['success' => true]);
        break;

    case 'status':
        $call_id = (int)($_GET['call_id'] ?? 0);
        $call = get_single_result("SELECT status, duration_seconds FROM calls WHERE call_id = ? AND (caller_id = ? OR receiver_id = ?)", [$call_id, $user_id, $user_id]);
        if ($call) {
            echo json_encode(['success' => true, 'status' => $call['status']]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Call not found']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
