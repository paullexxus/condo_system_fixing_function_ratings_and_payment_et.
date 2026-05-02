<?php
include_once __DIR__ . '/config/db.php';
include_once __DIR__ . '/includes/functions.php';

$res = get_multiple_results("DESCRIBE users");
file_put_contents('test_schema.txt', "USERS:\n" . print_r($res, true) . "\n");

echo "Done";
?>
