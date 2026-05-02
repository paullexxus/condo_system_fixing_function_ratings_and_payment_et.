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
$action = isset($_POST['action']) ? $_POST['action'] : '';

if ($amenity_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid amenity ID']);
    exit;
}

// Since there's no `is_available` column in the DB, we toggle `is_paid` as a placeholder 
// for the availability toggle, or you could add an `is_available` column to the DB later.
$new_status = ($action === 'enable') ? 1 : 0;
$query = "UPDATE amenities SET is_paid = ? WHERE id = ?";
$stmt = $conn->prepare($query);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}

$stmt->bind_param('ii', $new_status, $amenity_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Amenity status updated successfully.']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update amenity status.']);
}
?>
