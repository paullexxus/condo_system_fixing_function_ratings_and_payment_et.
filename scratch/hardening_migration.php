<?php
include_once __DIR__ . '/../config/db.php';

echo "Starting Database Hardening Migration...\n";

$queries = [
    // 1. Add Unique Constraint on branches.branch_name
    "ALTER TABLE branches ADD UNIQUE (branch_name)",
    
    // 2. Add Performance Indexes
    "CREATE INDEX idx_branch_name ON branches(branch_name)",
    "CREATE INDEX idx_users_branch_id ON users(branch_id)",
    "CREATE INDEX idx_units_approval_status ON units(approval_status)"
];

foreach ($queries as $sql) {
    echo "Executing: $sql ... ";
    try {
        if ($conn->query($sql)) {
            echo "SUCCESS\n";
        } else {
            echo "FAILED: " . $conn->error . "\n";
        }
    } catch (Exception $e) {
        echo "SKIPPED/ERROR: " . $e->getMessage() . "\n";
    }
}

echo "Migration Complete.\n";
