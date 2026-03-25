<?php
session_start();
include '../db.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: list.php"); exit();
}

$id   = (int)$_GET['id'];
$stmt = $conn->prepare("
    SELECT c.*, u.name AS instructor_name, u.email AS instructor_email
    FROM courses c
    LEFT JOIN users u ON c.instructor_id = u.id
    WHERE c.id = ?
");
$stmt->bind_param("i", $id);
$stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
if (!$course) { header("Location: list.php"); exit(); }

// Check enrollment
$enrolled = false;
if (isset($_SESSION['user_id'])) {
    $chk = $conn->prepare("SELECT id FROM enrollments WHERE user_id=? AND course_id=?");
    $chk->bind_param("ii", $_SESSION['user_id'], $id);
    $chk->execute();
    $enrolled = $chk->get_result()->num_rows > 0;
}

// Total enrolled count
$enr_count = $conn->query("SELECT COUNT(*) AS c FROM enrollments WHERE course_id=$id")->fetch_assoc()['c'];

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

[$icon, $iconColor] = getCourseIcon($course['title']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($course['title']) ?> — Skill Academy</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.detail-page { padding-top: 64px; min-height: 100vh; }

.detail-hero-banner {
    height: 220px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
    border-bottom: 1px solid var(--border);
}
.detail-hero-banner::before {
    content: '';
    position: absolute; inset: 0;
    background: linear-gradient(135deg, <?= $iconColor ?>22, <?= $iconColor ?>08, var(--bg2) 70%);
}
.detail-hero-banner img {
    width: 100px; height: 100px;
    object-fit: contain;
    border-radius: 20px;
    position: relative; z-index: 2;
    filter: drop-shadow(0 8px 24px rgba(0,0,0,0.4));
    animation: floatIcon 3s ease-in-out infinite;
}
.detail-hero-banner .fallback-icon {
    font-size: 5rem;
    position: relative; z-index: 2;
    animation: floatIcon 3s ease-in-out infinite;
}
@keyframes floatIcon {
    0%,100% { transform: translateY(0); }
    50%      { transform: translateY(-8px); }
}

.detail-wrapper {
    max-width: 820px;
    margin: 0 auto;
    padding: 40px 24px 60px;
}

.detail-main {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow: hidden;
    margin-bottom: 20px;
    animation: fadeUp 0.5s ease both;
}

.detail-content { padding: 32px 36px; }

.detail-content h1 {
    font-size: 1.8rem;
    font-weight: 800;
    margin-bottom: 10px;
    letter-spacing: -0.02em;
    line-height: 1.2;
}

.detail-content .course-desc {
    color: var(--sub);
    font-size: 0.95rem;
    line-height: 1.7;
    margin-bottom: 24px;
}

/* Info pills row */
.info-pills {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}
.info-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: var(--bg-input);
    border: 1px solid var(--border);
    border-radius: 30px;
    padding: 7px 16px;
    font-size: 0.82rem;
    color: var(--sub);
    font-weight: 600;
}
.info-pill strong { color: var(--text); }
.info-pill.green { border-color: rgba(16,185,129,0.3); color: var(--green); }
.info-pill.gold  { border-color: rgba(243,156,18,0.3);  color: #f39c12; }

/* What you'll learn */
.learn-section {
    background: var(--bg-input);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 22px 24px;
    margin-bottom: 24px;
}
.learn-section h3 {
    font-size: 0.9rem;
    font-weight: 700;
    margin-bottom: 14px;
    color: var(--text);
}
.learn-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}
.learn-item {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    font-size: 0.84rem;
    color: var(--sub);
    line-height: 1.5;
}
.learn-item::before {
    content: '✓';
    color: var(--green);
    font-weight: 700;
    flex-shrink: 0;
    margin-top: 1px;
}

/* Instructor card */
.instructor-card {
    display: flex;
    align-items: center;
    gap: 16px;
    background: var(--bg-input);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 18px 22px;
    margin-bottom: 24px;
}
.ins-avatar {
    width: 52px; height: 52px;
    border-radius: 50%;
    background: linear-gradient(135deg, <?= $iconColor ?>, <?= $iconColor ?>aa);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.4rem;
    font-weight: 800;
    color: #fff;
    flex-shrink: 0;
}
.ins-info .ins-label { font-size: 0.72rem; color: var(--muted); text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 3px; }
.ins-info .ins-name  { font-size: 1rem; font-weight: 700; color: var(--text); }
.ins-info .ins-email { font-size: 0.78rem; color: var(--sub); margin-top: 2px; }

/* Enroll box */
.enroll-box {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 28px;
    animation: fadeUp 0.5s 0.1s ease both;
}
.enroll-box h3 { font-size: 1.1rem; margin-bottom: 6px; }
.enroll-box p  { color: var(--sub); font-size: 0.88rem; margin-bottom: 20px; }

.enroll-stats {
    display: flex;
    gap: 20px;
    margin-bottom: 20px;
}
.enroll-stat { text-align: center; }
.enroll-stat strong {
    display: block;
    font-family: 'Outfit', sans-serif;
    font-size: 1.5rem;
    font-weight: 800;
    color: var(--green);
}
.enroll-stat span { font-size: 0.72rem; color: var(--muted); text-transform: uppercase; letter-spacing: 0.06em; }
.enroll-stat-sep  { width: 1px; background: var(--border); align-self: stretch; }

.btn-enroll {
    width: 100%;
    padding: 14px;
    background: linear-gradient(135deg, var(--green), var(--cyan));
    color: #fff;
    border: none;
    border-radius: 10px;
    font-family: 'Outfit', sans-serif;
    font-weight: 800;
    font-size: 1rem;
    cursor: pointer;
    transition: opacity 0.2s, transform 0.2s;
    box-shadow: 0 4px 18px rgba(16,185,129,0.3);
}
.btn-enroll:hover { opacity: 0.88; transform: translateY(-2px); }

@keyframes fadeUp { from{opacity:0;transform:translateY(18px);}to{opacity:1;transform:translateY(0);} }

@media(max-width:640px) {
    .learn-grid { grid-template-columns: 1fr; }
    .detail-content { padding: 22px 20px; }
    .info-pills { gap: 7px; }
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
    <a href="list.php" class="nav-link">← All Courses</a>
    <?php if(isset($_SESSION['user'])): ?>
      <a href="../dashboard/dashboard.php" class="nav-link">Dashboard</a>
      <a href="../auth/logout.php" class="nav-link nav-cta">Logout</a>
    <?php else: ?>
      <a href="../auth/register.php" class="nav-cta">Join Free →</a>
    <?php endif; ?>
  </div>
</nav>

<div class="detail-page">

  <!-- BANNER -->
  <div class="detail-hero-banner">
    <?php if (!empty($course['image'])): ?>
      <img src="<?= htmlspecialchars($course['image']) ?>"
           alt="<?= htmlspecialchars($course['title']) ?>"
           onerror="this.style.display='none';document.getElementById('fallback').style.display='block'">
      <span id="fallback" class="fallback-icon" style="display:none;"><?= $icon ?></span>
    <?php else: ?>
      <span class="fallback-icon"><?= $icon ?></span>
    <?php endif; ?>
  </div>

  <div class="detail-wrapper">
    <div style="display:grid;grid-template-columns:1fr 300px;gap:22px;align-items:flex-start;">

      <!-- LEFT COLUMN -->
      <div>
        <div class="detail-main">
          <div class="detail-content">

            <h1><?= htmlspecialchars($course['title']) ?></h1>
            <p class="course-desc"><?= htmlspecialchars($course['description']) ?></p>

            <!-- INFO PILLS -->
            <div class="info-pills">
              <div class="info-pill">⏱ <strong>3 Months</strong></div>
              <div class="info-pill">🎓 <strong>Beginner</strong></div>
              <div class="info-pill green">🪑 <strong><?= (int)$course['slots'] ?> slots left</strong></div>
              <div class="info-pill gold">👥 <strong><?= $enr_count ?> enrolled</strong></div>
              <div class="info-pill">🏆 <strong>Certificate</strong></div>
              <div class="info-pill">💼 <strong>Job Ready</strong></div>
            </div>

            <!-- WHAT YOU WILL LEARN -->
            <div class="learn-section">
              <h3>📌 What you will learn</h3>
              <div class="learn-grid">
                <?php
                $learns = [
                    "Real-world project experience",
                    "Industry-standard best practices",
                    "Hands-on coding exercises",
                    "Problem-solving techniques",
                    "Portfolio-ready projects",
                    "Interview preparation skills",
                ];
                foreach ($learns as $l): ?>
                <div class="learn-item"><?= htmlspecialchars($l) ?></div>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- INSTRUCTOR -->
            <?php if (!empty($course['instructor_name'])): ?>
            <div class="instructor-card">
              <div class="ins-avatar">
                <?= strtoupper(substr($course['instructor_name'], 0, 1)) ?>
              </div>
              <div class="ins-info">
                <div class="ins-label">Your Instructor</div>
                <div class="ins-name"><?= htmlspecialchars($course['instructor_name']) ?></div>
                <div class="ins-email"><?= htmlspecialchars($course['instructor_email'] ?? '') ?></div>
              </div>
            </div>
            <?php endif; ?>

          </div>
        </div>
      </div>

      <!-- RIGHT COLUMN — ENROLL BOX -->
      <div style="position:sticky;top:80px;">
        <div class="enroll-box">
          <h3>Ready to start? 🚀</h3>
          <p>Join this course and build real skills with expert guidance.</p>

          <div class="enroll-stats">
            <div class="enroll-stat">
              <strong><?= (int)$course['slots'] ?></strong>
              <span>Slots Left</span>
            </div>
            <div class="enroll-stat-sep"></div>
            <div class="enroll-stat">
              <strong><?= $enr_count ?></strong>
              <span>Enrolled</span>
            </div>
            <div class="enroll-stat-sep"></div>
            <div class="enroll-stat">
              <strong>3</strong>
              <span>Months</span>
            </div>
          </div>

          <?php if (isset($_SESSION['user_id'])): ?>
            <?php if ($enrolled): ?>
              <div class="alert alert-success" style="margin-bottom:14px;">
                ✅ You are already enrolled!
              </div>
              <a href="../dashboard/dashboard.php"
                 class="action-btn primary"
                 style="display:block;text-align:center;padding:13px;border-radius:10px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;font-weight:700;text-decoration:none;">
                Go to Dashboard →
              </a>
            <?php elseif ($course['slots'] <= 0): ?>
              <div class="alert alert-error">❌ Fully booked. Check back later.</div>
            <?php else: ?>
              <form method="POST" action="enroll.php">
                <input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>">
                <button type="submit" class="btn-enroll">
                  ✅ Enroll Now — It's Free
                </button>
              </form>
            <?php endif; ?>
          <?php else: ?>
            <p style="color:var(--sub);font-size:0.87rem;margin-bottom:14px;">
              Create a free account or sign in to enroll in this course.
            </p>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <a href="../auth/register.php"
                 style="display:block;text-align:center;padding:13px;border-radius:10px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;font-weight:700;text-decoration:none;">
                Create Free Account
              </a>
              <a href="../auth/login.php"
                 style="display:block;text-align:center;padding:12px;border-radius:10px;background:transparent;color:var(--text);font-weight:600;text-decoration:none;border:1px solid var(--border);">
                Sign In
              </a>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="../assets/app.js"></script>
</body>
</html>