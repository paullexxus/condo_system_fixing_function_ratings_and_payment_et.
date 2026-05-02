<?php
require 'config/db.php';
$res = $conn->query("SELECT notification_id, title, type, is_archived, created_at FROM notifications WHERE user_id IN (9, 17, 18, 23) ORDER BY created_at DESC LIMIT 10");
while($r = $res->fetch_assoc()) {
    echo "ID: " . $r['notification_id'] . ", Title: " . $r['title'] . ", Type: " . $r['type'] . ", Archived: " . $r['is_archived'] . ", Date: " . $r['created_at'] . "\n";
}
?>
