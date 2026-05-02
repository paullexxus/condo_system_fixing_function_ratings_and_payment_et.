<?php
include 'c:/wamp64/www/BookIT/includes/functions.php';

$res = execute_query("UPDATE units SET price_per_night = ? WHERE unit_id = ?", [2000.50, 48]);
var_dump($res);

$get = get_single_result("SELECT unit_id, price_per_night FROM units WHERE unit_id = 48");
print_r($get);
