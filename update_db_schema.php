<?php
require_once __DIR__ . '/config/db.php';

$sql = "ALTER TABLE amenities ADD COLUMN fee_type VARCHAR(20) DEFAULT 'hourly' AFTER price";

if ($conn->query($sql) === TRUE) {
    echo "Column fee_type added successfully.";
} else {
    // If it already exists it will throw an error, which is fine to ignore for idempotency
    echo "Error updating database or column already exists: " . $conn->error;
}
$conn->close();
?>
