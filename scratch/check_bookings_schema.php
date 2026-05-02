<?php
require_once 'config/db.php';
$table = 'bookings';
$result = $conn->query("DESCRIBE $table");
if ($result) {
    echo "Schema for $table:\n";
    while($row = $result->fetch_assoc()) {
        printf("%-20s | %-20s | %-10s | %-10s\n", $row['Field'], $row['Type'], $row['Null'], $row['Key']);
    }
} else {
    echo "Table $table not found or error: " . $conn->error;
}
?>
