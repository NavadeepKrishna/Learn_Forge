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
$quiz_best_score = null; $quiz_passed = false;

if (isset($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $chk = $conn->prepare("SELECT id FROM enrollments WHERE user_id=? AND course_id=?");
    $chk->bind_param("ii",$uid,$id); $chk->execute();
    $enrolled = $chk->get_result()->num_rows > 0;
    if ($enrolled) {
        $pr = $conn->prepare("SELECT progress,completed FROM course_progress WHERE user_id=? AND course_id=?");
        $pr->bind_param("ii",$uid,$id); $pr->execute();
        $prow = $pr->get_result()->fetch_assoc();
        $progress  = $prow ? (int)$prow['progress']  : 0;
        $completed = $prow ? (bool)$prow['completed'] : false;
        $cr = $conn->prepare("SELECT cert_number FROM certificates WHERE user_id=? AND course_id=?");
        $cr->bind_param("ii",$uid,$id); $cr->execute();
        $crow = $cr->get_result()->fetch_assoc();
        $cert_no = $crow ? $crow['cert_number'] : null;
        // Safe quiz best attempt fetch (only if table exists)
        $tbl_check = $conn->query("SHOW TABLES LIKE 'quiz_attempts'");
        if ($tbl_check && $tbl_check->num_rows > 0) {
            $qr = $conn->prepare("SELECT MAX(score) AS best, MAX(total) AS total, MAX(percentage) AS pct FROM quiz_attempts WHERE user_id=? AND course_id=?");
            if ($qr) {
                $qr->bind_param("ii",$uid,$id); $qr->execute();
                $qrow = $qr->get_result()->fetch_assoc();
                if ($qrow && $qrow['best'] !== null) {
                    $quiz_best_score = (int)$qrow['best'];
                    $quiz_passed     = ($qrow['pct'] ?? 0) >= 60;
                }
            }
        }
    }
}

// Helper: safely check if a table exists before querying it
function tableExists($conn, $name) {
    $r = $conn->query("SHOW TABLES LIKE '$name'");
    return $r && $r->num_rows > 0;
}

$quiz_result = null;
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['submit_quiz']) && $enrolled && isset($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    if (tableExists($conn,'quiz_questions') && tableExists($conn,'quiz_attempts')) {
        $qs    = $conn->query("SELECT * FROM quiz_questions WHERE course_id=$id ORDER BY id");
        $total = $qs ? $qs->num_rows : 0;
        $score = 0; $results = [];
        if ($qs) while ($q = $qs->fetch_assoc()) {
            $ans = strtoupper(trim($_POST['q_'.$q['id']] ?? ''));
            $ok  = ($ans === strtoupper($q['correct_answer']));
            if ($ok) $score++;
            $results[] = ['question'=>$q['question'],'your'=>$ans,'correct'=>$q['correct_answer'],'ok'=>$ok,
                          'a'=>$q['option_a'],'b'=>$q['option_b'],'c'=>$q['option_c'],'d'=>$q['option_d']];
        }
        $pct = $total > 0 ? round($score / $total * 100, 2) : 0;
        $passed = $pct >= 60;
        $ins = $conn->prepare("INSERT INTO quiz_attempts (user_id,course_id,score,total,percentage) VALUES (?,?,?,?,?)");
        if ($ins) { $ins->bind_param("iiiid",$uid,$id,$score,$total,$pct); $ins->execute(); }
        $quiz_result = ['score'=>$score,'total'=>$total,'passed'=>$passed,'pct'=>$pct,'results'=>$results];
        $quiz_best_score = $score; $quiz_passed = $passed;
    }
}

$enr_count = $conn->query("SELECT COUNT(*) AS c FROM enrollments WHERE course_id=$id")->fetch_assoc()['c'];
$isPaid    = !empty($course['is_paid']) && $course['is_paid']==1;

// Safe fetch — returns empty array if table doesn't exist
$topics        = tableExists($conn,'course_topics')        ? $conn->query("SELECT * FROM course_topics WHERE course_id=$id ORDER BY sort_order,week_number,id")->fetch_all(MYSQLI_ASSOC) : [];
$resources     = tableExists($conn,'course_resources')     ? $conn->query("SELECT * FROM course_resources WHERE course_id=$id ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
$announcements = tableExists($conn,'course_announcements') ? $conn->query("SELECT * FROM course_announcements WHERE course_id=$id ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC) : [];
$quiz_qs_raw   = (tableExists($conn,'quiz_questions'))     ? $conn->query("SELECT * FROM quiz_questions WHERE course_id=$id ORDER BY id")->fetch_all(MYSQLI_ASSOC) : [];
$quiz_count    = count($quiz_qs_raw);

$related_courses = [];
$rel = $conn->prepare("SELECT c.id,c.title,c.image,c.is_paid,c.price,u.name AS instructor_name FROM courses c LEFT JOIN users u ON c.instructor_id=u.id WHERE c.id!=? ORDER BY RAND() LIMIT 3");
if ($rel) { $rel->bind_param("i",$id); $rel->execute(); $related_courses = $rel->get_result()->fetch_all(MYSQLI_ASSOC); }

function getCourseIcon($t){$t=strtolower($t);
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
    return['📚','#10b981'];}
[$icon,$iconColor]=getCourseIcon($course['title']);
$resIcons=['pdf'=>'📄','link'=>'🔗','doc'=>'📝','video'=>'🎥','code'=>'💻'];
$instName=htmlspecialchars($course['instructor_name']??'LearnForge Expert');
$certNum=$cert_no??'LF-XXXX-XXXX';
$certDate=date('d M Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($course['title']) ?> — LearnForge | <?= $instName ?></title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,400;0,700;0,900;1,400&display=swap" rel="stylesheet">
<style>
.detail-page{padding-top:64px;min-height:100vh;}
.detail-banner{height:190px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;border-bottom:1px solid var(--border);}
.detail-banner::before{content:'';position:absolute;inset:0;background:linear-gradient(135deg,<?= $iconColor ?>22,<?= $iconColor ?>06,var(--bg) 70%);}
.banner-emoji{font-size:4.2rem;position:relative;z-index:2;animation:floatIcon 3s ease-in-out infinite;}
.banner-img{width:88px;height:88px;object-fit:contain;border-radius:18px;position:relative;z-index:2;filter:drop-shadow(0 8px 24px rgba(0,0,0,.4));animation:floatIcon 3s ease-in-out infinite;}
@keyframes floatIcon{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
.detail-wrap{max-width:1050px;margin:0 auto;padding:32px 24px 60px;}
.detail-grid{display:grid;grid-template-columns:1fr 280px;gap:20px;align-items:flex-start;}
.content-tabs{display:flex;gap:2px;border-bottom:1px solid var(--border);flex-wrap:wrap;}
.ctab{padding:11px 16px;font-family:'Outfit',sans-serif;font-size:.82rem;font-weight:600;color:var(--sub);background:none;border:none;border-bottom:2px solid transparent;cursor:pointer;transition:color .2s,border-color .2s;display:flex;align-items:center;gap:5px;margin-bottom:-1px;white-space:nowrap;}
.ctab:hover{color:var(--text);}
.ctab.active{color:var(--text);border-bottom-color:var(--green);}
.ctab-badge{background:var(--green);color:#fff;padding:1px 6px;border-radius:8px;font-size:.63rem;font-weight:700;}
.ctab-pane{display:none;padding:20px 0;}
.ctab-pane.active{display:block;}
.info-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;padding:22px 26px;margin-bottom:14px;animation:fadeUp .5s ease both;}
.info-card h1{font-size:1.45rem;margin-bottom:8px;}
.desc{color:var(--sub);font-size:.9rem;line-height:1.7;margin-bottom:16px;}
.info-pills{display:flex;gap:7px;flex-wrap:wrap;}
.pill{display:inline-flex;align-items:center;gap:5px;background:var(--bg-input);border:1px solid var(--border);border-radius:24px;padding:5px 12px;font-size:.76rem;color:var(--sub);font-weight:600;}
.pill.green{border-color:rgba(16,185,129,.3);color:var(--green);}
.pill.gold{border-color:rgba(243,156,18,.3);color:#f39c12;}
.week-card{background:var(--bg-card);border:1px solid var(--border);border-radius:9px;margin-bottom:7px;overflow:hidden;transition:border-color .2s;}
.week-card:hover{border-color:rgba(16,185,129,.3);}
.week-header{display:flex;align-items:center;gap:11px;padding:12px 16px;cursor:pointer;user-select:none;}
.week-badge{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--green),var(--cyan));display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:800;color:#fff;flex-shrink:0;}
.week-title{font-size:.9rem;font-weight:700;flex:1;}
.week-arrow{font-size:.7rem;color:var(--muted);transition:transform .2s;}
.week-body{display:none;padding:0 16px 12px 59px;font-size:.83rem;color:var(--sub);line-height:1.6;border-top:1px solid var(--border);}
.week-body.open{display:block;padding-top:10px;}
.week-arrow.open{transform:rotate(90deg);}
.resource-item{display:flex;align-items:center;gap:11px;padding:11px 14px;background:var(--bg-card);border:1px solid var(--border);border-radius:9px;margin-bottom:7px;transition:border-color .2s,transform .2s;text-decoration:none;}
.resource-item:hover{border-color:rgba(16,185,129,.3);transform:translateX(3px);}
.resource-icon{width:34px;height:34px;border-radius:8px;background:rgba(16,185,129,.1);display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0;}
.resource-title{font-size:.86rem;font-weight:600;color:var(--text);}
.resource-type{font-size:.68rem;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;}
.ann-card{background:var(--bg-card);border:1px solid var(--border);border-radius:9px;padding:14px 16px;margin-bottom:9px;border-left:3px solid var(--green);}
.ann-title{font-size:.9rem;font-weight:700;margin-bottom:4px;}
.ann-msg{font-size:.82rem;color:var(--sub);line-height:1.6;margin-bottom:6px;}
.ann-date{font-size:.7rem;color:var(--muted);}
.quiz-card{background:var(--bg-card);border:1px solid var(--border);border-radius:9px;padding:18px;margin-bottom:10px;}
.quiz-q{font-size:.88rem;font-weight:600;margin-bottom:11px;}
.quiz-opts{display:flex;flex-direction:column;gap:6px;}
.quiz-opt{display:flex;align-items:center;gap:9px;padding:8px 12px;background:var(--bg-input);border:1.5px solid var(--border);border-radius:8px;cursor:pointer;transition:border-color .2s;font-size:.83rem;color:var(--sub);}
.quiz-opt:hover{border-color:var(--cyan);color:var(--text);}
.quiz-opt.correct-opt{border-color:var(--green);background:rgba(16,185,129,.08);color:var(--green);}
.quiz-opt.wrong-opt{border-color:#f87171;background:rgba(248,113,113,.06);color:#f87171;}
.quiz-opt.my-answer{font-weight:700;}
.quiz-score-box{border:2px solid;border-radius:11px;padding:20px;text-align:center;margin-bottom:18px;}
.quiz-score-box.passed{border-color:rgba(16,185,129,.4);background:rgba(16,185,129,.06);}
.quiz-score-box.failed{border-color:rgba(248,113,113,.4);background:rgba(248,113,113,.06);}
.quiz-score-num{font-size:2.5rem;font-weight:800;font-family:'Outfit',sans-serif;}
.quiz-score-num.green{color:var(--green);}
.quiz-score-num.red{color:#f87171;}
.related-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;}
.rel-card{background:var(--bg-card);border:1px solid var(--border);border-radius:10px;overflow:hidden;cursor:pointer;transition:transform .2s,border-color .2s;text-decoration:none;display:block;}
.rel-card:hover{transform:translateY(-3px);border-color:rgba(16,185,129,.35);}
.rel-thumb{height:70px;display:flex;align-items:center;justify-content:center;font-size:1.8rem;border-bottom:1px solid var(--border);}
.rel-body{padding:9px 11px;}
.rel-title{font-size:.79rem;font-weight:700;margin-bottom:3px;line-height:1.3;color:var(--text);}
.enroll-box{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;padding:20px;position:sticky;top:80px;animation:fadeUp .5s .1s ease both;}
.estate{display:flex;gap:10px;margin-bottom:14px;}
.estat{text-align:center;flex:1;}
.estat strong{display:block;font-size:1.25rem;font-weight:800;color:var(--green);font-family:'Outfit',sans-serif;}
.estat span{font-size:.63rem;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;}
.estat-sep{width:1px;background:var(--border);}
.prog-label{display:flex;justify-content:space-between;font-size:.77rem;color:var(--sub);margin-bottom:5px;}
.prog-bar{height:8px;background:var(--bg-input);border-radius:4px;overflow:hidden;margin-bottom:9px;}
.prog-fill{height:100%;border-radius:4px;background:linear-gradient(90deg,var(--green),var(--cyan));transition:width .8s ease;}
.prog-info{font-size:.73rem;color:var(--muted);text-align:center;padding:7px;background:var(--bg-input);border-radius:7px;border:1px solid var(--border);margin-bottom:8px;}
.cert-btn-real{width:100%;padding:10px;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border:none;border-radius:8px;font-weight:700;font-size:.86rem;cursor:pointer;margin-top:5px;display:flex;align-items:center;justify-content:center;gap:6px;text-decoration:none;}
.cert-btn-real:hover{opacity:.88;}
.cert-locked{text-align:center;padding:7px;font-size:.73rem;color:var(--muted);border:1px dashed var(--border);border-radius:8px;margin-top:5px;}
.btn-unenroll{width:100%;margin-top:7px;padding:7px;background:rgba(248,113,113,.08);border:1px solid rgba(248,113,113,.25);color:#f87171;border-radius:8px;font-family:'Outfit',sans-serif;font-weight:600;font-size:.79rem;cursor:pointer;}
.btn-unenroll:hover{background:rgba(248,113,113,.15);}
.ins-box{display:flex;align-items:center;gap:11px;background:var(--bg-input);border:1px solid var(--border);border-radius:9px;padding:12px 16px;margin-top:12px;}
.ins-av{width:42px;height:42px;border-radius:50%;background:linear-gradient(135deg,<?= $iconColor ?>,<?= $iconColor ?>88);display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:800;color:#fff;flex-shrink:0;}

/* CERT PREVIEW MODAL */
.modal-overlay{display:none;position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.8);backdrop-filter:blur(8px);align-items:center;justify-content:center;padding:14px;}
.modal-overlay.open{display:flex;animation:fi .2s ease;}
@keyframes fi{from{opacity:0}to{opacity:1}}
.modal-box{background:#0d1421;border:1px solid #1f2d45;border-radius:16px;padding:22px;max-width:680px;width:100%;position:relative;animation:su .3s ease;max-height:92vh;overflow-y:auto;}
@keyframes su{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
.modal-close{position:absolute;top:11px;right:13px;background:none;border:none;color:#64748b;font-size:1.1rem;cursor:pointer;}

/* CERT INSIDE MODAL */
.cpw{background:#fff;border-radius:9px;padding:28px 24px;margin-bottom:14px;position:relative;overflow:hidden;border:2px solid #0f766e;}
.cpw::before{content:'';position:absolute;top:5px;left:5px;right:5px;bottom:5px;border:1px solid rgba(15,118,110,.22);border-radius:5px;pointer-events:none;}
.clb{position:absolute;top:0;left:0;bottom:0;width:9px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}
.crb{position:absolute;top:0;right:0;bottom:0;width:9px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}
.cwm{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-28deg);font-size:4rem;font-weight:900;color:rgba(15,118,110,.04);white-space:nowrap;pointer-events:none;font-family:'Playfair Display',serif;}
.ci{position:relative;z-index:2;text-align:center;}
.clr{display:flex;align-items:center;justify-content:center;gap:9px;margin-bottom:3px;}
.clb2{width:36px;height:36px;background:linear-gradient(135deg,#0f766e,#0891b2);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:1rem;}
.con{font-family:'Playfair Display',serif;font-size:1rem;font-weight:700;color:#0f766e;}
.ctag{font-size:.52rem;color:#6b7280;letter-spacing:.12em;text-transform:uppercase;}
.cdiv{display:flex;align-items:center;gap:7px;margin:8px 0;}
.cdl{flex:1;height:1px;background:linear-gradient(90deg,transparent,#0f766e);}
.cdr{flex:1;height:1px;background:linear-gradient(90deg,#0f766e,transparent);}
.cdd{width:6px;height:6px;background:#0f766e;transform:rotate(45deg);flex-shrink:0;}
.cmt{font-family:'Playfair Display',serif;font-size:1.2rem;font-weight:900;color:#111827;text-transform:uppercase;letter-spacing:.05em;margin-bottom:7px;}
.csn{font-family:'Playfair Display',serif;font-size:1.8rem;font-weight:700;color:#0f766e;margin:4px 0 8px;}
.cct{font-size:.9rem;font-weight:800;color:#1e40af;margin-bottom:2px;font-family:'Outfit',sans-serif;}
.csi{font-size:.62rem;color:#6b7280;margin-bottom:2px;}
.cil{font-size:.7rem;color:#374151;margin-bottom:6px;}
.cil span{font-weight:700;color:#0f766e;}
.cfr{display:flex;justify-content:space-between;align-items:flex-end;border-top:1px solid rgba(15,118,110,.2);padding-top:8px;margin-top:3px;}
.cfl{font-size:.52rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.07em;margin-bottom:2px;}
.cfv{font-size:.7rem;font-weight:700;color:#374151;}
.cseal{width:44px;height:44px;border-radius:50%;background:linear-gradient(135deg,#0f766e,#0891b2);display:flex;align-items:center;justify-content:center;font-size:1.1rem;margin:0 auto 2px;}
.csigl{width:85px;height:1px;background:#374151;margin:0 auto 2px;}

.cert-modal-actions{display:flex;gap:9px;}
.cert-modal-actions a,.cert-modal-actions button{flex:1;padding:10px;border-radius:8px;font-family:'Outfit',sans-serif;font-weight:700;font-size:.85rem;text-align:center;cursor:pointer;border:none;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px;transition:opacity .2s;}
.cert-modal-actions a:hover,.cert-modal-actions button:hover{opacity:.88;}
.btn-dl{background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;}
.btn-cl{background:var(--bg-input);color:var(--text);border:1px solid var(--border)!important;}

.unenroll-modal{display:none;position:fixed;inset:0;z-index:1001;background:rgba(0,0,0,.75);backdrop-filter:blur(6px);align-items:center;justify-content:center;padding:20px;}
.unenroll-modal.open{display:flex;}
@keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:720px){.detail-grid{grid-template-columns:1fr}.related-grid{grid-template-columns:1fr 1fr}.enroll-box{position:static}}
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
    <?php else: ?><span class="banner-emoji"><?= $icon ?></span><?php endif; ?>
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
            <?php if($isPaid): ?><div class="pill gold">💎 ₹<?= number_format($course['price'],0) ?></div>
            <?php else: ?><div class="pill green">✅ Free</div><?php endif; ?>
            <?php if($quiz_count>0): ?><div class="pill">📝 <?= $quiz_count ?> Quiz Q&A</div><?php endif; ?>
          </div>
          <?php if(!empty($course['instructor_name'])): ?>
          <div class="ins-box">
            <div class="ins-av"><?= strtoupper(substr($course['instructor_name'],0,1)) ?></div>
            <div>
              <div style="font-size:.63rem;color:var(--muted);text-transform:uppercase;letter-spacing:.08em;">Instructor</div>
              <div style="font-size:.9rem;font-weight:700;"><?= htmlspecialchars($course['instructor_name']) ?></div>
              <div style="font-size:.72rem;color:var(--sub);"><?= htmlspecialchars($course['instructor_email']??'') ?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- TABS -->
        <div class="info-card" style="padding:0;">
          <div class="content-tabs" style="padding:0 20px;">
            <!-- Syllabus always visible - shows preview to guests -->
            <button class="ctab active" onclick="switchCTab('syllabus',this)">📋 Syllabus<?php if(count($topics)>0): ?> <span class="ctab-badge"><?= count($topics) ?></span><?php endif; ?></button>
            <!-- Resources only visible to enrolled students -->
            <?php if($enrolled): ?>
            <button class="ctab" onclick="switchCTab('resources',this)">📦 Resources<?php if(count($resources)>0): ?> <span class="ctab-badge"><?= count($resources) ?></span><?php endif; ?></button>
            <?php endif; ?>
            <!-- Announcements visible to enrolled only -->
            <?php if($enrolled): ?>
            <button class="ctab" onclick="switchCTab('announcements',this)">📢 Updates<?php if(count($announcements)>0): ?> <span class="ctab-badge"><?= count($announcements) ?></span><?php endif; ?></button>
            <?php endif; ?>
            <?php if($quiz_count>0&&$enrolled): ?><button class="ctab" id="quiz-tab-btn" onclick="switchCTab('quiz',this)">📝 Quiz <span class="ctab-badge"><?= $quiz_count ?></span></button><?php endif; ?>
          </div>
          <div style="padding:0 20px 20px;">

            <!-- SYLLABUS — visible to all -->
            <div class="ctab-pane active" id="ctab-syllabus">
              <?php if(count($topics)>0): foreach($topics as $t): ?>
              <div class="week-card">
                <div class="week-header" onclick="toggleWeek(this)">
                  <div class="week-badge">W<?= $t['week_number'] ?></div>
                  <div class="week-title"><?= htmlspecialchars($t['title']) ?></div>
                  <span class="week-arrow">▶</span>
                </div>
                <div class="week-body"><?= htmlspecialchars($t['description']) ?></div>
              </div>
              <?php endforeach; else: ?>
              <div style="text-align:center;padding:28px;color:var(--muted);font-size:.86rem;">📋 Curriculum will be updated by the instructor soon.</div>
              <?php endif; ?>
              <?php if(!isset($_SESSION['user_id'])): ?>
              <div style="background:rgba(16,185,129,.06);border:1px solid rgba(16,185,129,.2);border-radius:8px;padding:10px 14px;font-size:.8rem;color:var(--green);margin-top:12px;">
                🔒 <a href="../auth/login.php" style="color:var(--green);font-weight:700;">Sign in</a> or <a href="../auth/register.php" style="color:var(--cyan);font-weight:700;">register free</a> to access resources, announcements and quiz.
              </div>
              <?php endif; ?>
            </div>

            <!-- RESOURCES — enrolled students only -->
            <?php if($enrolled): ?>
            <div class="ctab-pane" id="ctab-resources">
              <?php if(count($resources)>0): ?>
                <?php foreach($resources as $r): $ri=$resIcons[$r['resource_type']]??'🔗'; ?>
                <a href="<?= htmlspecialchars($r['resource_url']) ?>" target="_blank" rel="noopener" class="resource-item">
                  <div class="resource-icon"><?= $ri ?></div>
                  <div><div class="resource-title"><?= htmlspecialchars($r['title']) ?></div><div class="resource-type"><?= strtoupper($r['resource_type']) ?></div></div>
                  <div style="margin-left:auto;font-size:.78rem;color:var(--muted);">↗</div>
                </a>
                <?php endforeach; ?>
              <?php else: ?>
              <div style="text-align:center;padding:28px;color:var(--muted);font-size:.86rem;">
                <div style="font-size:1.8rem;margin-bottom:8px;">📦</div>
                No resources uploaded yet. Your instructor will add materials soon.
              </div>
              <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- ANNOUNCEMENTS — enrolled only -->
            <?php if($enrolled): ?>
            <div class="ctab-pane" id="ctab-announcements">
              <?php if(count($announcements)>0): foreach($announcements as $a): ?>
              <div class="ann-card">
                <div class="ann-title"><?= htmlspecialchars($a['title']) ?></div>
                <div class="ann-msg"><?= nl2br(htmlspecialchars($a['message'])) ?></div>
                <div class="ann-date">📅 <?= date('d M Y',strtotime($a['created_at'])) ?> · <?= htmlspecialchars($course['instructor_name']??'Instructor') ?></div>
              </div>
              <?php endforeach; else: ?><div style="text-align:center;padding:28px;color:var(--muted);font-size:.86rem;">📢 No announcements yet.</div><?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- QUIZ -->
            <?php if($quiz_count>0&&$enrolled): ?>
            <div class="ctab-pane" id="ctab-quiz">
              <?php if($quiz_result): ?>
                <div class="quiz-score-box <?= $quiz_result['passed']?'passed':'failed' ?>">
                  <div style="font-size:1.4rem;margin-bottom:6px;"><?= $quiz_result['passed']?'🎉':'📖' ?></div>
                  <div class="quiz-score-num <?= $quiz_result['passed']?'green':'red' ?>"><?= $quiz_result['score'] ?>/<?= $quiz_result['total'] ?></div>
                  <div style="font-size:.82rem;color:var(--sub);margin-top:5px;"><?= $quiz_result['passed']?'Passed! Well done! ✅':'Keep studying and try again 💪' ?></div>
                  <div style="font-size:.73rem;color:var(--muted);margin-top:3px;"><?= round($quiz_result['score']/max(1,$quiz_result['total'])*100) ?>% correct · 60%+ to pass</div>
                </div>
                <?php foreach($quiz_result['results'] as $qi=>$r): ?>
                <div class="quiz-card">
                  <div class="quiz-q">Q<?= $qi+1 ?>. <?= htmlspecialchars($r['question']) ?></div>
                  <div class="quiz-opts">
                    <?php foreach(['A'=>$r['a'],'B'=>$r['b'],'C'=>$r['c'],'D'=>$r['d']] as $k=>$opt):
                      $isC=$k===strtoupper($r['correct']); $isY=$k===strtoupper($r['your']);
                      $cls=$isC?'correct-opt':($isY&&!$r['ok']?'wrong-opt':''); $cls.=$isY?' my-answer':''; ?>
                    <div class="quiz-opt <?= $cls ?>">
                      <span style="width:20px;height:20px;border-radius:50%;background:rgba(255,255,255,.08);display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700;flex-shrink:0;"><?= $k ?></span>
                      <?= htmlspecialchars($opt) ?>
                      <?php if($isC): ?><span style="margin-left:auto;color:var(--green);">✓</span><?php endif; ?>
                      <?php if($isY&&!$r['ok']): ?><span style="margin-left:auto;color:#f87171;">✗</span><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                  </div>
                </div>
                <?php endforeach; ?>
                <form method="POST"><button type="submit" name="submit_quiz" style="padding:10px 20px;background:var(--grad,linear-gradient(135deg,#10b981,#06b6d4));color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer;margin-top:8px;">🔄 Retake Quiz</button></form>
              <?php else: ?>
                <?php if($quiz_best_score!==null): ?><div style="background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.2);border-radius:8px;padding:9px 13px;font-size:.8rem;color:var(--green);margin-bottom:12px;">✅ Best score: <?= $quiz_best_score ?>/<?= $quiz_count ?> — <?= $quiz_passed?'Passed':'Not yet passed' ?></div><?php endif; ?>
                <div style="background:var(--bg-input);border:1px solid var(--border);border-radius:9px;padding:11px 14px;margin-bottom:14px;font-size:.81rem;color:var(--sub);">📝 <strong style="color:var(--text);"><?= $quiz_count ?> Questions</strong> · Score 60%+ to pass · Retake anytime</div>
                <form method="POST">
                  <?php if(count($quiz_qs_raw)>0): $qi=0; foreach($quiz_qs_raw as $q): $qi++; ?>
                  <div class="quiz-card">
                    <div class="quiz-q">Q<?= $qi ?>. <?= htmlspecialchars($q['question']) ?></div>
                    <div class="quiz-opts">
                      <?php foreach(['A'=>$q['option_a'],'B'=>$q['option_b'],'C'=>$q['option_c'],'D'=>$q['option_d']] as $k=>$opt): ?>
                      <label class="quiz-opt" style="cursor:pointer;">
                        <input type="radio" name="q_<?= $q['id'] ?>" value="<?= $k ?>" required style="flex-shrink:0;accent-color:var(--green);">
                        <span style="width:20px;height:20px;border-radius:50%;background:rgba(255,255,255,.08);display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700;flex-shrink:0;"><?= $k ?></span>
                        <?= htmlspecialchars($opt) ?>
                      </label>
                      <?php endforeach; ?>
                    </div>
                  </div>
                  <?php endforeach; endif; ?>
                  <button type="submit" name="submit_quiz" style="width:100%;padding:11px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;border:none;border-radius:9px;font-family:'Outfit',sans-serif;font-weight:800;font-size:.93rem;cursor:pointer;margin-top:5px;">📤 Submit Quiz</button>
                </form>
              <?php endif; ?>
            </div>
            <?php endif; ?>

          </div>
        </div>

        <!-- RELATED COURSES -->
        <?php if(!empty($related_courses)): ?>
        <div style="margin-top:18px;">
          <div style="font-size:.78rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.1em;margin-bottom:10px;">🔥 You Might Also Like</div>
          <div class="related-grid">
            <?php foreach($related_courses as $rc):[$ri,$rc_c]=getCourseIcon($rc['title']);$rcP=!empty($rc['is_paid'])&&$rc['is_paid']==1; ?>
            <a href="course_detail.php?id=<?= (int)$rc['id'] ?>" class="rel-card">
              <div class="rel-thumb" style="background:linear-gradient(135deg,<?= $rc_c ?>18,<?= $rc_c ?>06);">
                <?php if(!empty($rc['image'])): ?><img src="<?= htmlspecialchars($rc['image']) ?>" style="width:36px;height:36px;object-fit:contain;border-radius:7px;" onerror="this.style.display='none';this.nextSibling.style.display='block'"><span style="display:none;font-size:1.7rem;"><?= $ri ?></span>
                <?php else: ?><span style="font-size:1.7rem;"><?= $ri ?></span><?php endif; ?>
              </div>
              <div class="rel-body">
                <div class="rel-title"><?= htmlspecialchars(mb_substr($rc['title'],0,38)) ?><?= mb_strlen($rc['title'])>38?'…':'' ?></div>
                <div style="font-size:.68rem;color:var(--muted);margin-bottom:2px;"><?= htmlspecialchars($rc['instructor_name']??'') ?></div>
                <div style="font-size:.75rem;font-weight:700;<?= $rcP?'color:#f39c12':'color:var(--green)' ?>;"><?= $rcP?'₹'.number_format($rc['price'],0):'Free' ?></div>
              </div>
            </a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- RIGHT: ENROLL BOX -->
      <div>
        <div class="enroll-box">
          <?php if($isPaid): ?><div style="text-align:center;margin-bottom:12px;"><div style="font-size:1.7rem;font-weight:800;color:#f39c12;font-family:'Outfit',sans-serif;">₹<?= number_format($course['price'],0) ?></div><div style="font-size:.68rem;color:var(--muted);">One-time payment</div></div>
          <?php else: ?><div style="text-align:center;margin-bottom:12px;"><div style="font-size:1.3rem;font-weight:800;color:var(--green);font-family:'Outfit',sans-serif;">Free 🎉</div></div><?php endif; ?>

          <div class="estate">
            <div class="estat"><strong><?= (int)$course['slots'] ?></strong><span>Slots</span></div>
            <div class="estat-sep"></div>
            <div class="estat"><strong><?= $enr_count ?></strong><span>Students</span></div>
            <div class="estat-sep"></div>
            <div class="estat"><strong><?= count($topics) ?></strong><span>Weeks</span></div>
          </div>

          <?php if(isset($_SESSION['user_id'])): ?>
            <?php if($enrolled): ?>
              <div class="prog-label"><span>📈 Progress</span><span style="color:<?= $completed?'var(--green)':'var(--sub)' ?>;font-weight:700;"><?= $progress ?>%<?= $completed?' ✓':'' ?></span></div>
              <div class="prog-bar"><div class="prog-fill" style="width:<?= $progress ?>%;"></div></div>
              <div class="prog-info"><?php if($completed):?>🎉 Course completed!<?php elseif($progress===0):?>⏳ Instructor will update your progress.<?php else:?>📖 Instructor is tracking your progress.<?php endif;?></div>
              <?php if($completed&&$cert_no): ?><button class="cert-btn-real" onclick="openCertPreview()">🏆 View & Download Certificate</button>
              <?php elseif($completed): ?><div class="cert-locked">🔄 Certificate being prepared...</div>
              <?php else: ?><div class="cert-locked">🔒 Certificate unlocks at 100%</div><?php endif; ?>
              <?php if($quiz_count>0): ?><button onclick="switchCTab('quiz',document.getElementById('quiz-tab-btn'))" style="width:100%;margin-top:7px;padding:8px;background:rgba(99,102,241,.12);border:1px solid rgba(99,102,241,.25);color:#a5b4fc;border-radius:8px;font-weight:600;font-size:.8rem;cursor:pointer;">📝 Take Quiz<?= $quiz_best_score!==null?' · Best: '.$quiz_best_score.'/'.$quiz_count:'' ?></button><?php endif; ?>
              <button class="btn-unenroll" onclick="document.getElementById('unenrollModal').classList.add('open')">🚪 Unenroll</button>
            <?php elseif($course['slots']<=0): ?><div class="alert alert-error">❌ Fully booked.</div>
            <?php else: ?>
              <?php if($isPaid): ?><a href="../payment/checkout.php?course_id=<?= (int)$course['id'] ?>" style="display:block;text-align:center;padding:11px;border-radius:9px;background:linear-gradient(135deg,#f39c12,#e67e22);color:#fff;font-weight:800;text-decoration:none;margin-bottom:7px;">💳 Pay & Enroll — ₹<?= number_format($course['price'],0) ?></a>
              <?php else: ?><form method="POST" action="enroll.php"><input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>"><button type="submit" style="width:100%;padding:11px;border:none;border-radius:9px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;font-family:'Outfit',sans-serif;font-weight:800;font-size:.93rem;cursor:pointer;margin-bottom:7px;">✅ Enroll Now — Free</button></form><?php endif; ?>
              <button style="width:100%;padding:8px;background:transparent;border:1px solid var(--border);color:var(--sub);border-radius:8px;font-size:.79rem;cursor:pointer;" onclick="openCertPreview()">🏆 Preview Certificate</button>
            <?php endif; ?>
          <?php else: ?>
            <p style="color:var(--sub);font-size:.83rem;margin-bottom:11px;">Sign in to enroll.</p>
            <a href="../auth/register.php" style="display:block;text-align:center;padding:11px;border-radius:9px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;font-weight:700;text-decoration:none;margin-bottom:7px;">Create Free Account</a>
            <a href="../auth/login.php" style="display:block;text-align:center;padding:10px;border-radius:9px;background:transparent;color:var(--text);border:1px solid var(--border);font-weight:600;text-decoration:none;margin-bottom:7px;">Sign In</a>
            <button style="width:100%;padding:8px;background:transparent;border:1px solid var(--border);color:var(--sub);border-radius:8px;font-size:.79rem;cursor:pointer;" onclick="openCertPreview()">🏆 Preview Certificate</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- CERTIFICATE PREVIEW MODAL — white design matching download.php -->
<div class="modal-overlay" id="certModal" onclick="if(event.target===this)closeCertPreview()">
  <div class="modal-box" style="max-width:840px;background:#f0f4f8;border:none;padding:20px;">
    <button class="modal-close" onclick="closeCertPreview()" style="color:#374151;background:rgba(0,0,0,.1);border-radius:50%;width:30px;height:30px;display:flex;align-items:center;justify-content:center;font-size:.9rem;">✕</button>
    <p style="text-align:center;font-size:.78rem;color:#6b7280;margin-bottom:12px;">
      🏆 <?= $enrolled&&$completed ? 'Your Certificate of Completion' : 'Sample Certificate Preview' ?>
    </p>

    <!-- WHITE CERTIFICATE matching download.php exactly -->
    <div id="certContent" style="background:#fff;position:relative;overflow:hidden;border-radius:8px;box-shadow:0 6px 28px rgba(0,0,0,.12);">
      <!-- Side bands -->
      <div style="position:absolute;top:0;left:0;bottom:0;width:13px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);"></div>
      <div style="position:absolute;top:0;right:0;bottom:0;width:13px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);"></div>
      <div style="position:absolute;top:0;left:13px;right:13px;height:4px;background:linear-gradient(90deg,#0f766e,#0891b2,#0f766e);"></div>
      <div style="position:absolute;bottom:0;left:13px;right:13px;height:4px;background:linear-gradient(90deg,#0f766e,#0891b2,#0f766e);"></div>
      <div style="position:absolute;inset:20px;border:1.5px solid #0f766e;pointer-events:none;"></div>
      <div style="position:absolute;inset:26px;border:0.5px solid rgba(15,118,110,.25);pointer-events:none;"></div>
      <div style="position:absolute;top:15px;left:15px;width:11px;height:11px;background:#0f766e;transform:rotate(45deg);"></div>
      <div style="position:absolute;top:15px;right:15px;width:11px;height:11px;background:#0f766e;transform:rotate(45deg);"></div>
      <div style="position:absolute;bottom:15px;left:15px;width:11px;height:11px;background:#0f766e;transform:rotate(45deg);"></div>
      <div style="position:absolute;bottom:15px;right:15px;width:11px;height:11px;background:#0f766e;transform:rotate(45deg);"></div>
      <div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-28deg);font-size:64px;font-weight:900;color:rgba(15,118,110,.04);white-space:nowrap;pointer-events:none;font-family:Georgia,serif;user-select:none;">LEARNFORGE</div>

      <!-- Body -->
      <div style="position:relative;z-index:2;padding:34px 60px 28px;text-align:center;font-family:'Outfit',sans-serif;color:#111;">
        <!-- Logo row -->
        <div style="display:flex;align-items:center;justify-content:center;gap:12px;margin-bottom:4px;">
          <div style="width:48px;height:48px;background:linear-gradient(135deg,#0f766e,#0891b2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.5rem;box-shadow:0 3px 12px rgba(15,118,110,.3);">🔥</div>
          <div style="text-align:left;">
            <div style="font-family:Georgia,serif;font-size:1.35rem;font-weight:700;color:#0f766e;">LearnForge</div>
            <div style="font-size:.55rem;letter-spacing:.15em;color:#6b7280;text-transform:uppercase;">Excellence in Professional Development</div>
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:9px;margin:11px 0;">
          <div style="flex:1;height:1px;background:linear-gradient(90deg,transparent,#0f766e);"></div>
          <div style="width:8px;height:8px;background:#0f766e;transform:rotate(45deg);flex-shrink:0;"></div>
          <div style="flex:1;height:1px;background:linear-gradient(90deg,#0f766e,transparent);"></div>
        </div>
        <div style="font-family:Georgia,serif;font-size:1.65rem;font-weight:900;color:#111827;text-transform:uppercase;letter-spacing:.05em;margin-bottom:10px;">Certificate of Completion</div>
        <div style="font-size:.68rem;color:#6b7280;letter-spacing:.1em;text-transform:uppercase;margin-bottom:7px;">This certificate is proudly presented to</div>
        <div style="font-family:Georgia,serif;font-size:2.2rem;font-weight:700;color:#0f766e;margin:5px 0 11px;"><?= $enrolled&&$completed ? htmlspecialchars($_SESSION['name']??'Your Name') : 'Your Name Here' ?></div>
        <div style="font-size:.68rem;color:#6b7280;letter-spacing:.1em;text-transform:uppercase;margin-bottom:6px;">for successfully completing the course</div>
        <div style="font-size:1.05rem;font-weight:800;color:#1e40af;margin-bottom:3px;"><?= htmlspecialchars($course['title']) ?></div>
        <div style="font-size:.68rem;color:#6b7280;margin-bottom:3px;">Duration: <?= htmlspecialchars($course['duration']??'3 Months') ?> &middot; Level: <?= htmlspecialchars($course['level']??'Beginner') ?></div>
        <div style="font-size:.72rem;color:#374151;margin-bottom:3px;">Instructed by: <strong style="color:#0f766e;"><?= $instName ?></strong></div>
        <div style="display:flex;align-items:center;gap:9px;margin:10px 0;">
          <div style="flex:1;height:1px;background:linear-gradient(90deg,transparent,#0f766e);"></div>
          <div style="width:8px;height:8px;background:#0f766e;transform:rotate(45deg);flex-shrink:0;"></div>
          <div style="flex:1;height:1px;background:linear-gradient(90deg,#0f766e,transparent);"></div>
        </div>
        <!-- Footer -->
        <div style="display:flex;justify-content:space-between;align-items:flex-end;padding-top:5px;">
          <div style="text-align:left;">
            <div style="font-size:.56rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.1em;margin-bottom:2px;">Certificate No.</div>
            <div style="font-family:'Courier New',monospace;font-size:.85rem;font-weight:700;color:#0f766e;"><?= htmlspecialchars($certNum) ?></div>
            <div style="font-size:.56rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.1em;margin-top:6px;margin-bottom:2px;">Date of Completion</div>
            <div style="font-size:.76rem;font-weight:700;color:#374151;"><?= $certDate ?></div>
          </div>
          <div style="text-align:center;">
            <div style="width:58px;height:58px;border-radius:50%;background:linear-gradient(135deg,#0f766e,#0891b2);display:flex;align-items:center;justify-content:center;font-size:1.5rem;box-shadow:0 3px 14px rgba(15,118,110,.35);margin:0 auto 3px;">🏆</div>
            <div style="font-size:.56rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.1em;">Official Seal</div>
          </div>
          <div style="text-align:right;">
            <div style="font-family:Georgia,serif;font-size:.88rem;color:#0f766e;font-style:italic;margin-bottom:3px;"><?= $instName ?></div>
            <div style="width:110px;height:1px;background:#374151;margin:0 0 3px auto;"></div>
            <div style="font-size:.75rem;font-weight:700;color:#374151;"><?= $instName ?></div>
            <div style="font-size:.58rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.07em;">Course Instructor &middot; LearnForge</div>
          </div>
        </div>
      </div>
    </div>

    <div class="cert-modal-actions" style="margin-top:13px;">
      <?php if($enrolled&&$completed&&$cert_no): ?>
        <a href="../certificate/download.php?course_id=<?= $id ?>" class="btn-dl" target="_blank">⬇️ Download PDF</a>
      <?php else: ?>
        <button onclick="downloadSampleCert()" class="btn-dl">⬇️ Download Sample</button>
      <?php endif; ?>
      <button onclick="window.print()" class="btn-cl">🖨️ Print</button>
      <button onclick="closeCertPreview()" class="btn-cl">✕ Close</button>
    </div>
  </div>
</div>

<!-- UNENROLL MODAL -->
<div class="unenroll-modal" id="unenrollModal" onclick="if(event.target===this)this.classList.remove('open')">
  <div style="background:#0d1421;border:1px solid #1f2d45;border-radius:14px;padding:26px;max-width:400px;width:100%;text-align:center;">
    <div style="font-size:2rem;margin-bottom:10px;">🚪</div>
    <h3 style="font-size:.98rem;margin-bottom:6px;">Unenroll from this course?</h3>
    <p style="color:var(--sub);font-size:.83rem;margin-bottom:18px;line-height:1.6;">You will lose your progress in<br><strong style="color:var(--text);"><?= htmlspecialchars($course['title']) ?></strong>.<br>Re-enroll anytime if slots are available.</p>
    <form method="POST" action="unenroll.php">
      <input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>">
      <div style="display:flex;gap:9px;justify-content:center;">
        <button type="submit" style="padding:9px 20px;background:linear-gradient(135deg,#e74c3c,#c0392b);color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer;">Yes, Unenroll</button>
        <button type="button" onclick="document.getElementById('unenrollModal').classList.remove('open')" style="padding:9px 16px;background:var(--bg-input);color:var(--text);border:1px solid var(--border);border-radius:8px;font-weight:600;cursor:pointer;">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script src="../assets/app.js"></script>
<script>
function switchCTab(id,btn){document.querySelectorAll('.ctab-pane').forEach(p=>p.classList.remove('active'));document.querySelectorAll('.ctab').forEach(b=>b.classList.remove('active'));document.getElementById('ctab-'+id).classList.add('active');if(btn)btn.classList.add('active');}
function toggleWeek(h){const b=h.nextElementSibling,a=h.querySelector('.week-arrow'),o=b.classList.contains('open');document.querySelectorAll('.week-body').forEach(x=>x.classList.remove('open'));document.querySelectorAll('.week-arrow').forEach(x=>x.classList.remove('open'));if(!o){b.classList.add('open');a.classList.add('open');}}
function openCertPreview(){document.getElementById('certModal').classList.add('open');}
function closeCertPreview(){document.getElementById('certModal').classList.remove('open');}
document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeCertPreview();document.getElementById('unenrollModal').classList.remove('open');}});

function downloadSampleCert(){
  const cert=document.getElementById('certContent').outerHTML;
  const win=window.open('','_blank');
  win.document.write(`<!DOCTYPE html><html><head><title>Certificate — <?= addslashes(htmlspecialchars($course['title'])) ?> | LearnForge</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;0,900;1,400&family=Outfit:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
  *{box-sizing:border-box;margin:0;padding:0;}
  body{background:#f0f4f8;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;}
  .cpw{background:#fff;border-radius:10px;padding:40px 36px;max-width:780px;width:100%;position:relative;overflow:hidden;border:2px solid #0f766e;}
  .cpw::before{content:'';position:absolute;top:6px;left:6px;right:6px;bottom:6px;border:1px solid rgba(15,118,110,.22);border-radius:5px;pointer-events:none;}
  .clb{position:absolute;top:0;left:0;bottom:0;width:11px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}
  .crb{position:absolute;top:0;right:0;bottom:0;width:11px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}
  .cwm{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-28deg);font-size:6rem;font-weight:900;color:rgba(15,118,110,.04);white-space:nowrap;pointer-events:none;font-family:'Playfair Display',serif;}
  .ci{position:relative;z-index:2;text-align:center;}
  .clr{display:flex;align-items:center;justify-content:center;gap:11px;margin-bottom:4px;}
  .clb2{width:44px;height:44px;background:linear-gradient(135deg,#0f766e,#0891b2);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;}
  .con{font-family:'Playfair Display',serif;font-size:1.2rem;font-weight:700;color:#0f766e;}
  .ctag{font-size:.55rem;color:#6b7280;letter-spacing:.14em;text-transform:uppercase;}
  .cdiv{display:flex;align-items:center;gap:8px;margin:10px 0;}
  .cdl{flex:1;height:1px;background:linear-gradient(90deg,transparent,#0f766e);}
  .cdr{flex:1;height:1px;background:linear-gradient(90deg,#0f766e,transparent);}
  .cdd{width:7px;height:7px;background:#0f766e;transform:rotate(45deg);flex-shrink:0;}
  .cmt{font-family:'Playfair Display',serif;font-size:1.6rem;font-weight:900;color:#111827;text-transform:uppercase;letter-spacing:.05em;margin-bottom:9px;}
  .csn{font-family:'Playfair Display',serif;font-size:2.4rem;font-weight:700;color:#0f766e;margin:5px 0 10px;}
  .cct{font-size:1rem;font-weight:800;color:#1e40af;margin-bottom:3px;font-family:'Outfit',sans-serif;}
  .csi{font-size:.65rem;color:#6b7280;margin-bottom:3px;}
  .cil{font-size:.73rem;color:#374151;margin-bottom:8px;}
  .cil span{font-weight:700;color:#0f766e;}
  .cfr{display:flex;justify-content:space-between;align-items:flex-end;border-top:1px solid rgba(15,118,110,.2);padding-top:11px;margin-top:4px;}
  .cfl{font-size:.53rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.07em;margin-bottom:2px;}
  .cfv{font-size:.72rem;font-weight:700;color:#374151;}
  .cseal{width:50px;height:50px;border-radius:50%;background:linear-gradient(135deg,#0f766e,#0891b2);display:flex;align-items:center;justify-content:center;font-size:1.2rem;margin:0 auto 2px;}
  .csigl{width:95px;height:1px;background:#374151;margin:0 auto 2px;}
  @media print{body{background:#fff;padding:0}.cpw{border-radius:0}@page{size:A4 landscape;margin:0}}
  </style></head><body>${cert}<script>window.onload=()=>window.print();<\/script></body></html>`);
  win.document.close();
}
</script>
<?php
// Show chat widget ONLY to enrolled students OR the course's own instructor
$show_chat = false;
if (isset($_SESSION['user_id'])) {
    if ($enrolled) {
        // Student enrolled in this course
        $show_chat = true;
    } elseif ($_SESSION['role'] === 'instructor' && isset($course['instructor_id']) && (int)$course['instructor_id'] === (int)$_SESSION['user_id']) {
        // This is the instructor WHO OWNS this course
        $show_chat = true;
    }
}
if ($show_chat) include '../chat/chat.php';
?>
</body>
</html>