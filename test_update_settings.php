<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$_POST['show_online_status'] = 0;
$_SESSION['user_id'] = 6; // Jacki Lou Pascual

include_once __DIR__ . '/config/db.php';
include_once __DIR__ . '/includes/functions.php';

$user_id = $_SESSION['user_id'];
$show_online_status = isset($_POST['show_online_status']) ? (int)$_POST['show_online_status'] : null;
$show_last_seen = isset($_POST['show_last_seen']) ? (int)$_POST['show_last_seen'] : null;
$read_receipts = isset($_POST['read_receipts']) ? (int)$_POST['read_receipts'] : null;

$updates = [];
$params = [];

if ($show_online_status !== null) {
    $updates[] = "show_online_status = ?";
    $params[] = $show_online_status;
}
if ($show_last_seen !== null) {
    $updates[] = "show_last_seen = ?";
    $params[] = $show_last_seen;
}
if ($read_receipts !== null) {
    $updates[] = "read_receipts = ?";
    $params[] = $read_receipts;
}

$params[] = $user_id;

$sql = "UPDATE users SET " . implode(", ", $updates) . " WHERE user_id = ?";

echo "SQL: $sql\n";
echo "Params: "; print_r($params);

$res = execute_query($sql, $params);
echo "\nResult: " . ($res ? 'TRUE' : 'FALSE') . "\n";
?>
