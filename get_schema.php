<?php
include_once 'config/db.php';
$res = $conn->query("DESCRIBE reservations");
$schema = [];
while ($row = $res->fetch_assoc()) {
    $schema[] = $row;
}
echo json_encode($schema, JSON_PRETTY_PRINT);
?>
