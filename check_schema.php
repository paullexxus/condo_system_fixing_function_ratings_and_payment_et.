<?php
require_once __DIR__ . '/config/db.php';
$res = $conn->query("DESCRIBE unit_addons");
$columns = [];
while ($row = $res->fetch_assoc()) {
    $columns[] = $row['Field'] . " " . $row['Type'];
}
echo implode("\n", $columns);
?>
