<?php
include_once '../includes/pricing_engine.php';

// Setup Test Data
$unit_id = 29; // From screenshot
$check_in = '2026-05-01';
$check_out = '2026-05-03';

echo "--- BEFORE RULE ---\n";
$res = BookIT_PricingEngine::calculatePrice($unit_id, $check_in, $check_out);
print_r($res);

// Add Pending Rule
echo "\n--- ADDING PENDING RULE (₱999) ---\n";
execute_query("INSERT INTO unit_pricing_rules (unit_id, rule_type, adjustment_type, adjustment_value, start_date, end_date, status) VALUES (?, 'date_range', 'override', 999, ?, ?, 'pending')", [$unit_id, $check_in, $check_out]);

$res = BookIT_PricingEngine::calculatePrice($unit_id, $check_in, $check_out);
echo "New Rate (Should still be base rate because pending): " . $res['nightly_breakdown'][0]['rate'] . "\n";

// Approve Rule
echo "\n--- APPROVING RULE ---\n";
execute_query("UPDATE unit_pricing_rules SET status = 'approved' WHERE unit_id = ? AND status = 'pending'", [$unit_id]);

$res = BookIT_PricingEngine::calculatePrice($unit_id, $check_in, $check_out);
echo "New Rate (Should be ₱999 because approved): " . $res['nightly_breakdown'][0]['rate'] . "\n";

// Cleanup
execute_query("DELETE FROM unit_pricing_rules WHERE unit_id = ? AND adjustment_value = 999", [$unit_id]);
?>
