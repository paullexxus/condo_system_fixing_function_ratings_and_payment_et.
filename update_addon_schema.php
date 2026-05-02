<?php
require_once __DIR__ . '/config/db.php';

$sql1 = "ALTER TABLE unit_addons ADD COLUMN status VARCHAR(20) DEFAULT 'pending' AFTER price";
$sql2 = "ALTER TABLE unit_addons ADD COLUMN admin_note TEXT NULL AFTER status";

$success = [];
$errors = [];

if ($conn->query($sql1) === TRUE) {
    $success[] = "Column status added successfully.";
} else {
    $errors[] = "Error adding status: " . $conn->error;
}

if ($conn->query($sql2) === TRUE) {
    $success[] = "Column admin_note added successfully.";
} else {
    $errors[] = "Error adding admin_note: " . $conn->error;
}

// Ensure existing ones are approved
$conn->query("UPDATE unit_addons SET status = 'approved' WHERE is_active = 1");

echo "Success: " . implode(" | ", $success) . "\n";
echo "Errors: " . implode(" | ", $errors) . "\n";
$conn->close();
?>
