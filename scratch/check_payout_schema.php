<?php
require_once '../config/db.php';
require_once '../includes/functions.php';

try {
    $result = $conn->query("DESCRIBE payout_accounts");
    if ($result) {
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        echo json_encode($rows);
    } else {
        echo "Table does not exist or query failed: " . $conn->error;
    }
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage();
}
