<?php
include '../config/db.php';
$res = $conn->query("DESCRIBE units");
while($row = $res->fetch_assoc()){ echo $row['Field'] . " - " . $row['Type'] . "\n"; }
echo "--- RESERVATIONS ---\n";
$res2 = $conn->query("DESCRIBE reservations");
while($row = $res2->fetch_assoc()){ echo $row['Field'] . " - " . $row['Type'] . "\n"; }
?>
