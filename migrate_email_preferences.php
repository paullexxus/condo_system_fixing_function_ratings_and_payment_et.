<?php
include_once __DIR__ . '/includes/db_connect.php';

try {
    $conn->query("ALTER TABLE users ADD COLUMN email_booking_notifs TINYINT(1) DEFAULT 1");
    echo "Added email_booking_notifs.\n";
} catch (Exception $e) {
    echo "Notice: " . $e->getMessage() . "\n";
}

try {
    $conn->query("ALTER TABLE users ADD COLUMN email_marketing_notifs TINYINT(1) DEFAULT 1");
    echo "Added email_marketing_notifs.\n";
} catch (Exception $e) {
    echo "Notice: " . $e->getMessage() . "\n";
}
?>
