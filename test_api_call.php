<?php
// Test calling the API endpoint directly via PHP cURL
$ch = curl_init('http://localhost/BookIT/api/admin/send_bulk_notification.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'target' => 'all',
    'subject' => 'Test API',
    'message' => 'Hello API'
]));

// We must bypass authentication for this test, or we will get 401 Unauthorized.
// Wait, the API has:
// if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') { http_response_code(401); ... }
// I can't test it via cURL without a valid session cookie.

// Instead, let's just include the file and mock the session.
session_start();
$_SESSION['user_id'] = 1; // Assuming admin
$_SESSION['role'] = 'admin';

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['target'] = 'all';
$_POST['subject'] = 'Test API Subject';
$_POST['message'] = 'Test API Message';

ob_start();
require 'api/admin/send_bulk_notification.php';
$output = ob_get_clean();

echo "API Output: " . $output;
?>
