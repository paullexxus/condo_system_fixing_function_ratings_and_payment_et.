<?php
// Test Script


include '../includes/ai_engine.php';

$engine = new AIEngine();
$message = "Hi, what time is check in? Also do you have parking and are dogs allowed?";
$context = [
    'unit_name' => 'Test Unit',
    'check_in_time' => '14:00:00',
    'check_out_time' => '12:00:00',
    'parking_info' => 'Free parking on premises',
    'house_rules' => 'No smoking',
    'address' => '123 Main St, Manila',
    'amenities' => 'Wifi, Pool' // No pets
];

$result = $engine->processMessage($message, $context);

echo "Message: $message\n";
echo "Urgency: " . ($result['is_urgent'] ? 'Yes' : 'No') . "\n";
echo "Suggestions:\n";
print_r($result['suggestions']);

echo "\n\nTesting Urgency:\n";
$message2 = "I am locked out, please help!";
$result2 = $engine->processMessage($message2, $context);
echo "Message: $message2\n";
echo "Urgency: " . ($result2['is_urgent'] ? 'Yes' : 'No') . " - " . $result2['urgent_reason'] . "\n";

?>
