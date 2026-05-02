<?php
header('Content-Type: application/json');

// Define that this is an API request
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Check if user is authenticated
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

// Get JSON data
$input = json_decode(file_get_contents('php://input'), true);

$amenity_id = isset($input['amenity_id']) ? intval($input['amenity_id']) : 0;
$amenity_name = isset($input['amenity_name']) ? trim($input['amenity_name']) : '';
$description = isset($input['description']) ? trim($input['description']) : '';
$hourly_rate = isset($input['hourly_rate']) ? floatval($input['hourly_rate']) : 0;

if ($amenity_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid amenity ID']);
    exit;
}

if (empty($amenity_name) || strlen($amenity_name) < 3) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Amenity name must be at least 3 characters']);
    exit;
}

if ($hourly_rate < 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Hourly rate cannot be negative']);
    exit;
}

$is_paid = ($hourly_rate > 0) ? 1 : 0;
$unit_id = null; // Same logic as add_amenity.php since the DB doesn't have branch_id

$fee_type = isset($input['fee_type']) ? trim($input['fee_type']) : 'hourly';
if (!in_array($fee_type, ['hourly', 'daily'])) $fee_type = 'hourly';

$update_query = "UPDATE amenities SET name = ?, description = ?, is_paid = ?, price = ?, fee_type = ?, unit_id = ? WHERE id = ?";
$update_stmt = $conn->prepare($update_query);

if (!$update_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}

$update_stmt->bind_param('ssidsii', $amenity_name, $description, $is_paid, $hourly_rate, $fee_type, $unit_id, $amenity_id);

if ($update_stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Amenity updated successfully']);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update amenity']);
}
?>
