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

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid amenity ID']);
    exit;
}

// Map the DB schema to what the frontend expects
$query = "SELECT id as amenity_id, 
                 name as amenity_name, 
                 description, 
                 price as hourly_rate, 
                 fee_type,
                 unit_id as branch_id,
                 is_paid as is_available 
          FROM amenities WHERE id = ?";
$stmt = $conn->prepare($query);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}

$stmt->bind_param('i', $id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    echo json_encode(['success' => true, 'amenity' => $row]);
} else {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Amenity not found']);
}
?>
