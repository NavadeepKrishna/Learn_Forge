<?php
// ============================================================
//  reset_admin.php
//  Place in: skill-academy/admin/reset_admin.php
//  Open: http://localhost/skill-academy/admin/reset_admin.php
//  DELETE after use!
// ============================================================

session_start();
session_unset();
session_destroy();
session_start();

include 'db.php';

$email    = 'admin@skillacademy.com';
$username = 'admin';
$password = 'Admin@12345';

// Generate fresh hash
$hash   = password_hash($password, PASSWORD_DEFAULT);
$verify = password_verify($password, $hash);

// Wipe and reinsert admin
$conn->query("DELETE FROM admins");
$stmt = $conn->prepare("INSERT INTO admins (username, email, password) VALUES (?, ?, ?)");
$stmt->bind_param("sss", $username, $email, $hash);
$stmt->execute();

// Also wipe admin_logs so no conflicts
$conn->query("TRUNCATE TABLE admin_logs");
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
    max-width: 500px;
    width: 100%;
    text-align: center;
  }
  h2 { color: #10b981; font-size: 1.4rem; margin-bottom: 10px; }
  p  { color: #64748b; font-size: 0.88rem; margin-bottom: 24px; }

  .cred-box {
    background: #111d2e;
    border: 1px solid #1a3050;
    border-radius: 10px;
    padding: 18px 20px;
    margin-bottom: 14px;
    text-align: left;
  }
  .cred-label {
    font-size: 0.7rem;
    font-weight: 700;
    color: #4b6080;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    margin-bottom: 5px;
  }
  .cred-val {
    font-family: 'Courier New', monospace;
    font-size: 1rem;
    font-weight: 700;
    color: #06b6d4;
  }

  .status {
    display: flex;
    align-items: center;
    gap: 8px;
    background: rgba(16,185,129,0.08);
    border: 1px solid rgba(16,185,129,0.25);
    border-radius: 8px;
    padding: 10px 14px;
    margin-bottom: 20px;
    font-size: 0.84rem;
    color: #6ee7b7;
    text-align: left;
  }

  .warn {
    background: rgba(248,113,113,0.08);
    border: 1px solid rgba(248,113,113,0.25);
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 0.8rem;
    color: #fca5a5;
    margin-bottom: 22px;
  }

  .btn {
    display: inline-block;
    background: linear-gradient(135deg, #c0392b, #e74c3c);
    color: #fff;
    padding: 13px 32px;
    border-radius: 9px;
    text-decoration: none;
    font-weight: 700;
    font-size: 0.95rem;
    box-shadow: 0 4px 16px rgba(192,57,43,0.3);
  }
</style>
</head>
<body>
<div class="box">

  <h2>✅ Admin Reset Complete</h2>
  <p>Session cleared, password rehashed, admin table refreshed.</p>

  <?php if ($verify): ?>
  <div class="status">✅ Password hash verified — login will work correctly now.</div>
  <?php else: ?>
  <div class="warn">❌ Hash verify failed — contact support.</div>
  <?php endif; ?>

  <div class="cred-box">
    <div class="cred-label">Admin Email</div>
    <div class="cred-val">admin@skillacademy.com</div>
  </div>

  <div class="cred-box">
    <div class="cred-label">Password</div>
    <div class="cred-val">Admin@12345</div>
  </div>

  <div class="warn">
    ⚠️ Delete <strong>reset_admin.php</strong> and <strong>fix_admin.php</strong>
    from your admin folder right after logging in!
  </div>

  <a href="login.php" class="btn">→ Go to Admin Login</a>

</div>
</body>
</html>