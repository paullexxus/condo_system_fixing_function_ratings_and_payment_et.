<?php
require_once 'config/db.php';
$table = 'bookings';
$res = $conn->query("DESCRIBE $table");
$cols = [];
if ($res) {
    while($row = $res->fetch_assoc()) {
        $cols[] = $row;
    }
}
file_put_contents('scratch/bookings_schema.json', json_encode($cols, JSON_PRETTY_PRINT));
echo "Schema dumped to scratch/bookings_schema.json\n";
?>
