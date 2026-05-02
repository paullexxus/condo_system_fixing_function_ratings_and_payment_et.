<?php
include '../config/db.php';
if (!isset($conn)) {
    die("Database connection failed. Check your config path.");
}
$res = $conn->query("DESCRIBE units");
while($row = $res->fetch_assoc()) {
    echo $row['Field'] . " (" . $row['Type'] . ")\n";
}
