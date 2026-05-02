<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start(); // Start FIRST
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';

// Simulate php://input
file_put_contents('php://memory', json_encode([
    'amenity_name' => 'Test Amenity',
    'branch_id' => 1,
    'hourly_rate' => 10,
    'idempotency_key' => '123'
]));

ob_start();
try {
    include __DIR__ . '/includes/api/amenity/add_amenity.php';
} catch (Throwable $e) {
    echo "Caught exception: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine();
}
$output = ob_get_clean();

echo "OUTPUT WAS:\n";
echo htmlspecialchars($output);
?>
