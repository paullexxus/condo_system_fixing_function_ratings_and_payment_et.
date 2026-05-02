<?php
include_once __DIR__ . '/config/db.php';
include_once __DIR__ . '/includes/functions.php';

$sql = "SELECT reservation_id, user_id, unit_id, check_in_date, check_out_date, status, hold_expiry FROM reservations ORDER BY reservation_id DESC LIMIT 10";
$rows = get_multiple_results($sql);
file_put_contents('test_overlap.txt', print_r($rows, true));
echo "Done";
?>
