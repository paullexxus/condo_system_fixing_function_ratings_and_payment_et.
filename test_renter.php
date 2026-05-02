<?php
require 'config/db.php';
$res = $conn->query("SELECT user_id, full_name, role, is_active FROM users WHERE full_name LIKE '%Antonio%' OR full_name LIKE '%Paul%'");
while($r = $res->fetch_assoc()) {
    echo "ID: " . $r['user_id'] . ", Name: " . $r['full_name'] . ", Role: " . $r['role'] . ", Active: " . $r['is_active'] . "\n";
}
?>
