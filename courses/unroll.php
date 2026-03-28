<?php
session_start();
include '../db.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../auth/login.php"); exit(); }
if (!isset($_POST['course_id']) || !is_numeric($_POST['course_id'])) { header("Location: list.php"); exit(); }

$uid = (int)$_SESSION['user_id'];
$cid = (int)$_POST['course_id'];

// Delete enrollment
$del = $conn->prepare("DELETE FROM enrollments WHERE user_id = ? AND course_id = ?");
$del->bind_param("ii", $uid, $cid);
$del->execute();

if ($del->affected_rows > 0) {
    // Restore slot
    $upd = $conn->prepare("UPDATE courses SET slots = slots + 1 WHERE id = ?");
    $upd->bind_param("i", $cid);
    $upd->execute();

    // Remove progress
    $dp = $conn->prepare("DELETE FROM course_progress WHERE user_id = ? AND course_id = ?");
    $dp->bind_param("ii", $uid, $cid);
    $dp->execute();
}

header("Location: list.php?unenrolled=1");
exit();