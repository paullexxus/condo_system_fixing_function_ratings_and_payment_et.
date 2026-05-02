<?php
include_once __DIR__ . '/config/db.php';
include_once __DIR__ . '/includes/functions.php';

$queries = [
    "ALTER TABLE users ADD COLUMN show_online_status TINYINT(1) DEFAULT 1",
    "ALTER TABLE users ADD COLUMN show_last_seen TINYINT(1) DEFAULT 1",
    "ALTER TABLE users ADD COLUMN read_receipts TINYINT(1) DEFAULT 1"
];

foreach ($queries as $q) {
    try {
        execute_query($q);
        echo "Success: $q\n";
    } catch (Exception $e) {
        echo "Error: $q - " . $e->getMessage() . "\n";
    }
}
echo "Done";
?>
