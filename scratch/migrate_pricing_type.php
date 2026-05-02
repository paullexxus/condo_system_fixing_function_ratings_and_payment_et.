<?php
include '../config/db.php';

$sql = "ALTER TABLE unit_pricing_rules MODIFY COLUMN adjustment_type ENUM('fixed', 'percentage', 'override') NOT NULL";

if ($conn->query($sql)) {
    echo "Migration successful: 'override' added to unit_pricing_rules.adjustment_type.\n";
} else {
    echo "Migration failed: " . $conn->error . "\n";
}
?>
