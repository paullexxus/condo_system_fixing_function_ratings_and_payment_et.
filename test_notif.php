<?php
// Test send_bulk_notification.php
require 'config/db.php';

$user_ids = [];
$query = "SELECT user_id FROM users WHERE role = 'renter' AND is_active = 1";
$result = $conn->query($query);
while ($row = $result->fetch_assoc()) {
    $user_ids[] = $row['user_id'];
}

echo "Found " . count($user_ids) . " active renters.\n";

if (empty($user_ids)) {
    exit;
}

$subject = "Test Update";
$message = "Test message";

$insert_query = "INSERT INTO notifications (user_id, title, message, type, is_read, created_at) VALUES (?, ?, ?, 'system', 0, NOW())";
$stmt = $conn->prepare($insert_query);

if (!$stmt) {
    echo "SQL Prepare Error: " . $conn->error;
    exit;
}

$success_count = 0;
foreach ($user_ids as $uid) {
    $stmt->bind_param('iss', $uid, $subject, $message);
    if ($stmt->execute()) {
        $success_count++;
    } else {
        echo "Insert Error for $uid: " . $stmt->error . "\n";
    }
}

echo "Success count: " . $success_count;
?>
