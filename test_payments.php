<?php
include_once __DIR__ . '/config/db.php';
include_once __DIR__ . '/includes/functions.php';

$sql = "DESCRIBE payments";
$rows = get_multiple_results($sql);
file_put_contents('test_payments.txt', print_r($rows, true));
echo "Done";
?>
