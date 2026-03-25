<?php
// ============================================================
//  fix_columns.php
//  Place in: skill-academy/admin/fix_columns.php
//  Open:     http://localhost/skill-academy/admin/fix_columns.php
//  DELETE this file after running!
// ============================================================

include 'db.php';

$results = [];

// Add missing columns to users table
$queries = [
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS last_seen  TIMESTAMP NULL DEFAULT NULL"    => "last_seen column",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS is_online  TINYINT(1) DEFAULT 0"           => "is_online column",
    "ALTER TABLE users ADD COLUMN IF NOT EXISTS status     VARCHAR(20) DEFAULT 'active'"   => "status column",
];

foreach ($queries as $sql => $label) {
    if ($conn->query($sql)) {
        $results[] = ['ok' => true,  'label' => $label];
    } else {
        $results[] = ['ok' => false, 'label' => $label, 'err' => $conn->error];
    }
}

// Set all existing users to active if status is null
$conn->query("UPDATE users SET status = 'active' WHERE status IS NULL OR status = ''");
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: Arial, sans-serif;
    background: #060a14;
    color: #e2e8f0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
  }
  .box {
    background: #0d1421;
    border: 1px solid #1a3050;
    border-radius: 14px;
    padding: 40px 36px;
    max-width: 480px;
    width: 100%;
  }
  h2 { color: #10b981; font-size: 1.3rem; margin-bottom: 6px; }
  p  { color: #64748b; font-size: 0.85rem; margin-bottom: 24px; }
  .row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    border-radius: 8px;
    margin-bottom: 8px;
    font-size: 0.88rem;
  }
  .ok  { background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); color: #6ee7b7; }
  .err { background: rgba(248,113,113,0.08); border: 1px solid rgba(248,113,113,0.25); color: #fca5a5; }
  .warn {
    background: rgba(248,113,113,0.08);
    border: 1px solid rgba(248,113,113,0.25);
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 0.8rem;
    color: #fca5a5;
    margin: 20px 0;
  }
  .btn {
    display: block;
    text-align: center;
    background: linear-gradient(135deg, #c0392b, #e74c3c);
    color: #fff;
    padding: 13px;
    border-radius: 9px;
    text-decoration: none;
    font-weight: 700;
    font-size: 0.95rem;
    margin-top: 20px;
  }
</style>
</head>
<body>
<div class="box">
  <h2>🔧 Database Column Fix</h2>
  <p>Adding missing columns to the users table...</p>

  <?php foreach ($results as $r): ?>
  <div class="row <?= $r['ok'] ? 'ok' : 'err' ?>">
    <?= $r['ok'] ? '✅' : '❌' ?>
    <?= htmlspecialchars($r['label']) ?>
    <?= !$r['ok'] ? ' — ' . htmlspecialchars($r['err'] ?? '') : '' ?>
  </div>
  <?php endforeach; ?>

  <div class="warn">
    ⚠️ Delete <strong>fix_columns.php</strong> from your admin folder after this!
  </div>

  <a href="dashboard.php" class="btn">→ Go to Admin Dashboard</a>
</div>
</body>
</html>