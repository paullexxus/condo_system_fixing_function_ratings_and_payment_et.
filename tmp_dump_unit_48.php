<?php
include 'c:/wamp64/www/BookIT/config/db.php';

$res = $conn->query("SELECT * FROM units WHERE unit_id = 48");
$row = $res->fetch_assoc();

header('Content-Type: application/json');
echo json_encode($row, JSON_PRETTY_PRINT);
