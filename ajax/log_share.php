<?php
// Disable HTML error output to prevent breaking JSON response
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once '../includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Get JSON payload
$input = json_decode(file_get_contents('php://input'), true);
$unit_id = isset($input['unit_id']) ? (int)$input['unit_id'] : 0;
$platform = isset($input['platform']) ? sanitize_input($input['platform']) : 'unknown';
$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

if ($unit_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid unit ID.']);
    exit;
}

try {
    // Save share log
    execute_query("INSERT INTO share_logs (user_id, unit_id, platform) VALUES (?, ?, ?)", [$user_id, $unit_id, $platform]);
    
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log("log_share error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Error: ' . $e->getMessage()]);
}
?>
