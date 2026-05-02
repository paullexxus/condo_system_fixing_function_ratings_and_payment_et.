<?php
include 'includes/functions.php';

$r = mysqli_query($conn, 'SELECT * FROM branches LIMIT 5');
echo "BRANCHES:\n";
while($row = mysqli_fetch_assoc($r)) print_r($row);

$r2 = mysqli_query($conn, 'SELECT * FROM units LIMIT 5');
echo "\nUNITS:\n";
while($row2 = mysqli_fetch_assoc($r2)) print_r($row2);
