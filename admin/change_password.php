<?php
session_start();
include 'db.php';
include 'auth_check.php';
include 'layout.php';

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'];
    $new_pw  = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];

    $stmt = $conn->prepare("SELECT password FROM admins WHERE id = ?");
    $stmt->bind_param("i", $_SESSION['admin_id']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!password_verify($current, $row['password'])) {
        $error = "Current password is incorrect.";
    } elseif (strlen($new_pw) < 6) {
        $error = "New password must be at least 6 characters.";
    } elseif ($new_pw !== $confirm) {
        $error = "New passwords do not match.";
    } else {
        $hash = password_hash($new_pw, PASSWORD_BCRYPT, ['cost' => 12]);
        $upd  = $conn->prepare("UPDATE admins SET password = ? WHERE id = ?");
        $upd->bind_param("si", $hash, $_SESSION['admin_id']);
        $upd->execute();
        logAction($conn, "Admin changed password", "admin_id: " . $_SESSION['admin_id']);
        $success = "Password updated successfully!";
    }
}

layout_head('Change Password', 'password');
?>

<div style="max-width:460px;">
  <div class="section-head" style="margin-bottom:22px;">
    <div><h3>🔐 Change Admin Password</h3><p>Update your admin account password securely.</p></div>
  </div>

  <?php if ($success): ?>
  <div class="alert alert-success">✅ <?= htmlspecialchars($success) ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
  <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <div class="form-card">
    <form method="POST" novalidate>
      <div class="field">
        <label>Current Password</label>
        <input type="password" name="current_password" placeholder="Enter current password" required>
      </div>
      <div class="field">
        <label>New Password</label>
        <input type="password" name="new_password" placeholder="Min. 6 characters" required>
      </div>
      <div class="field">
        <label>Confirm New Password</label>
        <input type="password" name="confirm_password" placeholder="Repeat new password" required>
      </div>
      <button type="submit" class="btn btn-solid-red" style="width:100%;padding:13px;justify-content:center;font-size:0.95rem;">
        💾 Update Password
      </button>
    </form>
  </div>

  <div style="background:rgba(243,156,18,0.06);border:1px solid rgba(243,156,18,0.2);border-radius:9px;padding:12px 16px;margin-top:16px;font-size:0.82rem;color:#b99014;">
    🔒 Use a strong password with uppercase, lowercase, numbers and symbols.
  </div>
</div>

<?php layout_foot(); ?>