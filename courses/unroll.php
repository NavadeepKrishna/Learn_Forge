<?php
session_start();
include '../db.php';

// Guard — must be logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php"); exit();
}

// Must come via POST with a valid course_id
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['course_id']) || !is_numeric($_POST['course_id'])) {
    header("Location: list.php"); exit();
}

$uid = (int)$_SESSION['user_id'];
$cid = (int)$_POST['course_id'];

// Delete enrollment
$del = $conn->prepare("DELETE FROM enrollments WHERE user_id = ? AND course_id = ?");
$del->bind_param("ii", $uid, $cid);
$del->execute();

if ($del->affected_rows > 0) {
    // Restore the slot
    $upd = $conn->prepare("UPDATE courses SET slots = slots + 1 WHERE id = ?");
    $upd->bind_param("i", $cid);
    $upd->execute();

    // Remove progress record
    $dp = $conn->prepare("DELETE FROM course_progress WHERE user_id = ? AND course_id = ?");
    $dp->bind_param("ii", $uid, $cid);
    $dp->execute();
}

// Build absolute redirect URL so Apache never gets confused
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'];
$script   = $_SERVER['SCRIPT_NAME'];           // e.g. /skill-academy/courses/unenroll.php
$folder   = dirname($script);                  // e.g. /skill-academy/courses
header("Location: $protocol://$host$folder/list.php?unenrolled=1");
exit();