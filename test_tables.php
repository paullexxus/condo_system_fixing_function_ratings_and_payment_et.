<?php
require 'config/db.php';
$res = $conn->query("SHOW TABLES LIKE '%amenit%'");
while($r = $res->fetch_array()) echo $r[0] . "\n";
?>
