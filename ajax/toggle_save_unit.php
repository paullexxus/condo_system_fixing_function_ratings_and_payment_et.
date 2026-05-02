<?php
// Disable HTML error output to prevent breaking JSON response
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');

try {
    require_once '../includes/functions.php';
    require_once '../includes/session.php'; // This automatically blocks guests and returns 401 Unauthorized for AJAX

    // Get JSON payload
    $input = json_decode(file_get_contents('php://input'), true);
    $unit_id = isset($input['unit_id']) ? (int)$input['unit_id'] : 0;
    
    // Safety check for session
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'error' => 'Session expired.']);
        exit;
    }
    $user_id = (int)$_SESSION['user_id'];

if ($unit_id <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid unit ID.']);
        exit;
    }

    // Check if the property is already saved
    $existing = get_single_result("SELECT save_id FROM save_units WHERE user_id = ? AND unit_id = ?", [$user_id, $unit_id]);
    
    $is_saved = false;
    
    if ($existing) {
        // Unsave (Remove toggle)
        execute_query("DELETE FROM save_units WHERE save_id = ?", [$existing['save_id']]);
        $is_saved = false;
    } else {
        // Save (Insert toggle)
        execute_query("INSERT INTO save_units (user_id, unit_id) VALUES (?, ?)", [$user_id, $unit_id]);
        $is_saved = true;
    }
    
    // Get updated heart count
    $count_result = get_single_result("SELECT COUNT(*) as count FROM save_units WHERE unit_id = ?", [$unit_id]);
    $heart_count = $count_result ? (int)$count_result['count'] : 0;
    
    echo json_encode([
        'success' => true,
        'is_saved' => $is_saved,
        'heart_count' => $heart_count
    ]);
} catch (Throwable $e) {
    error_log("toggle_save_unit error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Error: ' . $e->getMessage()]);
}
?>
