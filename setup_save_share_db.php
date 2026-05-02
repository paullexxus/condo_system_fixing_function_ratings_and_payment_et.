<?php
require_once 'includes/functions.php';
global $conn;

$sql1 = "CREATE TABLE IF NOT EXISTS save_units (
    save_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    unit_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY user_unit (user_id, unit_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (unit_id) REFERENCES units(unit_id) ON DELETE CASCADE
)";

$sql2 = "CREATE TABLE IF NOT EXISTS share_logs (
    share_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    unit_id INT NOT NULL,
    platform VARCHAR(50) DEFAULT 'unknown',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (unit_id) REFERENCES units(unit_id) ON DELETE CASCADE
)";

if ($conn->query($sql1) === TRUE) {
    echo "Table save_units created successfully.<br>";
} else {
    echo "Error creating table save_units: " . $conn->error . "<br>";
}

if ($conn->query($sql2) === TRUE) {
    echo "Table share_logs created successfully.<br>";
} else {
    echo "Error creating table share_logs: " . $conn->error . "<br>";
}
?>
