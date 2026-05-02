<?php
require 'config/db.php';
$res = $conn->query("SELECT DISTINCT role, is_active FROM users");
while($r = $res->fetch_assoc()) {
    echo "Role: '" . $r['role'] . "', Active: '" . $r['is_active'] . "'\n";
}
?>
