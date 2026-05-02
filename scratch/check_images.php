<?php
require_once dirname(__DIR__) . '/config/db.php';
$res = $conn->query("SELECT unit_id, COUNT(*) as cnt FROM unit_images GROUP BY unit_id");
while($row = $res->fetch_assoc()) {
    echo "Unit {$row['unit_id']}: {$row['cnt']} images\n";
}
echo "\nDetailed Paths for Unit 35:\n";
$res = $conn->query("SELECT * FROM unit_images WHERE unit_id = 35");
while($row = $res->fetch_assoc()) {
    print_r($row);
}
