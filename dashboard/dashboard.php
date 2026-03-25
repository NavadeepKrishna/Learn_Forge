<?php
session_start();
include '../db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php"); exit();
}

$uid  = $_SESSION['user_id'];
$role = $_SESSION['role'];
$name = $_SESSION['name'];

// ── PASSWORD CHANGE HANDLER ──
$pw_success = '';
$pw_error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current  = $_POST['current_password'];
    $new_pw   = $_POST['new_password'];
    $confirm  = $_POST['confirm_password'];

    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!password_verify($current, $row['password'])) {
        $pw_error = "Current password is incorrect.";
    } elseif (strlen($new_pw) < 6) {
        $pw_error = "New password must be at least 6 characters.";
    } elseif ($new_pw !== $confirm) {
        $pw_error = "New passwords do not match.";
    } else {
        $hash = password_hash($new_pw, PASSWORD_BCRYPT);
        $upd  = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $upd->bind_param("si", $hash, $uid);
        $upd->execute();
        $pw_success = "Password updated successfully!";
    }
}

// ── STUDENT: enrolled courses ──
$enrolled_courses = [];
$enrolled_count   = 0;
if ($role === 'student') {
    $r = $conn->prepare("
        SELECT c.id, c.title, c.description, c.slots, c.image,
               u.name AS instructor_name
        FROM enrollments e
        JOIN courses c ON e.course_id = c.id
        LEFT JOIN users u ON c.instructor_id = u.id
        WHERE e.user_id = ?
        ORDER BY e.id DESC
    ");
    $r->bind_param("i", $uid);
    $r->execute();
    $res = $r->get_result();
    while ($row = $res->fetch_assoc()) {
        $enrolled_courses[] = $row;
    }
    $enrolled_count = count($enrolled_courses);
}

// ── INSTRUCTOR: courses with enrollment counts ──
$instructor_courses = [];
$created_count      = 0;
$total_students     = 0;
if ($role === 'instructor') {
    $r = $conn->prepare("
        SELECT c.id, c.title, c.description, c.slots, c.image,
               COUNT(e.id) AS enrolled_count
        FROM courses c
        LEFT JOIN enrollments e ON c.id = e.course_id
        WHERE c.instructor_id = ?
        GROUP BY c.id
        ORDER BY c.id DESC
    ");
    $r->bind_param("i", $uid);
    $r->execute();
    $res = $r->get_result();
    while ($row = $res->fetch_assoc()) {
        $instructor_courses[] = $row;
        $total_students += $row['enrolled_count'];
    }
    $created_count = count($instructor_courses);
}

// Course icon helper
function getCourseIcon($title) {
    $t = strtolower($title);
    if (str_contains($t, 'react'))      return ['🔵', '#61DAFB'];
    if (str_contains($t, 'python'))     return ['🐍', '#3776AB'];
    if (str_contains($t, 'java') && !str_contains($t, 'script')) return ['☕', '#ED8B00'];
    if (str_contains($t, 'web') || str_contains($t, 'full'))     return ['🌐', '#10b981'];
    if (str_contains($t, 'css'))        return ['🎨', '#264de4'];
    if (str_contains($t, 'sql') || str_contains($t, 'database')) return ['🗄️', '#00758F'];
    if (str_contains($t, 'data'))       return ['📊', '#FF6B35'];
    if (str_contains($t, 'machine') || str_contains($t, 'ml'))   return ['🤖', '#6366f1'];
    if (str_contains($t, 'cloud') || str_contains($t, 'aws'))    return ['☁️', '#FF9900'];
    if (str_contains($t, 'devops'))     return ['⚙️', '#2496ED'];
    if (str_contains($t, 'android'))    return ['📱', '#3DDC84'];
    if (str_contains($t, 'cyber') || str_contains($t, 'security')) return ['🛡️', '#e74c3c'];
    if (str_contains($t, 'ui') || str_contains($t, 'ux') || str_contains($t, 'design')) return ['🎭', '#F24E1E'];
    if (str_contains($t, 'c++'))        return ['⚡', '#00599C'];
    return ['📚', '#10b981'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — Skill Academy</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
/* ── TAB SYSTEM ── */
.tabs {
  display: flex;
  gap: 6px;
  border-bottom: 1px solid var(--border);
  padding: 0 40px;
  background: var(--bg2);
  flex-wrap: wrap;
}
.tab-btn {
  padding: 14px 20px;
  font-family: 'Outfit', sans-serif;
  font-size: 0.88rem;
  font-weight: 600;
  color: var(--sub);
  background: none;
  border: none;
  border-bottom: 2px solid transparent;
  cursor: pointer;
  transition: color 0.2s, border-color 0.2s;
  display: flex;
  align-items: center;
  gap: 7px;
  margin-bottom: -1px;
}
.tab-btn:hover { color: var(--text); }
.tab-btn.active { color: var(--text); border-bottom-color: var(--green); }

.tab-pane { display: none; }
.tab-pane.active { display: block; }

/* ── STATS ROW ── */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 16px;
  margin-bottom: 28px;
}
.stat-card {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: 12px;
  padding: 22px 20px;
  cursor: pointer;
  transition: transform 0.25s, border-color 0.25s, box-shadow 0.25s;
  animation: fadeUp 0.5s ease both;
  position: relative;
  overflow: hidden;
}
.stat-card::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0; height: 2px;
  background: var(--grad);
  opacity: 0;
  transition: opacity 0.3s;
}
.stat-card:hover { transform: translateY(-4px); border-color: rgba(16,185,129,0.3); box-shadow: 0 8px 28px rgba(0,0,0,0.3); }
.stat-card:hover::before { opacity: 1; }
.stat-card.clickable { cursor: pointer; }
.sc-label { font-size: 0.72rem; color: var(--muted); text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 10px; }
.sc-val   { font-family: 'Outfit', sans-serif; font-size: 2.2rem; font-weight: 800; }
.sc-val.green { color: var(--green); }
.sc-val.cyan  { color: var(--cyan); }
.sc-val.gold  { color: #f39c12; }
.sc-hint { font-size: 0.72rem; color: var(--muted); margin-top: 6px; }

/* ── COURSE GRID ── */
.my-courses-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 18px;
  margin-top: 20px;
}

.my-course-card {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: 14px;
  overflow: hidden;
  animation: fadeUp 0.4s ease both;
  transition: transform 0.25s, border-color 0.25s;
}
.my-course-card:hover { transform: translateY(-4px); border-color: rgba(16,185,129,0.3); }

.mcc-thumb {
  height: 100px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2.4rem;
  border-bottom: 1px solid var(--border);
}

.mcc-body { padding: 16px 18px; }
.mcc-body h4 { font-size: 0.95rem; font-weight: 700; margin-bottom: 6px; }
.mcc-body p  { font-size: 0.8rem; color: var(--sub); line-height: 1.5; margin-bottom: 12px;
               display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

.mcc-instructor {
  font-size: 0.75rem;
  color: var(--muted);
  margin-bottom: 10px;
  display: flex;
  align-items: center;
  gap: 6px;
}
.mcc-instructor span { color: var(--cyan); font-weight: 600; }

/* ── ENROLLMENT BAR (instructor) ── */
.enroll-bar-wrap { margin-top: 10px; }
.enroll-bar-label {
  display: flex;
  justify-content: space-between;
  font-size: 0.75rem;
  color: var(--sub);
  margin-bottom: 5px;
}
.enroll-bar {
  height: 6px;
  background: var(--bg-input, #1a2235);
  border-radius: 3px;
  overflow: hidden;
}
.enroll-bar-fill {
  height: 100%;
  background: linear-gradient(90deg, var(--green), var(--cyan));
  border-radius: 3px;
  transition: width 1s ease;
}

.student-count-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: rgba(16,185,129,0.1);
  border: 1px solid rgba(16,185,129,0.25);
  color: var(--green);
  padding: 3px 10px;
  border-radius: 20px;
  font-size: 0.75rem;
  font-weight: 700;
}

/* ── PASSWORD FORM ── */
.pw-form-card {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: 14px;
  padding: 32px;
  max-width: 480px;
  animation: fadeUp 0.5s ease both;
}
.pw-form-card h3 { font-size: 1.1rem; margin-bottom: 6px; }
.pw-form-card .sub { color: var(--sub); font-size: 0.87rem; margin-bottom: 24px; }

.field { margin-bottom: 16px; }
.field label {
  display: block; font-size: 0.75rem; font-weight: 700;
  color: var(--sub); text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 7px;
}
.field .pw-wrap { position: relative; }
.field input[type="password"],
.field input[type="text"] {
  width: 100%; padding: 11px 44px 11px 14px;
  background: var(--bg-input, #1a2235);
  border: 1.5px solid var(--border);
  border-radius: 9px; color: var(--text);
  font-family: 'Outfit', sans-serif; font-size: 0.92rem;
  outline: none; transition: border-color 0.2s, box-shadow 0.2s;
}
.field input:focus {
  border-color: var(--cyan);
  box-shadow: 0 0 0 3px rgba(6,182,212,0.12);
}
.eye-btn {
  position: absolute; right: 12px; top: 50%;
  transform: translateY(-50%);
  background: none; border: none;
  color: var(--muted); cursor: pointer;
  font-size: 1rem; padding: 4px; line-height: 1;
  transition: color 0.2s;
}
.eye-btn:hover { color: var(--sub); }

.btn-save-pw {
  width: 100%; padding: 12px;
  background: var(--grad);
  color: #fff; border: none; border-radius: 9px;
  font-family: 'Outfit', sans-serif; font-weight: 700; font-size: 0.95rem;
  cursor: pointer; margin-top: 6px;
  transition: opacity 0.2s, transform 0.2s;
  box-shadow: 0 4px 16px rgba(16,185,129,0.25);
}
.btn-save-pw:hover { opacity: 0.88; transform: translateY(-1px); }

.alert-s { background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); color: #6ee7b7; padding: 10px 14px; border-radius: 8px; font-size: 0.86rem; margin-bottom: 16px; }
.alert-e { background: rgba(231,76,60,0.08);  border: 1px solid rgba(231,76,60,0.25);  color: #ff8a80; padding: 10px 14px; border-radius: 8px; font-size: 0.86rem; margin-bottom: 16px; }

.empty-state { text-align: center; padding: 60px 20px; }
.empty-state .ei { font-size: 3rem; margin-bottom: 14px; }
.empty-state h3  { font-size: 1.1rem; margin-bottom: 6px; }
.empty-state p   { color: var(--sub); font-size: 0.88rem; margin-bottom: 20px; }

@keyframes fadeUp { from{opacity:0;transform:translateY(18px);}to{opacity:1;transform:translateY(0);} }

.dashboard-body { padding: 32px 40px; }
.quick-section h3 {
  font-size: 0.78rem; color: var(--muted); text-transform: uppercase;
  letter-spacing: 0.1em; font-weight: 700; margin-bottom: 14px;
}
.actions-row { display: flex; gap: 12px; flex-wrap: wrap; }

@media(max-width:640px) {
  .tabs { padding: 0 16px; }
  .dashboard-body { padding: 20px 16px; }
  .my-courses-grid { grid-template-columns: 1fr; }
}
</style>
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand">
    <div class="nav-icon">⚡</div>
    <span>Skill Academy</span>
  </a>
  <div class="nav-right">
    <span class="nav-role-badge"><?= $role === 'instructor' ? '🎓 Instructor' : '📚 Student' ?></span>
    <a href="../courses/list.php" class="nav-link">Courses</a>
    <a href="../auth/logout.php" class="nav-link nav-cta">Logout</a>
  </div>
</nav>

<div class="page-wrapper" style="padding-top:64px;">

  <!-- HEADER -->
  <div class="dashboard-hero">
    <h1>Welcome back, <span class="grad-text"><?= htmlspecialchars($name) ?></span> 👋</h1>
    <p>Manage your <?= $role === 'instructor' ? 'courses and students' : 'learning journey' ?> from here.</p>
  </div>

  <!-- TABS -->
  <div class="tabs">
    <button class="tab-btn active" onclick="switchTab('overview', this)">
      📊 Overview
    </button>
    <?php if ($role === 'student'): ?>
    <button class="tab-btn" onclick="switchTab('mycourses', this)" id="mycoursesTab">
      📚 My Courses
      <span style="background:var(--green);color:#fff;padding:1px 7px;border-radius:10px;font-size:0.7rem;">
        <?= $enrolled_count ?>
      </span>
    </button>
    <?php else: ?>
    <button class="tab-btn" onclick="switchTab('mycourses', this)" id="mycoursesTab">
      🎓 My Courses
      <span style="background:var(--green);color:#fff;padding:1px 7px;border-radius:10px;font-size:0.7rem;">
        <?= $created_count ?>
      </span>
    </button>
    <?php endif; ?>
    <button class="tab-btn" onclick="switchTab('password', this)">
      🔐 Change Password
    </button>
  </div>

  <div class="dashboard-body">

    <!-- ══════════════════════════════════════
         TAB 1: OVERVIEW
    ══════════════════════════════════════ -->
    <div class="tab-pane active" id="tab-overview">

      <?php if ($role === 'student'): ?>
      <!-- STUDENT STATS -->
      <div class="stats-grid">
        <div class="stat-card clickable" onclick="switchTab('mycourses', document.getElementById('mycoursesTab'))">
          <div class="sc-label">Courses Enrolled</div>
          <div class="sc-val green"><?= $enrolled_count ?></div>
          <div class="sc-hint">Click to view →</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Account Type</div>
          <div class="sc-val cyan" style="font-size:1.3rem;">Student</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Certificates</div>
          <div class="sc-val gold"><?= $enrolled_count ?></div>
          <div class="sc-hint">On completion</div>
        </div>
      </div>

      <?php else: ?>
      <!-- INSTRUCTOR STATS -->
      <div class="stats-grid">
        <div class="stat-card clickable" onclick="switchTab('mycourses', document.getElementById('mycoursesTab'))">
          <div class="sc-label">Courses Created</div>
          <div class="sc-val green"><?= $created_count ?></div>
          <div class="sc-hint">Click to view →</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Total Students</div>
          <div class="sc-val cyan"><?= $total_students ?></div>
          <div class="sc-hint">Across all courses</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Account Type</div>
          <div class="sc-val gold" style="font-size:1.3rem;">Instructor</div>
        </div>
      </div>
      <?php endif; ?>

      <!-- QUICK ACTIONS -->
      <div class="quick-section">
        <h3>Quick Actions</h3>
        <div class="actions-row">
          <a href="../courses/list.php" class="action-btn primary">📚 Browse Courses</a>
          <?php if ($role === 'instructor'): ?>
            <a href="../courses/create.php" class="action-btn ghost">➕ Create New Course</a>
          <?php endif; ?>
          <button class="action-btn ghost" onclick="switchTab('password', document.querySelector('.tab-btn:last-child'))">
            🔐 Change Password
          </button>
        </div>
      </div>
    </div>

    <!-- ══════════════════════════════════════
         TAB 2: MY COURSES
    ══════════════════════════════════════ -->
    <div class="tab-pane" id="tab-mycourses">

      <?php if ($role === 'student'): ?>
      <!-- STUDENT: ENROLLED COURSES -->
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
        <div>
          <h2 style="font-size:1.2rem;margin-bottom:4px;">My Enrolled Courses</h2>
          <p style="color:var(--sub);font-size:0.85rem;">
            <?= $enrolled_count ?> course<?= $enrolled_count !== 1 ? 's' : '' ?> enrolled
          </p>
        </div>
        <a href="../courses/list.php" class="action-btn primary">+ Explore More</a>
      </div>

      <?php if ($enrolled_count > 0): ?>
      <div class="my-courses-grid">
        <?php foreach ($enrolled_courses as $i => $c):
          [$icon, $iconColor] = getCourseIcon($c['title']);
        ?>
        <div class="my-course-card" style="animation-delay:<?= $i * 0.07 ?>s;">
          <div class="mcc-thumb" style="background:linear-gradient(135deg,<?= $iconColor ?>20,<?= $iconColor ?>08);">
            <?php if (!empty($c['image'])): ?>
              <img src="<?= htmlspecialchars($c['image']) ?>"
                   style="width:56px;height:56px;object-fit:contain;border-radius:12px;filter:drop-shadow(0 4px 8px rgba(0,0,0,0.3));"
                   onerror="this.style.display='none';this.nextSibling.style.display='block'">
              <span style="display:none;font-size:2.4rem;"><?= $icon ?></span>
            <?php else: ?>
              <span style="font-size:2.4rem;"><?= $icon ?></span>
            <?php endif; ?>
          </div>
          <div class="mcc-body">
            <h4><?= htmlspecialchars($c['title']) ?></h4>
            <p><?= htmlspecialchars($c['description']) ?></p>
            <?php if (!empty($c['instructor_name'])): ?>
            <div class="mcc-instructor">
              👨‍🏫 Instructor: <span><?= htmlspecialchars($c['instructor_name']) ?></span>
            </div>
            <?php endif; ?>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <span class="tag">⏱ 3 Months</span>
              <span class="tag">🏆 Certificate</span>
            </div>
            <a href="../courses/course_detail.php?id=<?= (int)$c['id'] ?>"
               style="display:inline-flex;align-items:center;gap:6px;margin-top:12px;padding:8px 16px;background:var(--grad);color:#fff;border-radius:8px;font-size:0.82rem;font-weight:700;text-decoration:none;">
              View Course →
            </a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <?php else: ?>
      <div class="empty-state">
        <div class="ei">📚</div>
        <h3>No courses enrolled yet</h3>
        <p>Start learning today by enrolling in a course.</p>
        <a href="../courses/list.php" class="action-btn primary">Browse Courses →</a>
      </div>
      <?php endif; ?>

      <?php else: ?>
      <!-- INSTRUCTOR: COURSE ENROLLMENT STATS -->
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
        <div>
          <h2 style="font-size:1.2rem;margin-bottom:4px;">My Courses & Enrollment</h2>
          <p style="color:var(--sub);font-size:0.85rem;">
            <?= $created_count ?> course<?= $created_count !== 1 ? 's' : '' ?> · <?= $total_students ?> total students enrolled
          </p>
        </div>
        <a href="../courses/create.php" class="action-btn primary">+ Create Course</a>
      </div>

      <?php if ($created_count > 0): ?>
      <div class="my-courses-grid">
        <?php foreach ($instructor_courses as $i => $c):
          [$icon, $iconColor] = getCourseIcon($c['title']);
          $max_slots    = $c['slots'] + $c['enrolled_count'];
          $pct          = $max_slots > 0 ? round(($c['enrolled_count'] / $max_slots) * 100) : 0;
        ?>
        <div class="my-course-card" style="animation-delay:<?= $i * 0.07 ?>s;">
          <div class="mcc-thumb" style="background:linear-gradient(135deg,<?= $iconColor ?>20,<?= $iconColor ?>08);">
            <?php if (!empty($c['image'])): ?>
              <img src="<?= htmlspecialchars($c['image']) ?>"
                   style="width:56px;height:56px;object-fit:contain;border-radius:12px;filter:drop-shadow(0 4px 8px rgba(0,0,0,0.3));"
                   onerror="this.style.display='none';this.nextSibling.style.display='block'">
              <span style="display:none;font-size:2.4rem;"><?= $icon ?></span>
            <?php else: ?>
              <span style="font-size:2.4rem;"><?= $icon ?></span>
            <?php endif; ?>
          </div>
          <div class="mcc-body">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;margin-bottom:6px;">
              <h4 style="margin-bottom:0;"><?= htmlspecialchars($c['title']) ?></h4>
              <span class="student-count-badge">
                👥 <?= $c['enrolled_count'] ?>
              </span>
            </div>
            <p><?= htmlspecialchars($c['description']) ?></p>

            <!-- Enrollment progress bar -->
            <div class="enroll-bar-wrap">
              <div class="enroll-bar-label">
                <span><?= $c['enrolled_count'] ?> students enrolled</span>
                <span><?= $c['slots'] ?> slots left</span>
              </div>
              <div class="enroll-bar">
                <div class="enroll-bar-fill" style="width:<?= $pct ?>%;"></div>
              </div>
            </div>

            <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;">
              <span class="tag">⏱ 3 Months</span>
              <span class="tag" style="color:<?= $c['slots'] > 0 ? 'var(--green)' : '#f87171' ?>;">
                <?= $c['slots'] > 0 ? '🟢 Open' : '🔴 Full' ?>
              </span>
            </div>

            <a href="../courses/course_detail.php?id=<?= (int)$c['id'] ?>"
               style="display:inline-flex;align-items:center;gap:6px;margin-top:12px;padding:8px 16px;background:var(--grad);color:#fff;border-radius:8px;font-size:0.82rem;font-weight:700;text-decoration:none;">
              View Course →
            </a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <?php else: ?>
      <div class="empty-state">
        <div class="ei">🎓</div>
        <h3>No courses created yet</h3>
        <p>Create your first course and start teaching.</p>
        <a href="../courses/create.php" class="action-btn primary">Create Course →</a>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- ══════════════════════════════════════
         TAB 3: CHANGE PASSWORD
    ══════════════════════════════════════ -->
    <div class="tab-pane" id="tab-password">
      <div class="pw-form-card">
        <h3>🔐 Change Password</h3>
        <p class="sub">Update your account password. Use a strong password with at least 6 characters.</p>

        <?php if ($pw_success): ?>
          <div class="alert-s">✅ <?= htmlspecialchars($pw_success) ?></div>
        <?php endif; ?>
        <?php if ($pw_error): ?>
          <div class="alert-e">⚠️ <?= htmlspecialchars($pw_error) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
          <input type="hidden" name="change_password" value="1">

          <div class="field">
            <label>Current Password</label>
            <div class="pw-wrap">
              <input type="password" id="pw_current" name="current_password"
                     placeholder="Enter current password" required>
              <button type="button" class="eye-btn" onclick="toggleEye('pw_current',this)">👁</button>
            </div>
          </div>

          <div class="field">
            <label>New Password</label>
            <div class="pw-wrap">
              <input type="password" id="pw_new" name="new_password"
                     placeholder="Min. 6 characters" required>
              <button type="button" class="eye-btn" onclick="toggleEye('pw_new',this)">👁</button>
            </div>
          </div>

          <div class="field">
            <label>Confirm New Password</label>
            <div class="pw-wrap">
              <input type="password" id="pw_confirm" name="confirm_password"
                     placeholder="Repeat new password" required>
              <button type="button" class="eye-btn" onclick="toggleEye('pw_confirm',this)">👁</button>
            </div>
          </div>

          <button type="submit" class="btn-save-pw">💾 Update Password</button>
        </form>
      </div>
    </div>

  </div><!-- /dashboard-body -->
</div>

<footer>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">⚡</div><span>Skill Academy</span></a>
  <p>© 2025 Skill Academy</p>
</footer>

<script src="../assets/app.js"></script>
<script>
function switchTab(id, btn) {
  // Hide all panes
  document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  // Show selected
  document.getElementById('tab-' + id).classList.add('active');
  btn.classList.add('active');
  // If password change was successful, scroll to form
  if (id === 'password') window.scrollTo({top: 200, behavior: 'smooth'});
}

function toggleEye(fieldId, btn) {
  const f = document.getElementById(fieldId);
  f.type = f.type === 'password' ? 'text' : 'password';
  btn.textContent = f.type === 'password' ? '👁' : '🙈';
}

<?php if ($pw_success || $pw_error): ?>
// Auto switch to password tab if form was submitted
document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
document.getElementById('tab-password').classList.add('active');
document.querySelector('.tab-btn:last-child').classList.add('active');
<?php endif; ?>
</script>
</body>
</html>