<?php
require 'config/db.php';
$conn->query("DELETE FROM notifications WHERE title LIKE 'Test API%' OR title LIKE 'Test Update%'");
echo "Deleted test notifications.";
?>
