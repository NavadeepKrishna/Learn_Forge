<?php
session_start();
include '../db.php';

// Auto-unenroll inactive students (no login for 30+ days)
$conn->query("
    DELETE e FROM enrollments e
    JOIN users u ON e.user_id = u.id
    WHERE u.last_seen IS NOT NULL
      AND u.last_seen < DATE_SUB(NOW(), INTERVAL 30 DAY)
      AND u.role = 'student'
");

$res = $conn->query("
    SELECT c.*, u.name AS instructor_name
    FROM courses c
    LEFT JOIN users u ON c.instructor_id = u.id
    ORDER BY c.id ASC
");

function getCourseIcon($title) {
    $t = strtolower($title);
    if(str_contains($t,'react'))   return ['🔵','#61DAFB'];
    if(str_contains($t,'python'))  return ['🐍','#3776AB'];
    if(str_contains($t,'java')&&!str_contains($t,'script')) return ['☕','#ED8B00'];
    if(str_contains($t,'web')||str_contains($t,'full'))     return ['🌐','#10b981'];
    if(str_contains($t,'css'))     return ['🎨','#264de4'];
    if(str_contains($t,'sql')||str_contains($t,'database')) return ['🗄️','#00758F'];
    if(str_contains($t,'data'))    return ['📊','#FF6B35'];
    if(str_contains($t,'machine')) return ['🤖','#6366f1'];
    if(str_contains($t,'cloud')||str_contains($t,'aws'))    return ['☁️','#FF9900'];
    if(str_contains($t,'devops'))  return ['⚙️','#2496ED'];
    if(str_contains($t,'android')) return ['📱','#3DDC84'];
    if(str_contains($t,'cyber')||str_contains($t,'security')) return ['🛡️','#e74c3c'];
    if(str_contains($t,'ui')||str_contains($t,'ux')||str_contains($t,'design')) return ['🎭','#F24E1E'];
    if(str_contains($t,'c++'))     return ['⚡','#00599C'];
    return ['📚','#10b981'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Explore Courses — LearnForge | Browse 100+ Expert-Led Courses</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.course-card{cursor:pointer;transition:transform .25s,border-color .25s,box-shadow .25s;}
.course-card:hover{transform:translateY(-6px);border-color:rgba(16,185,129,.4);box-shadow:0 16px 40px rgba(0,0,0,.45);}
.course-thumb{height:140px;display:flex;align-items:center;justify-content:center;border-bottom:1px solid var(--border);position:relative;overflow:hidden;}
.thumb-img{width:72px;height:72px;object-fit:contain;border-radius:16px;filter:drop-shadow(0 4px 12px rgba(0,0,0,.3));transition:transform .3s;}
.course-card:hover .thumb-img{transform:scale(1.1);}
.thumb-emoji{font-size:3.2rem;transition:transform .3s;}
.course-card:hover .thumb-emoji{transform:scale(1.1);}
.paid-badge{position:absolute;top:10px;right:10px;background:linear-gradient(135deg,#f39c12,#e67e22);color:#fff;font-size:.72rem;font-weight:800;padding:3px 10px;border-radius:20px;box-shadow:0 2px 8px rgba(243,156,18,.4);}
.free-badge{position:absolute;top:10px;right:10px;background:rgba(16,185,129,.15);border:1px solid rgba(16,185,129,.3);color:#10b981;font-size:.72rem;font-weight:700;padding:3px 10px;border-radius:20px;}
.cert-tag{cursor:pointer;background:rgba(251,191,36,.1);border:1px solid rgba(251,191,36,.3);color:#fbbf24;transition:background .2s;}
.cert-tag:hover{background:rgba(251,191,36,.2);}
.instructor-row{display:flex;align-items:center;gap:7px;margin-top:6px;}
.instructor-avatar{width:22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.65rem;font-weight:700;color:#fff;flex-shrink:0;}
.instructor-name{font-size:.75rem;color:var(--sub);}

/* MODAL */
.modal-overlay{display:none;position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.75);backdrop-filter:blur(6px);align-items:center;justify-content:center;padding:20px;}
.modal-overlay.open{display:flex;animation:fadeIn .2s ease;}
@keyframes fadeIn{from{opacity:0}to{opacity:1}}
.modal-box{background:#0d1421;border:1px solid #1f2d45;border-radius:16px;padding:28px;max-width:680px;width:100%;position:relative;animation:slideUp .3s ease;}
@keyframes slideUp{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
.modal-close{position:absolute;top:14px;right:16px;background:none;border:none;color:#64748b;font-size:1.3rem;cursor:pointer;}
.modal-close:hover{color:#f1f5f9;}

/* CERTIFICATE PREVIEW */
.cert-preview{background:linear-gradient(135deg,#0f172a,#1e293b);border:2px solid #10b981;border-radius:12px;padding:36px;text-align:center;position:relative;overflow:hidden;}
.cert-preview::before{content:'';position:absolute;top:8px;left:8px;right:8px;bottom:8px;border:1px solid rgba(16,185,129,.2);border-radius:8px;pointer-events:none;}
.cert-watermark{position:absolute;opacity:.04;font-size:7rem;top:50%;left:50%;transform:translate(-50%,-50%);font-weight:900;color:#10b981;white-space:nowrap;pointer-events:none;user-select:none;}
.cert-divider{width:60px;height:2px;background:linear-gradient(90deg,#10b981,#06b6d4);margin:12px auto;border-radius:1px;}
</style>
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <div class="nav-right">
    <?php if(isset($_SESSION['user'])): ?>
      <?php if($_SESSION['role']==='instructor'): ?>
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
    <div class="section-eyebrow">Course Library</div>
    <h2>Explore <span class="grad-text">All Courses</span></h2>
    <p>Hand-crafted by industry experts. Start forging your skills today.</p>
  </div>

  <div class="courses-grid">
    <?php
    if ($res && $res->num_rows > 0):
      $i = 0; $bgColors = ['#10b981','#06b6d4','#6366f1','#f39c12','#e74c3c'];
      while ($c = $res->fetch_assoc()):
        $i++;
        [$icon,$iconColor] = getCourseIcon($c['title']);
        $initials = strtoupper(substr($c['instructor_name'] ?? 'I', 0, 1));
        $bgColor  = $bgColors[($i-1) % count($bgColors)];
        $isPaid   = !empty($c['is_paid']) && $c['is_paid'] == 1;
    ?>
    <div class="course-card d<?= ($i%4)+1 ?>"
         onclick="window.location='course_detail.php?id=<?= (int)$c['id'] ?>'">

      <div class="course-thumb" style="background:linear-gradient(135deg,<?= $iconColor ?>18,<?= $iconColor ?>08);">
        <?php if($isPaid): ?>
          <div class="paid-badge">💎 ₹<?= number_format($c['price'],0) ?></div>
        <?php else: ?>
          <div class="free-badge">✅ Free</div>
        <?php endif; ?>
        <?php if(!empty($c['image'])): ?>
          <img class="thumb-img" src="<?= htmlspecialchars($c['image']) ?>" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
          <span class="thumb-emoji" style="display:none;"><?= $icon ?></span>
        <?php else: ?>
          <span class="thumb-emoji"><?= $icon ?></span>
        <?php endif; ?>
      </div>

      <div class="course-body">
        <h3><?= htmlspecialchars($c['title']) ?></h3>
        <p><?= htmlspecialchars(mb_substr($c['description'],0,85)) ?>…</p>
        <?php if(!empty($c['instructor_name'])): ?>
        <div class="instructor-row">
          <div class="instructor-avatar" style="background:<?= $bgColor ?>;"><?= $initials ?></div>
          <span class="instructor-name"><?= htmlspecialchars($c['instructor_name']) ?></span>
        </div>
        <?php endif; ?>
        <div class="course-tags" style="margin-top:10px;">
          <span class="tag">⏱ <?= htmlspecialchars($c['duration']??'3 Months') ?></span>
          <span class="tag">🎓 <?= htmlspecialchars($c['level']??'Beginner') ?></span>
          <span class="tag cert-tag" onclick="event.stopPropagation();showCert('<?= addslashes(htmlspecialchars($c['title'])) ?>','<?= addslashes(htmlspecialchars($c['instructor_name']??'')) ?>')">🏆 Certificate</span>
        </div>
      </div>

      <div class="course-footer">
        <span class="slot-info">
          <span class="slot-dot" style="background:<?= $c['slots']>5?'var(--green)':'#f39c12' ?>;"></span>
          <?= (int)$c['slots'] ?> slots
        </span>
        <div style="display:flex;align-items:center;gap:10px;" onclick="event.stopPropagation()">
          <?php if($isPaid): ?><span style="font-family:'Outfit',sans-serif;font-size:.9rem;font-weight:800;color:#f39c12;">₹<?= number_format($c['price'],0) ?></span>
          <?php else: ?><span style="font-family:'Outfit',sans-serif;font-size:.85rem;font-weight:700;color:#10b981;">Free</span><?php endif; ?>
          <?php if(isset($_SESSION['user'])): ?>
            <a href="course_detail.php?id=<?= (int)$c['id'] ?>" class="btn-card">View →</a>
          <?php else: ?>
            <a href="../auth/login.php" class="btn-card-ghost">Enroll</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endwhile;
    else: ?>
    <div class="empty"><div class="empty-icon">📚</div><h3>No courses yet</h3></div>
    <?php endif; ?>
  </div>
</div>

<footer><div class="footer-inner">
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <p>© 2025 LearnForge · Forge Your Future</p>
</div></footer>

<!-- CERTIFICATE PREVIEW MODAL -->
<div class="modal-overlay" id="certModal" onclick="if(event.target===this)closeCert()">
  <div class="modal-box">
    <button class="modal-close" onclick="closeCert()">✕</button>
    <p style="font-size:.82rem;color:var(--sub);margin-bottom:14px;text-align:center;">🏆 Sample Certificate Preview — Awarded on course completion</p>
    <div class="cert-preview">
      <div class="cert-watermark">LEARNFORGE</div>
      <div style="font-size:1.8rem;margin-bottom:3px;">🔥</div>
      <div style="font-size:.65rem;letter-spacing:.18em;color:#94a3b8;text-transform:uppercase;">LearnForge</div>
      <div style="font-size:.6rem;letter-spacing:.1em;color:#4b6080;text-transform:uppercase;margin-bottom:4px;">Excellence in Professional Development</div>
      <div class="cert-divider"></div>
      <div style="font-size:1.3rem;font-weight:800;color:#f1f5f9;font-family:'Outfit',sans-serif;text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px;">Certificate of Completion</div>
      <div style="font-size:.78rem;color:#94a3b8;">This is to certify that</div>
      <div style="font-size:1.7rem;font-weight:800;color:#10b981;margin:7px 0;font-family:'Outfit',sans-serif;">Your Name Here</div>
      <div style="font-size:.78rem;color:#94a3b8;">has successfully completed</div>
      <div style="font-size:1rem;font-weight:800;color:#06b6d4;margin:5px 0;font-family:'Outfit',sans-serif;" id="certCourseName">Course Title</div>
      <div style="font-size:.72rem;color:#4b6080;margin-bottom:4px;">Instructor: <span id="certInstructor" style="color:#94a3b8;"></span></div>
      <div class="cert-divider"></div>
      <div style="display:flex;justify-content:space-around;margin-top:12px;">
        <div style="text-align:center;"><div style="font-size:.6rem;color:#4b6080;text-transform:uppercase;letter-spacing:.08em;margin-bottom:3px;">Issued By</div><div style="font-weight:700;font-size:.82rem;color:#94a3b8;">LearnForge</div></div>
        <div style="text-align:center;"><div style="font-size:.6rem;color:#4b6080;text-transform:uppercase;letter-spacing:.08em;margin-bottom:3px;">Date</div><div style="font-weight:700;font-size:.82rem;color:#94a3b8;" id="certDate"></div></div>
        <div style="text-align:center;"><div style="font-size:.6rem;color:#4b6080;text-transform:uppercase;letter-spacing:.08em;margin-bottom:3px;">Cert No.</div><div style="font-weight:700;font-size:.82rem;color:#94a3b8;">LF-XXXX-XXXX</div></div>
      </div>
      <div style="font-size:.68rem;color:#3d4f6a;margin-top:14px;font-style:italic;">* Sample preview. Your certificate is issued upon 100% completion.</div>
    </div>
  </div>
</div>

<script src="../assets/app.js"></script>
<script>
function showCert(course, instructor) {
  document.getElementById('certCourseName').textContent = course;
  document.getElementById('certInstructor').textContent = instructor || 'LearnForge Expert';
  document.getElementById('certDate').textContent = new Date().toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'});
  document.getElementById('certModal').classList.add('open');
}
function closeCert() { document.getElementById('certModal').classList.remove('open'); }
document.addEventListener('keydown', e => { if(e.key==='Escape') closeCert(); });
</script>
</body>
</html>