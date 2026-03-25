<?php
session_start();
include 'db.php';

// Must be logged in as admin
if (!isset($_SESSION['admin_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');
$action = $_GET['action'] ?? '';

switch ($action) {

    case 'online_count':
        // Users active in last 5 minutes
        $r = $conn->query("SELECT COUNT(*) AS c FROM users WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
        $c = $r ? $r->fetch_assoc()['c'] : 0;
        echo json_encode(['count' => (int)$c]);
        break;

    case 'online_users':
        $r = $conn->query("SELECT id, name, email, role, last_seen FROM users WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) ORDER BY last_seen DESC");
        $users = [];
        while ($row = $r->fetch_assoc()) $users[] = $row;
        echo json_encode(['users' => $users]);
        break;

    case 'stats':
        $total_users    = $conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
        $total_students = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='student'")->fetch_assoc()['c'];
        $total_instruct = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='instructor'")->fetch_assoc()['c'];
        $total_courses  = $conn->query("SELECT COUNT(*) AS c FROM courses")->fetch_assoc()['c'];
        $total_enroll   = $conn->query("SELECT COUNT(*) AS c FROM enrollments")->fetch_assoc()['c'];
        $online_now     = $conn->query("SELECT COUNT(*) AS c FROM users WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)")->fetch_assoc()['c'];
        echo json_encode(compact('total_users','total_students','total_instruct','total_courses','total_enroll','online_now'));
        break;

    default:
        echo json_encode(['error' => 'Unknown action']);
}
?>