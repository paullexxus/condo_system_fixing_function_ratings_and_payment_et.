<?php
header('Content-Type: application/json');
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth.php';

// Check if user is authenticated and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

$target = isset($_POST['target']) ? $_POST['target'] : '';
$subject = isset($_POST['subject']) ? trim($_POST['subject']) : '';
$message = isset($_POST['message']) ? trim($_POST['message']) : '';

if (empty($subject) || empty($message)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Subject and message are required.']);
    exit;
}

// Build query to find matching users
$user_ids = [];
if ($target === 'all') {
    $query = "SELECT user_id FROM users WHERE role = 'renter' AND is_active = 1";
    $result = $conn->query($query);
    while ($row = $result->fetch_assoc()) {
        $user_ids[] = $row['user_id'];
    }
} else if ($target === 'pending') {
    $query = "SELECT DISTINCT user_id FROM reservations WHERE status = 'pending'";
    $result = $conn->query($query);
    while ($row = $result->fetch_assoc()) {
        $user_ids[] = $row['user_id'];
    }
} else if ($target === 'confirmed') {
    $query = "SELECT DISTINCT user_id FROM reservations WHERE status = 'confirmed'";
    $result = $conn->query($query);
    while ($row = $result->fetch_assoc()) {
        $user_ids[] = $row['user_id'];
    }
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid target audience.']);
    exit;
}

if (empty($user_ids)) {
    echo json_encode(['success' => true, 'count' => 0, 'message' => 'No users found for this target audience.']);
    exit;
}

// Insert notifications for all matched users
$insert_query = "INSERT INTO notifications (user_id, title, message, type, is_read, created_at) VALUES (?, ?, ?, 'system', 0, NOW())";
$stmt = $conn->prepare($insert_query);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error preparing notification insert']);
    exit;
}

$success_count = 0;
foreach ($user_ids as $uid) {
    $stmt->bind_param('iss', $uid, $subject, $message);
    if ($stmt->execute()) {
        $success_count++;
    }
}

echo json_encode([
    'success' => true, 
    'count' => $success_count,
    'message' => "Successfully sent $success_count notifications."
]);
?>
