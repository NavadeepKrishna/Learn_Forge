<?php
session_start();
include '../db.php';

// Fetch courses with instructor name
$res = $conn->query("
    SELECT c.*, u.name AS instructor_name
    FROM courses c
    LEFT JOIN users u ON c.instructor_id = u.id
    ORDER BY c.id ASC
");

// Fallback icon map by keyword
function getCourseIcon($title) {
    $t = strtolower($title);
    if (str_contains($t, 'react'))      return ['🔵', '#61DAFB'];
    if (str_contains($t, 'python'))     return ['🐍', '#3776AB'];
    if (str_contains($t, 'java') && !str_contains($t, 'script')) return ['☕', '#ED8B00'];
    if (str_contains($t, 'javascript') || str_contains($t, 'js')) return ['🟡', '#F7DF1E'];
    if (str_contains($t, 'web') || str_contains($t, 'full'))      return ['🌐', '#10b981'];
    if (str_contains($t, 'css'))        return ['🎨', '#264de4'];
    if (str_contains($t, 'sql') || str_contains($t, 'database'))  return ['🗄️', '#00758F'];
    if (str_contains($t, 'data science') || str_contains($t, 'data')) return ['📊', '#FF6B35'];
    if (str_contains($t, 'machine') || str_contains($t, 'ml') || str_contains($t, 'ai')) return ['🤖', '#6366f1'];
    if (str_contains($t, 'cloud') || str_contains($t, 'aws'))     return ['☁️', '#FF9900'];
    if (str_contains($t, 'devops') || str_contains($t, 'ci'))     return ['⚙️', '#2496ED'];
    if (str_contains($t, 'android') || str_contains($t, 'mobile'))return ['📱', '#3DDC84'];
    if (str_contains($t, 'cyber') || str_contains($t, 'security'))return ['🛡️', '#e74c3c'];
    if (str_contains($t, 'ui') || str_contains($t, 'ux') || str_contains($t, 'design')) return ['🎭', '#F24E1E'];
    if (str_contains($t, 'c++') || str_contains($t, 'cpp'))       return ['⚡', '#00599C'];
    return ['📚', '#10b981'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Courses — Skill Academy</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.course-card {
    cursor: pointer;
    transition: transform 0.25s, border-color 0.25s, box-shadow 0.25s;
}
.course-card:hover {
    transform: translateY(-6px);
    border-color: rgba(16,185,129,0.4);
    box-shadow: 0 16px 40px rgba(0,0,0,0.45);
}
.course-thumb {
    height: 140px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-bottom: 1px solid var(--border);
    position: relative;
    overflow: hidden;
}
.thumb-icon-wrap {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
}
.thumb-icon-wrap img {
    width: 72px;
    height: 72px;
    object-fit: contain;
    border-radius: 16px;
    filter: drop-shadow(0 4px 12px rgba(0,0,0,0.3));
    transition: transform 0.3s;
}
.course-card:hover .thumb-icon-wrap img {
    transform: scale(1.1);
}
.thumb-emoji {
    font-size: 3.2rem;
    line-height: 1;
    filter: drop-shadow(0 4px 8px rgba(0,0,0,0.3));
    transition: transform 0.3s;
}
.course-card:hover .thumb-emoji {
    transform: scale(1.1);
}
.instructor-row {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 6px;
}
.instructor-avatar {
    width: 22px; height: 22px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.65rem;
    font-weight: 700;
    color: #fff;
    flex-shrink: 0;
}
.instructor-name {
    font-size: 0.75rem;
    color: var(--sub);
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
    <?php if(isset($_SESSION['user'])): ?>
      <?php if($_SESSION['role'] === 'instructor'): ?>
        <a href="create.php" class="nav-link">+ Create</a>
      <?php endif; ?>
      <a href="../dashboard/dashboard.php" class="nav-link">Dashboard</a>
      <a href="../auth/logout.php" class="nav-link nav-cta">Logout</a>
    <?php else: ?>
      <a href="../auth/login.php" class="nav-link">Sign In</a>
      <a href="../auth/register.php" class="nav-cta">Join Free →</a>
    <?php endif; ?>
  </div>
</nav>

<div class="page-wrapper">
  <div class="page-header">
    <div class="section-eyebrow">Library</div>
    <h2>Explore <span class="grad-text">All Courses</span></h2>
    <p>Pick a course and start building real skills today.</p>
  </div>

  <div class="courses-grid">
    <?php
    if ($res && $res->num_rows > 0):
      $i = 0;
      while ($c = $res->fetch_assoc()):
        $i++;
        [$icon, $iconColor] = getCourseIcon($c['title']);
        $initials = strtoupper(substr($c['instructor_name'] ?? 'I', 0, 1));
        $bgColors = ['#10b981','#06b6d4','#6366f1','#f39c12','#e74c3c'];
        $bgColor  = $bgColors[($i - 1) % count($bgColors)];
    ?>
    <div class="course-card d<?= ($i % 4) + 1 ?>"
         onclick="window.location='course_detail.php?id=<?= (int)$c['id'] ?>'"
         style="text-decoration:none;">

      <!-- THUMBNAIL -->
      <div class="course-thumb" style="background: linear-gradient(135deg, <?= $iconColor ?>18, <?= $iconColor ?>08);">
        <div class="thumb-icon-wrap">
          <?php if (!empty($c['image'])): ?>
            <img src="<?= htmlspecialchars($c['image']) ?>"
                 alt="<?= htmlspecialchars($c['title']) ?>"
                 onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
            <span class="thumb-emoji" style="display:none;"><?= $icon ?></span>
          <?php else: ?>
            <span class="thumb-emoji"><?= $icon ?></span>
          <?php endif; ?>
        </div>
      </div>

      <!-- BODY -->
      <div class="course-body">
        <h3><?= htmlspecialchars($c['title']) ?></h3>
        <p><?= htmlspecialchars(mb_substr($c['description'], 0, 90)) . (mb_strlen($c['description']) > 90 ? '…' : '') ?></p>

        <!-- Instructor -->
        <?php if (!empty($c['instructor_name'])): ?>
        <div class="instructor-row">
          <div class="instructor-avatar" style="background:<?= $bgColor ?>;">
            <?= $initials ?>
          </div>
          <span class="instructor-name"><?= htmlspecialchars($c['instructor_name']) ?></span>
        </div>
        <?php endif; ?>

        <div class="course-tags" style="margin-top:10px;">
          <span class="tag">⏱ 3 Months</span>
          <span class="tag">🎓 Beginner</span>
        </div>
      </div>

      <!-- FOOTER -->
      <div class="course-footer">
        <span class="slot-info">
          <span class="slot-dot" style="background:<?= $c['slots'] > 5 ? 'var(--green)' : '#f39c12' ?>;"></span>
          <?= (int)$c['slots'] ?> slots left
        </span>
        <?php if(isset($_SESSION['user'])): ?>
          <a href="course_detail.php?id=<?= (int)$c['id'] ?>"
             class="btn-card"
             onclick="event.stopPropagation()">View →</a>
        <?php else: ?>
          <a href="../auth/login.php"
             class="btn-card-ghost"
             onclick="event.stopPropagation()">Login to Enroll</a>
        <?php endif; ?>
      </div>
    </div>
    <?php
      endwhile;
    else: ?>
    <div class="empty">
      <div class="empty-icon">📚</div>
      <h3>No courses yet</h3>
      <p>Run seed_users.php first to populate the database.</p>
    </div>
    <?php endif; ?>
  </div>
</div>

<footer>
  <a href="../index.php" class="nav-brand">
    <div class="nav-icon">⚡</div><span>Skill Academy</span>
  </a>
  <p>© 2025 Skill Academy</p>
</footer>

<script src="../assets/app.js"></script>
</body>
</html>