<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/functions.php';
// bypass session.php to avoid redirect

$user_id = 1; // test user
$unit_id = 1; // test unit

try {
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
    
    echo "SUCCESS: is_saved=$is_saved, heart_count=$heart_count";
} catch (Exception $e) {
    echo "EXCEPTION: " . $e->getMessage();
}
?>
