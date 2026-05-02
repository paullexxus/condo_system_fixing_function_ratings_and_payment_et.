<?php
header('Content-Type: application/json');

include_once '../includes/session.php';
include_once '../config/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['valid' => false, 'message' => 'Please log in to use promo codes.']);
    exit;
}

$code = strtoupper(trim($_POST['promo_code'] ?? ''));
$subtotal = isset($_POST['subtotal']) ? (float) $_POST['subtotal'] : 0.0;

if ($code === '') {
    echo json_encode(['valid' => false, 'message' => 'Please enter a promo code.']);
    exit;
}

if (!function_exists('get_single_result')) {
    echo json_encode(['valid' => false, 'message' => 'Database error.']);
    exit;
}

$unit_id = isset($_POST['unit_id']) ? (int) $_POST['unit_id'] : 0;
$host_id = 0;
if ($unit_id > 0) {
    if (function_exists('get_single_result')) {
        $unit = get_single_result("SELECT host_id FROM units WHERE unit_id = ?", [$unit_id]);
        if ($unit && isset($unit['host_id'])) {
            $host_id = (int) $unit['host_id'];
        }
    }
}

$promo = get_single_result("SELECT * FROM promos WHERE code = ? AND is_active = 1 LIMIT 1", [$code]);

if (!$promo) {
    echo json_encode(['valid' => false, 'message' => 'Invalid promo code.']);
    exit;
}

$valid = true;
if ($promo['scope'] === 'host' && (int)$promo['host_id'] !== $host_id) $valid = false;
if ($promo['scope'] === 'branch' && isset($unit['branch_id']) && (int)$promo['branch_id'] !== (int)$unit['branch_id']) $valid = false;

if (!$valid) {
    echo json_encode(['valid' => false, 'message' => 'This promo code is not valid for this unit.']);
    exit;
}

// Check minimum booking amount
if ($subtotal < (float)$promo['min_booking_amount']) {
    echo json_encode(['valid' => false, 'message' => 'Minimum booking amount not met.']);
    exit;
}

// Check expiration date
if (!empty($promo['valid_until']) && strtotime($promo['valid_until']) < time()) {
    echo json_encode(['valid' => false, 'message' => 'Promo expired.']);
    exit;
}

// Check usage limit
if (!empty($promo['usage_limit']) && (int) $promo['used_count'] >= (int) $promo['usage_limit']) {
    echo json_encode(['valid' => false, 'message' => 'Promo fully used.']);
    exit;
}

// Calculate discount
$discount = 0.0;
$type = $promo['type'];
$value = (float) $promo['value'];

if ($type === 'percentage') {
    $discount = $subtotal * ($value / 100.0);
} else {
    // Fixed discount
    $discount = $value;
}

if (!empty($promo['max_discount'])) {
    $discount = min($discount, (float)$promo['max_discount']);
}

// Cap the discount at the subtotal amount
$discount = min(max(0.0, $discount), $subtotal);

echo json_encode([
    'valid' => true,
    'discount' => $discount,
    'message' => 'Promo code applied!',
    'type' => $type,
    'value' => $value
]);
?>