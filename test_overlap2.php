<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$conn = new mysqli('localhost', 'root', '', 'BookIT');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$sql = "SELECT reservation_id, user_id, unit_id, check_in_date, check_out_date, status, hold_expiry FROM reservations ORDER BY reservation_id DESC LIMIT 10";
$result = $conn->query($sql);
$out = "";
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $out .= print_r($row, true) . "\n";
    }
}
file_put_contents('test_overlap.txt', $out);
echo "Done";
?>
