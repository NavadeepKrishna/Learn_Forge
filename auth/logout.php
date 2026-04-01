<?php
session_start();
session_unset();
session_destroy();

// Works from any folder depth - always goes to root index.php
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'];
$script   = $_SERVER['SCRIPT_NAME'];

// Find the app root (folder containing auth/)
$parts    = explode('/', trim($script, '/'));
$app_root = '';
if (count($parts) >= 2) {
    // e.g. /skill-academy/auth/logout.php → root is /skill-academy/
    array_pop($parts); // remove logout.php
    array_pop($parts); // remove auth/
    $app_root = '/' . implode('/', $parts);
    if ($app_root === '/') $app_root = '';
}

header("Location: $protocol://$host$app_root/index.php");
exit();