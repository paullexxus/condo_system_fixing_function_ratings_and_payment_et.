<?php
require 'config/db.php';
$user = get_single_result('SELECT user_id, full_name, profile_picture FROM users WHERE user_id = 10');
print_r($user);
?>
