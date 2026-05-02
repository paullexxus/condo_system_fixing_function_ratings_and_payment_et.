<?php
require 'config/db.php';
$res = $conn->query("SHOW COLUMNS FROM notifications");
$cols = [];
while($r = $res->fetch_assoc()) $cols[] = $r['Field'];
echo "Columns: " . implode(", ", $cols);
?>
