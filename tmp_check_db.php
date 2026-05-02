<?php
include 'c:/wamp64/www/BookIT/config/db.php';

$res = $conn->query("SHOW COLUMNS FROM units");
$cols = [];
while($row = $res->fetch_assoc()){
    $cols[] = $row;
}
header('Content-Type: application/json');
echo json_encode($cols, JSON_PRETTY_PRINT);
