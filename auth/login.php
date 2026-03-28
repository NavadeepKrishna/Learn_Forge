<?php
session_start();
include '../db.php';

if (isset($_SESSION['user_id']))  { header("Location: ../dashboard/dashboard.php"); exit(); }
if (isset($_SESSION['admin_id'])) { header("Location: ../admin/dashboard.php"); exit(); }

$error = '';

if (isset($_POST['login'])) {
    $email = trim($_POST['email']);
    $pass  = $_POST['password'];

    if (empty($email) || empty($pass)) {
        $error = "Email and password are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        // Check admin first
        $stmt = $conn->prepare("SELECT * FROM admins WHERE email = ?");
        $stmt->bind_param("s", $email); $stmt->execute();
        $admin = $stmt->get_result()->fetch_assoc();

        if ($admin && password_verify($pass, $admin['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id']          = $admin['id'];
            $_SESSION['admin_username']    = $admin['username'];
            $_SESSION['admin_email']       = $admin['email'];
            $_SESSION['admin_ip']          = $_SERVER['REMOTE_ADDR'];
            $_SESSION['admin_ua']          = $_SERVER['HTTP_USER_AGENT'];
            $_SESSION['admin_login_at']    = time();
            $_SESSION['admin_last_active'] = time();
            $log = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, 'Admin login via LearnForge', ?)");
            $ip  = $_SERVER['REMOTE_ADDR'];
            $log->bind_param("is", $admin['id'], $ip); $log->execute();
            header("Location: ../admin/dashboard.php"); exit();
        }

        // Check regular users
        $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->bind_param("s", $email); $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($pass, $user['password'])) {
            if (($user['status'] ?? 'active') === 'suspended') {
                $error = "Your account has been suspended. Contact admin.";
            } else {
                session_regenerate_id(true);
                $_SESSION['user']    = $user;
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = $user['role'];
                // Update last_seen
                $upd = $conn->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?");
                $upd->bind_param("i", $user['id']); $upd->execute();
                header("Location: ../dashboard/dashboard.php"); exit();
            }
        } else {
            $error = "Invalid email or password. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign In — LearnForge | Access Your Learning Dashboard</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand">
    <div class="nav-icon">🔥</div><span>LearnForge</span>
  </a>
  <div class="nav-right">
    <a href="../courses/list.php" class="nav-link">Explore</a>
    <a href="register.php" class="nav-cta">Register →</a>
  </div>
</nav>

<div class="auth-layout">
  <div class="auth-box">
    <div class="auth-logo-row">
      <div class="nav-icon">🔥</div><span>LearnForge</span>
    </div>
    <h2>Welcome Back 👋</h2>
    <p class="auth-sub">Sign in to continue forging your skills.</p>

    <?php if ($error): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if(isset($_GET['registered'])): ?>
    <div class="alert alert-success">✅ Account created! Please sign in.</div>
    <?php endif; ?>

    <form method="POST">
      <div class="field">
        <label>Email Address</label>
        <input type="email" name="email" placeholder="you@example.com" required
               value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>">
      </div>
      <div class="field">
        <label>Password</label>
        <div class="pw-wrap">
          <input type="password" id="pass" name="password" placeholder="Enter your password" required>
          <button type="button" class="pw-toggle" onclick="togglePw('pass',this)">👁</button>
        </div>
      </div>
      <button type="submit" name="login" class="btn-submit">Sign In →</button>
    </form>

    <p class="auth-divider">Don't have an account? <a href="register.php">Register free</a></p>
    <a href="../index.php" class="back-link" style="display:block;text-align:center;margin-top:14px;">← Back to LearnForge</a>
  </div>
</div>
<script src="../assets/app.js"></script>
</body>
</html>