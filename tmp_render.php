<?php
session_start();
$_SESSION['user_id'] = 10;
$_SESSION['role'] = 'host';
$_GET['renter_id'] = 9;
include 'c:/wamp64/www/BookIT/host/messages.php';
?>
