<?php
// ── Admin Auth Guard — include at top of every admin page ──
if (session_status() === PHP_SESSION_NONE) session_start();

// Check admin session
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php"); exit();
}

// Session hijacking protection — verify IP and User Agent
if (
    $_SESSION['admin_ip'] !== $_SERVER['REMOTE_ADDR'] ||
    $_SESSION['admin_ua'] !== $_SERVER['HTTP_USER_AGENT']
) {
    session_unset(); session_destroy();
    header("Location: login.php?reason=security"); exit();
}

// Session timeout — 30 minutes of inactivity
if (isset($_SESSION['admin_last_active']) && (time() - $_SESSION['admin_last_active']) > 1800) {
    session_unset(); session_destroy();
    header("Location: login.php?reason=timeout"); exit();
}
$_SESSION['admin_last_active'] = time();

// Helper: log admin action
function logAction($conn, $action, $target = '') {
    $admin_id = $_SESSION['admin_id'];
    $stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $admin_id, $action, $target);
    $stmt->execute();
}
?>