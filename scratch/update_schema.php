<?php
include '../config/db.php';
$sql = "ALTER TABLE unit_images ADD COLUMN is_primary TINYINT(1) DEFAULT 0 AFTER image_path";
if ($conn->query($sql)) {
    echo "SUCCESS: is_primary column added\n";
} else {
    echo "Error: " . $conn->error . "\n";
}
