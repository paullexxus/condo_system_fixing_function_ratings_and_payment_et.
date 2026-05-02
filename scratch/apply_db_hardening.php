<?php
/**
 * BookIT Database Hardening Script
 * RUN THIS VIA BROWSER: http://localhost/BookIT/scratch/apply_db_hardening.php
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

checkRole(['admin']);

echo "<h2>BookIT Database Hardening Migration</h2>";

$queries = [
    // 1. Add Unique Constraint on branches.branch_name
    "ALTER TABLE branches ADD UNIQUE (branch_name)",
    
    // 2. Add Performance Indexes
    "CREATE INDEX idx_branch_name ON branches(branch_name)",
    "CREATE INDEX idx_users_branch_id ON users(branch_id)",
    "CREATE INDEX idx_units_approval_status ON units(approval_status)",
    
    // 3. Audit Log Standardization
    "ALTER TABLE audit_logs ADD COLUMN metadata JSON NULL AFTER details",
    
    // 4. Performance Caching
    "CREATE TABLE IF NOT EXISTS system_cache (
        cache_key VARCHAR(100) PRIMARY KEY,
        cache_value TEXT,
        expires_at DATETIME
    )"
];

foreach ($queries as $sql) {
    echo "Executing: <code>$sql</code> ... ";
    try {
        if ($conn->query($sql)) {
            echo "<span style='color:green'>SUCCESS</span><br>";
        } else {
            echo "<span style='color:red'>FAILED: " . $conn->error . "</span><br>";
        }
    } catch (Exception $e) {
        echo "<span style='color:orange'>SKIPPED/ERROR: " . $e->getMessage() . "</span><br>";
    }
}

echo "<h3>Migration Complete.</h3>";
echo "<p><a href='../admin/admin_dashboard.php'>Return to Dashboard</a></p>";
