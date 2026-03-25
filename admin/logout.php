<?php
session_start();
include 'db.php';
include 'auth_check.php';

logAction($conn, "Admin logout", "Session ended");

session_unset();
session_destroy();
header("Location: login.php");
exit();
?>