<?php
session_start();
include '../db.php';

$base = 'http://' . $_SERVER['HTTP_HOST'] . '/skill-academy';

if (!isset($_SESSION['user_id'])) {
    header("Location: $base/auth/login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['course_id']) || !is_numeric($_POST['course_id'])) {
    header("Location: $base/courses/list.php");
    exit();
}

$uid = (int)$_SESSION['user_id'];
$cid = (int)$_POST['course_id'];

// Already enrolled?
$chk = $conn->prepare("SELECT id FROM enrollments WHERE user_id=? AND course_id=?");
$chk->bind_param("ii", $uid, $cid);
$chk->execute();
if ($chk->get_result()->num_rows > 0) {
    header("Location: $base/courses/course_detail.php?id=$cid");
    exit();
}

// Check slots and paid status
$sc = $conn->prepare("SELECT slots, is_paid FROM courses WHERE id=?");
$sc->bind_param("i", $cid);
$sc->execute();
$cd = $sc->get_result()->fetch_assoc();

if (!$cd || $cd['slots'] <= 0) {
    header("Location: $base/courses/course_detail.php?id=$cid");
    exit();
}

if (!empty($cd['is_paid'])) {
    header("Location: $base/payment/checkout.php?course_id=$cid");
    exit();
}

// Enroll the student
$ins = $conn->prepare("INSERT INTO enrollments (user_id, course_id) VALUES (?, ?)");
$ins->bind_param("ii", $uid, $cid);
$ins->execute();

// Reduce slot count
$upd = $conn->prepare("UPDATE courses SET slots = slots - 1 WHERE id = ?");
$upd->bind_param("i", $cid);
$upd->execute();

header("Location: $base/courses/course_detail.php?id=$cid");
exit();