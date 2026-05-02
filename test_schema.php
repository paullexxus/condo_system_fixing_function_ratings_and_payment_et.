<?php
include_once __DIR__ . '/config/db.php';
include_once __DIR__ . '/includes/functions.php';

$sql = "DESCRIBE reservations";
$rows = get_multiple_results($sql);
file_put_contents('test_schema.txt', print_r($rows, true));
echo "Done";
?>
