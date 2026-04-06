<?php
session_start();
include '../db.php';

$base = 'http://' . $_SERVER['HTTP_HOST'] . '/skill-academy';
if (isset($_SESSION['user_id'])) { header("Location: $base/dashboard/dashboard.php"); exit(); }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name']    ?? '');
    $email   = trim($_POST['email']   ?? '');
    $pass    = $_POST['password']     ?? '';
    $confirm = $_POST['confirm']      ?? '';
    $role    = in_array($_POST['role'] ?? '', ['student','instructor']) ? $_POST['role'] : 'student';

    if (strlen($name) < 2)
        $error = "Name must be at least 2 characters.";
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
        $error = "Please enter a valid email address.";
    elseif (strlen($pass) < 6)
        $error = "Password must be at least 6 characters.";
    elseif ($pass !== $confirm)
        $error = "Passwords do not match.";
    else {
        $chk = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $chk->bind_param("s", $email); $chk->execute(); $chk->store_result();
        if ($chk->num_rows > 0) {
            $error = "This email is already registered.";
        } else {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $ins  = $conn->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?,?,?,?,'active')");
            $ins->bind_param("ssss", $name, $email, $hash, $role);
            $ins->execute();
            header("Location: $base/auth/login.php?registered=1"); exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Account — LearnForge | Start Learning for Free</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;600&display=swap" rel="stylesheet">
</head>
<body>
<div class="bg-dots"></div>
<nav>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <div class="nav-right">
    <a href="../courses/list.php" class="nav-link">Explore</a>
    <a href="login.php" class="nav-cta">Sign In →</a>
  </div>
</nav>

<div class="auth-layout">
  <div class="auth-box" style="max-width:440px;">
    <div class="auth-logo-row"><div class="nav-icon">🔥</div><span>LearnForge</span></div>
    <h2>Create Account 🚀</h2>
    <p class="auth-sub">Join thousands of learners — completely free.</p>

    <?php if($error): ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="POST" novalidate>
      <div class="field">
        <label>Full Name</label>
        <input type="text" name="name" placeholder="John Doe" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Email Address</label>
        <input type="email" name="email" placeholder="you@example.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Password</label>
        <div class="pw-wrap">
          <input type="password" id="p1" name="password" placeholder="Min. 6 characters" required>
          <button type="button" class="pw-toggle" onclick="togglePw('p1',this)">👁</button>
        </div>
      </div>
      <div class="field">
        <label>Confirm Password</label>
        <div class="pw-wrap">
          <input type="password" id="p2" name="confirm" placeholder="Repeat password" required>
          <button type="button" class="pw-toggle" onclick="togglePw('p2',this)">👁</button>
        </div>
      </div>

      <!-- RBAC: Role Selection -->
      <div class="field">
        <label>I want to join as</label>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:4px;">
          <label class="role-card" id="rc-student">
            <input type="radio" name="role" value="student" checked onchange="selectRole('student')">
            <div class="rc-body">
              <div class="rc-icon">📚</div>
              <div class="rc-title">Student</div>
              <div class="rc-sub">Learn from courses</div>
            </div>
          </label>
          <label class="role-card" id="rc-instructor">
            <input type="radio" name="role" value="instructor" onchange="selectRole('instructor')">
            <div class="rc-body">
              <div class="rc-icon">🎓</div>
              <div class="rc-title">Instructor</div>
              <div class="rc-sub">Create & teach courses</div>
            </div>
          </label>
        </div>
      </div>

      <button type="submit" class="btn-submit">Create Account →</button>
    </form>

    <p class="auth-divider">Already have an account? <a href="login.php">Sign in</a></p>
    <a href="../index.php" style="display:block;text-align:center;margin-top:12px;font-size:.83rem;color:var(--muted);">← Back to LearnForge</a>
  </div>
</div>

<style>
.role-card{
  display:flex;align-items:stretch;cursor:pointer;
  background:var(--bg-input);border:1.5px solid var(--border);
  border-radius:10px;padding:14px 12px;transition:border-color .2s,background .2s;
  position:relative;
}
.role-card input[type=radio]{position:absolute;opacity:0;width:0;height:0;}
.role-card.selected{border-color:var(--green);background:rgba(16,185,129,.06);}
.rc-body{text-align:center;width:100%;}
.rc-icon{font-size:1.4rem;margin-bottom:5px;}
.rc-title{font-size:.88rem;font-weight:700;color:var(--text);}
.rc-sub{font-size:.72rem;color:var(--muted);margin-top:2px;}
</style>
<script src="../assets/app.js"></script>
<script>
function selectRole(role) {
  document.getElementById('rc-student').classList.toggle('selected', role === 'student');
  document.getElementById('rc-instructor').classList.toggle('selected', role === 'instructor');
}
selectRole('student');
</script>
</body>
</html>