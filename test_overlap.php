<?php
include 'config/db.php';
include 'includes/functions.php';

$res = get_multiple_results("SELECT reservation_id, user_id, unit_id, check_in_date, check_out_date, status, hold_expiry FROM reservations ORDER BY reservation_id DESC LIMIT 10");
print_r($res);
?>
