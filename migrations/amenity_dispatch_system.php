<?php
/**
 * BookIT Amenity Dispatch System Migration (PDO Version for CLI)
 * Handles the creation of the amenity dispatch system tables and schema upgrades.
 */

// Load constants manually if config/db.php fails due to mysqli
require_once __DIR__ . '/../config/constants.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    echo "Starting Amenity Dispatch System migration (via PDO)...\n";

    $pdo->beginTransaction();

    // 1. Upgrade amenities table
    $columns_to_add = [
        ['unit_id', "INT DEFAULT NULL"],
        ['description', "TEXT DEFAULT NULL"],
        ['created_at', "TIMESTAMP DEFAULT CURRENT_TIMESTAMP"]
    ];

    foreach ($columns_to_add as $col) {
        $stmt = $pdo->query("SHOW COLUMNS FROM `amenities` LIKE '{$col[0]}'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("ALTER TABLE `amenities` ADD COLUMN `{$col[0]}` {$col[1]}");
            echo "✔ Added '{$col[0]}' to 'amenities'.\n";
        }
    }

    // 2. Create amenity_requests table
    $sql = "CREATE TABLE IF NOT EXISTS `amenity_requests` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `booking_id` INT NOT NULL,
        `amenity_id` INT NOT NULL,
        `price` DECIMAL(10,2) NOT NULL DEFAULT '0.00',
        `status` ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        `idempotency_key` VARCHAR(100) DEFAULT NULL,
        `decided_by` INT DEFAULT NULL,
        `decided_at` TIMESTAMP NULL DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (`booking_id`),
        INDEX (`status`),
        UNIQUE KEY `idempotency_unique` (`idempotency_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
    
    $pdo->exec($sql);
    echo "✔ Table 'amenity_requests' created/checked.\n";

    // 3. Create idempotency_keys table
    $sql = "CREATE TABLE IF NOT EXISTS `idempotency_keys` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `idempotency_key` VARCHAR(100) NOT NULL UNIQUE,
        `action_type` VARCHAR(50) NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
    $pdo->exec($sql);
    echo "✔ Table 'idempotency_keys' created/checked.\n";

    $pdo->commit();
    echo "🚀 Amenity Dispatch System migration successfully completed!\n";

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
}
