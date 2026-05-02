<?php
include_once __DIR__ . '/config/db.php';
include_once __DIR__ . '/includes/functions.php';

$res = get_multiple_results("SELECT user_id, full_name, show_online_status, show_last_seen, read_receipts FROM users LIMIT 10");
echo "USERS DATA:\n";
print_r($res);
?>
