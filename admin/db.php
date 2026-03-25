<?php
// ── Skill Academy Admin — DB Connection ──
$conn = new mysqli("localhost", "root", "", "skill_academy", 3307);
if ($conn->connect_error) {
    die(json_encode(['error' => 'DB connection failed']));
}
$conn->set_charset("utf8mb4");
?>