<?php
// ============================================================
//  fix_admin.php
//  Place this file in: skill-academy/admin/fix_admin.php
//  Open in browser: http://localhost/skill-academy/admin/fix_admin.php
//  DELETE THIS FILE after running it!
// ============================================================

include 'db.php';

$email    = 'admin@skillacademy.com';
$username = 'admin';
$password = 'Admin@12345';

// Generate a fresh correct hash
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

// Verify the hash works before saving
$verify = password_verify($password, $hash);

if (!$verify) {
    die('<h2 style="color:red;">❌ Hash verification failed. Something is wrong.</h2>');
}

// Delete old admin record and insert fresh one
$conn->query("DELETE FROM admins WHERE email = '$email'");

$stmt = $conn->prepare("INSERT INTO admins (username, email, password) VALUES (?, ?, ?)");
$stmt->bind_param("sss", $username, $email, $hash);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    echo '<!DOCTYPE html>
<html>
<head>
<style>
  body { font-family: Arial, sans-serif; background: #0b0f1a; color: #e2e8f0; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
  .box { background: #111827; border: 1px solid #1f2d45; border-radius: 12px; padding: 40px; max-width: 480px; text-align: center; }
  h2 { color: #10b981; margin-bottom: 16px; }
  .cred { background: #1a2235; border-radius: 8px; padding: 16px; margin: 16px 0; text-align: left; font-family: monospace; font-size: 0.95rem; }
  .label { color: #64748b; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 4px; }
  .val { color: #06b6d4; font-weight: bold; font-size: 1rem; }
  .warn { color: #f87171; font-size: 0.82rem; margin-top: 16px; background: rgba(248,113,113,0.1); border: 1px solid rgba(248,113,113,0.3); border-radius: 8px; padding: 10px; }
  a { display: inline-block; margin-top: 20px; background: linear-gradient(135deg,#10b981,#06b6d4); color: #fff; padding: 12px 28px; border-radius: 8px; text-decoration: none; font-weight: bold; }
  .hash { word-break: break-all; font-size: 0.72rem; color: #4b6080; margin-top: 8px; }
</style>
</head>
<body>
<div class="box">
  <h2>✅ Admin Password Fixed Successfully!</h2>
  <p style="color:#94a3b8;margin-bottom:20px;">Your admin account has been reset with a fresh correct password hash.</p>

  <div class="cred">
    <div class="label">Email</div>
    <div class="val">admin@skillacademy.com</div>
  </div>

  <div class="cred">
    <div class="label">Password</div>
    <div class="val">Admin@12345</div>
  </div>

  <div class="cred">
    <div class="label">Generated Hash (stored in DB)</div>
    <div class="hash">' . htmlspecialchars($hash) . '</div>
  </div>

  <div class="warn">⚠️ IMPORTANT: Delete this file immediately after use!<br>
  Path: skill-academy/admin/fix_admin.php</div>

  <a href="login.php">→ Go to Admin Login</a>
</div>
</body>
</html>';
} else {
    echo '<h2 style="color:red;font-family:Arial;padding:40px;">❌ Failed to update. Check your DB connection in db.php</h2>';
}
?>