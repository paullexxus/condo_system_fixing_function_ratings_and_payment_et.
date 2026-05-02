<?php
header('Content-Type: application/json');
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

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

$amenity_id = isset($_POST['amenity_id']) ? intval($_POST['amenity_id']) : 0;

if ($amenity_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid amenity ID']);
    exit;
}

$query = "DELETE FROM amenities WHERE id = ?";
$stmt = $conn->prepare($query);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}

$stmt->bind_param('i', $amenity_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Amenity deleted successfully.']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to delete amenity.']);
}
?>
