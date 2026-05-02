<?php
// Test script to see what toggle_save_unit.php is outputting
$ch = curl_init('http://localhost/BookIT/ajax/toggle_save_unit.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
// send a dummy JSON payload
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['unit_id' => 1]));
curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest'));
$response = curl_exec($ch);
curl_close($ch);
echo "RESPONSE:\n" . $response;
?>
