<?php
session_start();
include '../db.php';

// Helper: absolute redirect within same folder
function goTo($conn, $path) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'];
    $folder   = dirname($_SERVER['SCRIPT_NAME']);
    header("Location: $protocol://$host$folder/$path");
    exit();
}

if (!isset($_SESSION['user_id'])) {
    $p = (!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
    $h = $_SERVER['HTTP_HOST'];
    $d = dirname(dirname($_SERVER['SCRIPT_NAME'])); // go up to app root
    header("Location: $p://$h$d/auth/login.php"); exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['course_id']) || !is_numeric($_POST['course_id'])) {
    goTo($conn, 'list.php');
}

$uid = (int)$_SESSION['user_id'];
$cid = (int)$_POST['course_id'];

// Already enrolled?
$chk = $conn->prepare("SELECT id FROM enrollments WHERE user_id=? AND course_id=?");
$chk->bind_param("ii", $uid, $cid); $chk->execute();
if ($chk->get_result()->num_rows > 0) { goTo($conn, "course_detail.php?id=$cid"); }

// Check slots & paid status
$sc = $conn->prepare("SELECT slots, is_paid FROM courses WHERE id=?");
$sc->bind_param("i", $cid); $sc->execute();
$cd = $sc->get_result()->fetch_assoc();
if (!$cd || $cd['slots'] <= 0) { goTo($conn, "course_detail.php?id=$cid"); }
if ($cd['is_paid']) {
    $p = (!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
    $h = $_SERVER['HTTP_HOST'];
    $root = dirname(dirname($_SERVER['SCRIPT_NAME']));
    header("Location: $p://$h$root/payment/checkout.php?course_id=$cid"); exit();
}

// Enroll
$ins = $conn->prepare("INSERT INTO enrollments (user_id, course_id) VALUES (?, ?)");
$ins->bind_param("ii", $uid, $cid); $ins->execute();

$upd = $conn->prepare("UPDATE courses SET slots = slots - 1 WHERE id = ?");
$upd->bind_param("i", $cid); $upd->execute();

goTo($conn, "course_detail.php?id=$cid");