<?php
require_once 'config/db.php';
$table = 'units';
$result = $conn->query("SHOW COLUMNS FROM $table");
$columns = [];
while ($row = $result->fetch_assoc()) {
    $columns[] = $row;
}
echo json_encode($columns, JSON_PRETTY_PRINT);
?>
