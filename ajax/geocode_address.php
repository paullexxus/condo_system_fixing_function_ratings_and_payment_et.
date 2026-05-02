<?php
header('Content-Type: application/json');

include '../includes/session.php';
include '../includes/functions.php';
include_once '../config/db.php';

// Allow hosts and managers to geocode their addresses
checkRole(['host', 'manager']);

$address = sanitize_input($_POST['address'] ?? '');
if (empty($address)) {
    echo json_encode(['success' => false, 'message' => 'Address missing']);
    exit;
}

try {
    $res = geocodeAddress($address);
    if ($res && isset($res['lat']) && isset($res['lng'])) {
        echo json_encode(['success' => true, 'lat' => $res['lat'], 'lng' => $res['lng']]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Geocoding failed']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

?>
