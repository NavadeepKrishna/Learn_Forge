<?php
session_start();
include 'db.php';

// Already logged in
if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php"); exit();
}

// Rate limiting — max 5 attempts per 15 mins per IP
$ip      = $_SERVER['REMOTE_ADDR'];
$ip_key  = 'fail_' . md5($ip);
$max_att = 5;
$lockout = 900;

if (!isset($_SESSION[$ip_key])) {
    $_SESSION[$ip_key] = ['count' => 0, 'first' => time()];
}

$att       = &$_SESSION[$ip_key];
$locked    = ($att['count'] >= $max_att && (time() - $att['first']) < $lockout);
$remaining = $locked ? ($lockout - (time() - $att['first'])) : 0;
$error     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$locked) {

    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Invalid request. Please refresh and try again.";
    } else {
        $email    = trim($_POST['email']);
        $password = $_POST['password'];

        if (empty($email) || empty($password)) {
            $error = "Email and password are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            // Query by email only
            $stmt = $conn->prepare("SELECT * FROM admins WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $admin = $stmt->get_result()->fetch_assoc();

            if ($admin && password_verify($password, $admin['password'])) {
                // Success — reset attempts
                $att['count'] = 0;

                // Regenerate session to prevent fixation
                session_regenerate_id(true);

                $_SESSION['admin_id']       = $admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_email']    = $admin['email'];
                $_SESSION['admin_ip']       = $ip;
                $_SESSION['admin_ua']       = $_SERVER['HTTP_USER_AGENT'];
                $_SESSION['admin_login_at'] = time();

                // Log the login
                $log = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, ?, ?)");
                $act = "Admin login";
                $tar = "IP: $ip";
                $log->bind_param("iss", $admin['id'], $act, $tar);
                $log->execute();

                header("Location: dashboard.php"); exit();

            } else {
                $att['count']++;
                if ($att['count'] === 1) $att['first'] = time();
                $left  = $max_att - $att['count'];
                $error = $left > 0
                    ? "Wrong email or password. $left attempt(s) left before lockout."
                    : "Too many failed attempts. Locked for 15 minutes.";
            }
        }
    }
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login — Skill Academy</title>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;700&family=Outfit:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
:root{
  --bg:#060a14;
  --card:#0d1421;
  --input:#111d2e;
  --border:#1a3050;
  --red:#e74c3c;
  --red-dim:#c0392b;
  --gold:#f39c12;
  --text:#e8eaf0;
  --sub:#6b7fa3;
  --muted:#3d4f6a;
}
html{height:100%;}
body{
  font-family:'Outfit',sans-serif;
  background:var(--bg);
  color:var(--text);
  min-height:100vh;
  display:flex;
  align-items:center;
  justify-content:center;
  padding:20px;
  position:relative;
  overflow:hidden;
}
body::before{
  content:'';
  position:fixed;inset:0;
  background-image:
    linear-gradient(rgba(192,57,43,0.04) 1px,transparent 1px),
    linear-gradient(90deg,rgba(192,57,43,0.04) 1px,transparent 1px);
  background-size:48px 48px;
  pointer-events:none;
}
body::after{
  content:'';
  position:fixed;
  top:-200px;left:50%;
  transform:translateX(-50%);
  width:600px;height:400px;
  background:radial-gradient(ellipse,rgba(192,57,43,0.12) 0%,transparent 70%);
  pointer-events:none;
}
.wrap{width:100%;max-width:420px;position:relative;z-index:2;animation:up 0.5s ease both;}
@keyframes up{from{opacity:0;transform:translateY(22px);}to{opacity:1;transform:translateY(0);}}

.top-badge{display:flex;align-items:center;justify-content:center;gap:12px;margin-bottom:28px;}
.badge-icon{
  width:48px;height:48px;
  background:linear-gradient(135deg,#c0392b,#e74c3c);
  border-radius:12px;
  display:flex;align-items:center;justify-content:center;
  font-size:1.4rem;
  box-shadow:0 4px 20px rgba(192,57,43,0.4);
}
.badge-label .l1{font-family:'JetBrains Mono',monospace;font-size:0.78rem;font-weight:700;color:var(--red);letter-spacing:0.18em;text-transform:uppercase;}
.badge-label .l2{font-family:'JetBrains Mono',monospace;font-size:0.62rem;color:var(--sub);letter-spacing:0.12em;text-transform:uppercase;}

.card{
  background:var(--card);
  border:1px solid var(--border);
  border-radius:16px;
  padding:38px 32px;
  position:relative;
  box-shadow:0 20px 60px rgba(0,0,0,0.5),0 0 0 1px rgba(192,57,43,0.08);
}
.card::before{
  content:'';
  position:absolute;
  top:0;left:32px;right:32px;height:2px;
  background:linear-gradient(90deg,transparent,#c0392b,transparent);
  border-radius:1px;
}

.card h2{font-size:1.6rem;font-weight:800;margin-bottom:4px;letter-spacing:-0.02em;}
.card .sub{color:var(--sub);font-size:0.85rem;margin-bottom:26px;}

.info-box{
  background:rgba(243,156,18,0.06);
  border:1px solid rgba(243,156,18,0.2);
  border-radius:9px;
  padding:12px 14px;
  margin-bottom:20px;
  font-size:0.82rem;
  color:#b99014;
  line-height:1.55;
}
.info-box strong{color:var(--gold);font-family:'JetBrains Mono',monospace;font-size:0.85rem;}

.alert-error{
  background:rgba(231,76,60,0.09);
  border:1px solid rgba(231,76,60,0.3);
  color:#ff8a80;
  padding:10px 14px;
  border-radius:8px;
  font-size:0.84rem;
  margin-bottom:16px;
  display:flex;gap:8px;
}
.alert-lock{
  background:rgba(243,156,18,0.09);
  border:1px solid rgba(243,156,18,0.3);
  color:var(--gold);
  padding:14px;
  border-radius:8px;
  font-size:0.88rem;
  text-align:center;
  margin-bottom:16px;
}
.lock-timer{
  display:block;
  font-family:'JetBrains Mono',monospace;
  font-size:1.5rem;
  font-weight:700;
  margin-top:6px;
  color:var(--gold);
}

.field{margin-bottom:17px;}
.field label{
  display:block;font-size:0.74rem;font-weight:700;
  color:var(--sub);text-transform:uppercase;
  letter-spacing:0.08em;margin-bottom:7px;
}
.field input{
  width:100%;padding:12px 14px;
  background:var(--input);
  border:1.5px solid var(--border);
  border-radius:9px;color:var(--text);
  font-family:'Outfit',sans-serif;font-size:0.93rem;
  outline:none;transition:border-color 0.2s,box-shadow 0.2s;
}
.field input::placeholder{color:var(--muted);}
.field input:focus{border-color:var(--red-dim);box-shadow:0 0 0 3px rgba(192,57,43,0.14);}

.pw-wrap{position:relative;}
.pw-wrap input{padding-right:44px;}
.pw-eye{
  position:absolute;right:12px;top:50%;
  transform:translateY(-50%);
  background:none;border:none;color:var(--muted);
  cursor:pointer;font-size:1rem;line-height:1;
  padding:4px;transition:color 0.2s;
}
.pw-eye:hover{color:var(--sub);}

.security-note{
  font-size:0.75rem;color:var(--muted);
  margin-bottom:16px;
  display:flex;gap:6px;align-items:flex-start;
}

.btn-login{
  width:100%;padding:13px;
  background:linear-gradient(135deg,#c0392b,#e74c3c);
  color:#fff;border:none;border-radius:9px;
  font-family:'Outfit',sans-serif;
  font-weight:800;font-size:0.97rem;
  cursor:pointer;margin-top:4px;
  transition:opacity 0.2s,transform 0.2s;
  box-shadow:0 4px 18px rgba(192,57,43,0.35);
  letter-spacing:0.02em;
}
.btn-login:hover{opacity:0.88;transform:translateY(-1px);}
.btn-login:disabled{opacity:0.4;cursor:not-allowed;transform:none;}

.back{
  display:block;text-align:center;
  margin-top:20px;color:var(--muted);
  font-size:0.82rem;text-decoration:none;
  transition:color 0.2s;
}
.back:hover{color:var(--sub);}
</style>
</head>
<body>

<div class="wrap">

  <div class="top-badge">
    <div class="badge-icon">🛡️</div>
    <div class="badge-label">
      <div class="l1">Skill Academy</div>
      <div class="l2">Admin Control Panel</div>
    </div>
  </div>

  <div class="card">
    <h2>Admin Login</h2>
    <p class="sub">Restricted access. Authorized personnel only.</p>

    <!-- DEFAULT CREDENTIALS INFO BOX -->
    <div class="info-box">
      📧 Default Admin Email: <strong>admin@skillacademy.com</strong><br>
      🔑 Default Password: <strong>Admin@12345</strong><br>
      ⚠️ Please change your password after first login.
    </div>

    <?php if ($locked): ?>
    <div class="alert-lock">
      🔒 Too many failed attempts. Please wait:
      <span class="lock-timer" id="timer"><?= gmdate("i:s", $remaining) ?></span>
    </div>
    <script>
      let t = <?= $remaining ?>;
      const el = document.getElementById('timer');
      const iv = setInterval(() => {
        t--;
        if (t <= 0) { clearInterval(iv); location.reload(); return; }
        el.textContent = String(Math.floor(t/60)).padStart(2,'0') + ':' + String(t%60).padStart(2,'0');
      }, 1000);
    </script>
    <?php endif; ?>

    <?php if ($error && !$locked): ?>
    <div class="alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off" <?= $locked ? 'style="opacity:0.4;pointer-events:none;"' : '' ?>>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

      <div class="field">
        <label>Admin Email Address</label>
        <input type="email" name="email"
               placeholder="admin@skillacademy.com"
               required autocomplete="off"
               value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>">
      </div>

      <div class="field">
        <label>Password</label>
        <div class="pw-wrap">
          <input type="password" id="pwd" name="password"
                 placeholder="Enter your password" required autocomplete="off">
          <button type="button" class="pw-eye" onclick="togglePw()">👁</button>
        </div>
      </div>

      <p class="security-note">🔐 All login attempts are recorded with IP address and timestamp.</p>

      <button type="submit" class="btn-login" <?= $locked ? 'disabled' : '' ?>>
        🔐 Access Admin Panel
      </button>
    </form>

    <a href="../index.php" class="back">← Back to Skill Academy</a>
  </div>
</div>

<script>
function togglePw() {
  const f = document.getElementById('pwd');
  const b = f.nextElementSibling;
  f.type = f.type === 'password' ? 'text' : 'password';
  b.textContent = f.type === 'password' ? '👁' : '🙈';
}
</script>
</body>
</html>