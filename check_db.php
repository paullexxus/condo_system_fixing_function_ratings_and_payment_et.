<?php
require 'config/db.php';
$res = $conn->query("SHOW CREATE TABLE reservations");
if($res){ $row = $res->fetch_assoc(); echo $row['Create Table'] . "\n\n"; }
$res = $conn->query("SHOW CREATE TABLE calls");
if($res){ $row = $res->fetch_assoc(); echo $row['Create Table'] . "\n\n"; } else { echo "Table calls does not exist\n"; }
?>
