<?php
session_start();
include '../db.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) { header("Location: list.php"); exit(); }

$id   = (int)$_GET['id'];
$stmt = $conn->prepare("
    SELECT c.*, u.name AS instructor_name, u.email AS instructor_email, u.id AS instructor_id
    FROM courses c LEFT JOIN users u ON c.instructor_id = u.id WHERE c.id = ?
");
$stmt->bind_param("i", $id); $stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
if (!$course) { header("Location: list.php"); exit(); }

$enrolled = false; $progress = 0; $completed = false; $cert_no = null;

if (isset($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $chk = $conn->prepare("SELECT id FROM enrollments WHERE user_id=? AND course_id=?");
    $chk->bind_param("ii", $uid, $id); $chk->execute();
    $enrolled = $chk->get_result()->num_rows > 0;

    if ($enrolled) {
        $pr = $conn->prepare("SELECT progress, completed FROM course_progress WHERE user_id=? AND course_id=?");
        $pr->bind_param("ii", $uid, $id); $pr->execute();
        $prow      = $pr->get_result()->fetch_assoc();
        $progress  = $prow ? (int)$prow['progress']  : 0;
        $completed = $prow ? (bool)$prow['completed'] : false;

        $cr = $conn->prepare("SELECT cert_number FROM certificates WHERE user_id=? AND course_id=?");
        $cr->bind_param("ii", $uid, $id); $cr->execute();
        $crow   = $cr->get_result()->fetch_assoc();
        $cert_no = $crow ? $crow['cert_number'] : null;
    }
}

$enr_count = $conn->query("SELECT COUNT(*) AS c FROM enrollments WHERE course_id=$id")->fetch_assoc()['c'];
$isPaid    = !empty($course['is_paid']) && $course['is_paid'] == 1;

function getCourseIcon($title) {
    $t=strtolower($title);
    if(str_contains($t,'react'))   return['🔵','#61DAFB'];
    if(str_contains($t,'python'))  return['🐍','#3776AB'];
    if(str_contains($t,'java')&&!str_contains($t,'script')) return['☕','#ED8B00'];
    if(str_contains($t,'web')||str_contains($t,'full'))     return['🌐','#10b981'];
    if(str_contains($t,'css'))     return['🎨','#264de4'];
    if(str_contains($t,'sql')||str_contains($t,'database')) return['🗄️','#00758F'];
    if(str_contains($t,'data'))    return['📊','#FF6B35'];
    if(str_contains($t,'machine')) return['🤖','#6366f1'];
    if(str_contains($t,'cloud')||str_contains($t,'aws'))    return['☁️','#FF9900'];
    if(str_contains($t,'devops'))  return['⚙️','#2496ED'];
    if(str_contains($t,'android')) return['📱','#3DDC84'];
    if(str_contains($t,'cyber')||str_contains($t,'security'))return['🛡️','#e74c3c'];
    if(str_contains($t,'ui')||str_contains($t,'ux')||str_contains($t,'design'))return['🎭','#F24E1E'];
    if(str_contains($t,'c++'))     return['⚡','#00599C'];
    return['📚','#10b981'];
}
[$icon,$iconColor] = getCourseIcon($course['title']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($course['title']) ?> — LearnForge | <?= htmlspecialchars($course['instructor_name']??'Expert Instructor') ?></title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.detail-page{padding-top:64px;min-height:100vh;}
.detail-banner{height:200px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;border-bottom:1px solid var(--border);}
.detail-banner::before{content:'';position:absolute;inset:0;background:linear-gradient(135deg,<?= $iconColor ?>22,<?= $iconColor ?>06,var(--bg) 70%);}
.banner-emoji{font-size:4.5rem;position:relative;z-index:2;animation:floatIcon 3s ease-in-out infinite;}
.banner-img{width:90px;height:90px;object-fit:contain;border-radius:18px;position:relative;z-index:2;filter:drop-shadow(0 8px 24px rgba(0,0,0,.4));animation:floatIcon 3s ease-in-out infinite;}
@keyframes floatIcon{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
.detail-wrap{max-width:900px;margin:0 auto;padding:36px 24px 60px;}
.detail-grid{display:grid;grid-template-columns:1fr 290px;gap:22px;align-items:flex-start;}
.info-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;padding:28px 32px;margin-bottom:18px;animation:fadeUp .5s ease both;}
.info-card h1{font-size:1.6rem;margin-bottom:10px;}
.info-card .desc{color:var(--sub);font-size:.92rem;line-height:1.7;margin-bottom:20px;}
.info-pills{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;}
.pill{display:inline-flex;align-items:center;gap:6px;background:var(--bg-input);border:1px solid var(--border);border-radius:24px;padding:6px 14px;font-size:.8rem;color:var(--sub);font-weight:600;}
.pill.green{border-color:rgba(16,185,129,.3);color:var(--green);}
.pill.gold{border-color:rgba(243,156,18,.3);color:#f39c12;}
.learn-box{background:var(--bg-input);border:1px solid var(--border);border-radius:10px;padding:20px 22px;margin-bottom:18px;}
.learn-box h3{font-size:.88rem;font-weight:700;margin-bottom:12px;}
.learn-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
.learn-item{font-size:.82rem;color:var(--sub);display:flex;gap:7px;}
.learn-item::before{content:'✓';color:var(--green);font-weight:700;flex-shrink:0;}
.ins-box{display:flex;align-items:center;gap:14px;background:var(--bg-input);border:1px solid var(--border);border-radius:10px;padding:16px 20px;}
.ins-av{width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,<?= $iconColor ?>,<?= $iconColor ?>88);display:flex;align-items:center;justify-content:center;font-size:1.3rem;font-weight:800;color:#fff;flex-shrink:0;}

/* ENROLL BOX */
.enroll-box{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;padding:24px;position:sticky;top:80px;animation:fadeUp .5s .1s ease both;}
.estate{display:flex;gap:12px;margin-bottom:18px;}
.estat{text-align:center;flex:1;}
.estat strong{display:block;font-size:1.4rem;font-weight:800;color:var(--green);font-family:'Outfit',sans-serif;}
.estat span{font-size:.68rem;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;}
.estat-sep{width:1px;background:var(--border);}
.price-display{text-align:center;margin-bottom:16px;}
.price-big{font-size:1.8rem;font-weight:800;color:#f39c12;font-family:'Outfit',sans-serif;}
.price-free-big{font-size:1.4rem;font-weight:800;color:var(--green);font-family:'Outfit',sans-serif;}

/* PROGRESS (read-only for students) */
.progress-view{margin-top:14px;}
.prog-label{display:flex;justify-content:space-between;font-size:.8rem;color:var(--sub);margin-bottom:6px;}
.prog-bar{height:10px;background:var(--bg-input);border-radius:5px;overflow:hidden;margin-bottom:10px;}
.prog-fill{height:100%;border-radius:5px;background:linear-gradient(90deg,var(--green),var(--cyan));transition:width .8s ease;}
.prog-info{font-size:.75rem;color:var(--muted);text-align:center;padding:8px;background:var(--bg-input);border-radius:7px;border:1px solid var(--border);}

/* UNENROLL */
.btn-unenroll{width:100%;margin-top:10px;padding:9px;background:rgba(248,113,113,.08);border:1px solid rgba(248,113,113,.25);color:#f87171;border-radius:8px;font-family:'Outfit',sans-serif;font-weight:600;font-size:.82rem;cursor:pointer;transition:background .2s;}
.btn-unenroll:hover{background:rgba(248,113,113,.15);}

/* CERT */
.cert-btn-real{width:100%;margin-top:10px;padding:11px;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border:none;border-radius:9px;font-family:'Outfit',sans-serif;font-weight:700;font-size:.9rem;cursor:pointer;transition:opacity .2s;display:flex;align-items:center;justify-content:center;gap:7px;text-decoration:none;}
.cert-btn-real:hover{opacity:.88;}
.cert-locked{width:100%;margin-top:10px;padding:10px;background:var(--bg-input);border:1px dashed var(--border);color:var(--muted);border-radius:8px;font-size:.8rem;text-align:center;}

/* MODAL */
.modal-overlay{display:none;position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.75);backdrop-filter:blur(6px);align-items:center;justify-content:center;padding:20px;}
.modal-overlay.open{display:flex;animation:fi .2s ease;}
@keyframes fi{from{opacity:0}to{opacity:1}}
.modal-box{background:#0d1421;border:1px solid #1f2d45;border-radius:16px;padding:28px;max-width:500px;width:100%;position:relative;animation:su .3s ease;}
@keyframes su{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
.modal-close{position:absolute;top:14px;right:16px;background:none;border:none;color:#64748b;font-size:1.3rem;cursor:pointer;}

@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:680px){.detail-grid{grid-template-columns:1fr}.learn-grid{grid-template-columns:1fr}.info-card{padding:20px}}
</style>
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <div class="nav-right">
    <a href="list.php" class="nav-link">← Courses</a>
    <?php if(isset($_SESSION['user'])): ?>
      <a href="../dashboard/dashboard.php" class="nav-link">Dashboard</a>
      <a href="../auth/logout.php" class="nav-link nav-cta">Logout</a>
    <?php else: ?>
      <a href="../auth/register.php" class="nav-cta">Join Free →</a>
    <?php endif; ?>
  </div>
</nav>

<div class="detail-page">
  <div class="detail-banner">
    <?php if(!empty($course['image'])): ?>
      <img class="banner-img" src="<?= htmlspecialchars($course['image']) ?>" alt="" onerror="this.style.display='none';document.getElementById('fb').style.display='block'">
      <span id="fb" class="banner-emoji" style="display:none;"><?= $icon ?></span>
    <?php else: ?>
      <span class="banner-emoji"><?= $icon ?></span>
    <?php endif; ?>
  </div>

  <div class="detail-wrap">
    <div class="detail-grid">
      <!-- LEFT -->
      <div>
        <div class="info-card">
          <h1><?= htmlspecialchars($course['title']) ?></h1>
          <p class="desc"><?= htmlspecialchars($course['description']) ?></p>
          <div class="info-pills">
            <div class="pill">⏱ <?= htmlspecialchars($course['duration']??'3 Months') ?></div>
            <div class="pill">🎓 <?= htmlspecialchars($course['level']??'Beginner') ?></div>
            <div class="pill green">🪑 <?= (int)$course['slots'] ?> slots</div>
            <div class="pill">👥 <?= $enr_count ?> enrolled</div>
            <div class="pill">🏆 Certificate</div>
            <?php if($isPaid): ?><div class="pill gold">💎 Paid Course</div>
            <?php else: ?><div class="pill green">✅ Free Course</div><?php endif; ?>
          </div>
          <div class="learn-box">
            <h3>📌 What you will learn</h3>
            <div class="learn-grid">
              <?php foreach(['Real-world project experience','Industry-standard best practices','Hands-on coding exercises','Problem-solving techniques','Portfolio-ready projects','Interview preparation'] as $l): ?>
              <div class="learn-item"><?= $l ?></div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php if(!empty($course['instructor_name'])): ?>
          <div class="ins-box">
            <div class="ins-av"><?= strtoupper(substr($course['instructor_name'],0,1)) ?></div>
            <div>
              <div style="font-size:.68rem;color:var(--muted);text-transform:uppercase;letter-spacing:.08em;">Your Instructor</div>
              <div style="font-size:.95rem;font-weight:700;"><?= htmlspecialchars($course['instructor_name']) ?></div>
              <div style="font-size:.75rem;color:var(--sub);"><?= htmlspecialchars($course['instructor_email']??'') ?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- RIGHT -->
      <div>
        <div class="enroll-box">
          <?php if($isPaid): ?>
            <div class="price-display"><div class="price-big">₹<?= number_format($course['price'],0) ?></div><div style="font-size:.72rem;color:var(--muted);margin-top:3px;">One-time payment</div></div>
          <?php else: ?>
            <div class="price-display"><div class="price-free-big">Free 🎉</div></div>
          <?php endif; ?>

          <div class="estate">
            <div class="estat"><strong><?= (int)$course['slots'] ?></strong><span>Slots</span></div>
            <div class="estat-sep"></div>
            <div class="estat"><strong><?= $enr_count ?></strong><span>Students</span></div>
            <div class="estat-sep"></div>
            <div class="estat"><strong>3M</strong><span>Duration</span></div>
          </div>

          <?php if(isset($_SESSION['user_id'])): ?>
            <?php if($enrolled): ?>
              <!-- READ-ONLY PROGRESS FOR STUDENTS -->
              <div class="progress-view">
                <div class="prog-label">
                  <span>📈 Your Progress</span>
                  <span style="color:<?= $completed?'var(--green)':'var(--sub)' ?>;font-weight:700;"><?= $progress ?>%<?= $completed?' ✓':'' ?></span>
                </div>
                <div class="prog-bar"><div class="prog-fill" style="width:<?= $progress ?>%;"></div></div>
                <div class="prog-info">
                  <?php if($completed): ?>
                    🎉 You have completed this course!
                  <?php elseif($progress === 0): ?>
                    ⏳ Your instructor will update your progress.
                  <?php else: ?>
                    📖 Keep going! Your instructor is tracking your progress.
                  <?php endif; ?>
                </div>

                <?php if($completed && $cert_no): ?>
                  <a href="../certificate/download.php?course_id=<?= $id ?>" class="cert-btn-real">🏆 View & Download Certificate</a>
                <?php elseif($completed && !$cert_no): ?>
                  <div class="cert-locked">🔄 Certificate being generated...</div>
                <?php else: ?>
                  <div class="cert-locked">🔒 Complete the course to unlock certificate</div>
                <?php endif; ?>

                <!-- UNENROLL BUTTON -->
                <button class="btn-unenroll" onclick="document.getElementById('unenrollModal').classList.add('open')">
                  🚪 Unenroll from this course
                </button>
              </div>

            <?php elseif($course['slots'] <= 0): ?>
              <div class="alert alert-error">❌ Fully booked.</div>
            <?php else: ?>
              <?php if($isPaid): ?>
              <div style="background:rgba(243,156,18,.08);border:1px solid rgba(243,156,18,.2);border-radius:8px;padding:10px;font-size:.82rem;color:#b99014;margin-bottom:12px;">
                💳 This is a paid course.
              </div>
              <a href="../payment/checkout.php?course_id=<?= (int)$course['id'] ?>" style="display:block;text-align:center;padding:13px;border-radius:9px;background:linear-gradient(135deg,#f39c12,#e67e22);color:#fff;font-weight:800;text-decoration:none;">
                💳 Pay & Enroll — ₹<?= number_format($course['price'],0) ?>
              </a>
              <?php else: ?>
              <form method="POST" action="enroll.php">
                <input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>">
                <button type="submit" style="width:100%;padding:13px;border:none;border-radius:9px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;font-family:'Outfit',sans-serif;font-weight:800;font-size:.97rem;cursor:pointer;">✅ Enroll Now — Free</button>
              </form>
              <?php endif; ?>
            <?php endif; ?>
          <?php else: ?>
            <p style="color:var(--sub);font-size:.87rem;margin-bottom:14px;">Sign in to enroll.</p>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <a href="../auth/register.php" style="display:block;text-align:center;padding:12px;border-radius:9px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;font-weight:700;text-decoration:none;">Create Free Account</a>
              <a href="../auth/login.php" style="display:block;text-align:center;padding:11px;border-radius:9px;background:transparent;color:var(--text);border:1px solid var(--border);font-weight:600;text-decoration:none;">Sign In</a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- UNENROLL CONFIRMATION MODAL -->
<div class="modal-overlay" id="unenrollModal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal-box">
    <button class="modal-close" onclick="document.getElementById('unenrollModal').classList.remove('open')">✕</button>
    <div style="text-align:center;padding:10px 0;">
      <div style="font-size:2.5rem;margin-bottom:14px;">🚪</div>
      <h3 style="font-size:1.1rem;margin-bottom:8px;">Unenroll from this course?</h3>
      <p style="color:var(--sub);font-size:.87rem;margin-bottom:22px;line-height:1.6;">
        You will lose your progress and enrollment in<br>
        <strong style="color:var(--text);"><?= htmlspecialchars($course['title']) ?></strong>.<br>
        You can re-enroll anytime if slots are available.
      </p>
      <form method="POST" action="unenroll.php">
        <input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>">
        <div style="display:flex;gap:10px;justify-content:center;">
          <button type="submit" style="padding:10px 24px;background:linear-gradient(135deg,#e74c3c,#c0392b);color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer;">Yes, Unenroll</button>
          <button type="button" onclick="document.getElementById('unenrollModal').classList.remove('open')" style="padding:10px 20px;background:var(--bg-input);color:var(--text);border:1px solid var(--border);border-radius:8px;font-weight:600;cursor:pointer;">Cancel</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="../assets/app.js"></script>
</body>
</html>