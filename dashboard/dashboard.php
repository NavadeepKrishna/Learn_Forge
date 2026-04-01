<?php
session_start();
include '../db.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../auth/login.php"); exit(); }

$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];
$name = $_SESSION['name'];

// Auto-unenroll inactive check (30 days)
if ($role === 'student') {
    $conn->query("
        DELETE e FROM enrollments e
        JOIN users u ON e.user_id = u.id
        WHERE u.id = $uid
          AND u.last_seen IS NOT NULL
          AND u.last_seen < DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
}

// INSTRUCTOR: Update progress for a student
$prog_msg = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['update_student_progress']) && $role==='instructor') {
    $s_uid    = (int)$_POST['student_id'];
    $s_cid    = (int)$_POST['course_id'];
    $new_prog = min(100, max(0, (int)$_POST['progress']));
    $done     = $new_prog >= 100 ? 1 : 0;

    $stmt = $conn->prepare("INSERT INTO course_progress (user_id, course_id, progress, completed)
        VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE progress=VALUES(progress), completed=VALUES(completed)");
    $stmt->bind_param("iiii", $s_uid, $s_cid, $new_prog, $done);
    $stmt->execute();

    // Issue certificate when 100%
    if ($done) {
        $chkC = $conn->prepare("SELECT id FROM certificates WHERE user_id=? AND course_id=?");
        $chkC->bind_param("ii", $s_uid, $s_cid); $chkC->execute();
        if ($chkC->get_result()->num_rows === 0) {
            $cert_num = 'LF-'.strtoupper(substr(md5($s_uid.'-'.$s_cid.time()),0,4)).'-'.strtoupper(substr(md5($s_cid.$s_uid),0,4));
            $ci = $conn->prepare("INSERT IGNORE INTO certificates (user_id, course_id, cert_number) VALUES (?,?,?)");
            $ci->bind_param("iis", $s_uid, $s_cid, $cert_num); $ci->execute();
        }
    }
    $prog_msg = "Progress updated successfully!";
}

// PROFILE SAVE
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_profile'])) {
    $fn=$_POST['first_name']; $ln=$_POST['last_name']; $dob=$_POST['dob'];
    $ph=$_POST['phone']; $edu=$_POST['education']; $bio=$_POST['bio'];
    $stmt=$conn->prepare("INSERT INTO user_profiles (user_id,first_name,last_name,dob,phone,education,bio)
        VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE
        first_name=VALUES(first_name),last_name=VALUES(last_name),dob=VALUES(dob),
        phone=VALUES(phone),education=VALUES(education),bio=VALUES(bio)");
    $stmt->bind_param("issssss",$uid,$fn,$ln,$dob,$ph,$edu,$bio); $stmt->execute();
    $profileSaved = true;
}

// PASSWORD CHANGE
$pw_success=''; $pw_error='';
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['change_password'])) {
    $cur=$_POST['current_password']; $new=$_POST['new_password']; $con=$_POST['confirm_password'];
    $r=$conn->prepare("SELECT password FROM users WHERE id=?"); $r->bind_param("i",$uid); $r->execute();
    $row=$r->get_result()->fetch_assoc();
    if (!password_verify($cur,$row['password']))  $pw_error="Current password is incorrect.";
    elseif (strlen($new)<6)                        $pw_error="Password must be at least 6 chars.";
    elseif ($new!==$con)                           $pw_error="Passwords do not match.";
    else { $h=password_hash($new,PASSWORD_BCRYPT); $u=$conn->prepare("UPDATE users SET password=? WHERE id=?"); $u->bind_param("si",$h,$uid); $u->execute(); $pw_success="Password updated!"; }
}

// Fetch profile
$pr=$conn->prepare("SELECT * FROM user_profiles WHERE user_id=?"); $pr->bind_param("i",$uid); $pr->execute();
$profile=$pr->get_result()->fetch_assoc() ?? [];

// STUDENT: enrolled courses with progress
$enrolled_courses=[]; $enrolled_count=0;
if ($role==='student') {
    $r=$conn->prepare("
        SELECT c.id,c.title,c.description,c.image,c.is_paid,
               u.name AS instructor_name,
               COALESCE(cp.progress,0) AS progress,
               COALESCE(cp.completed,0) AS completed,
               cert.cert_number
        FROM enrollments e
        JOIN courses c ON e.course_id=c.id
        LEFT JOIN users u ON c.instructor_id=u.id
        LEFT JOIN course_progress cp ON cp.user_id=e.user_id AND cp.course_id=c.id
        LEFT JOIN certificates cert ON cert.user_id=e.user_id AND cert.course_id=c.id
        WHERE e.user_id=? ORDER BY e.id DESC
    ");
    $r->bind_param("i",$uid); $r->execute();
    $res=$r->get_result();
    while($row=$res->fetch_assoc()) $enrolled_courses[]=$row;
    $enrolled_count=count($enrolled_courses);
}

// INSTRUCTOR: courses + enrolled students with progress
$instructor_courses=[]; $created_count=0; $total_students=0;
if ($role==='instructor') {
    $r=$conn->prepare("
        SELECT c.id,c.title,c.description,c.image,c.is_paid,c.slots,
               COUNT(DISTINCT e.id) AS enrolled_count
        FROM courses c LEFT JOIN enrollments e ON c.id=e.course_id
        WHERE c.instructor_id=? GROUP BY c.id ORDER BY c.id DESC
    ");
    $r->bind_param("i",$uid); $r->execute();
    $res=$r->get_result();
    while($row=$res->fetch_assoc()) {
        // Get students with their progress for each course
        $sr=$conn->prepare("
            SELECT u.id AS student_id, u.name AS student_name, u.email,
                   COALESCE(cp.progress,0) AS progress,
                   COALESCE(cp.completed,0) AS completed
            FROM enrollments e
            JOIN users u ON e.user_id=u.id
            LEFT JOIN course_progress cp ON cp.user_id=e.user_id AND cp.course_id=e.course_id
            WHERE e.course_id=?
            ORDER BY u.name ASC
        ");
        $sr->bind_param("i",$row['id']); $sr->execute();
        $row['students']=$sr->get_result()->fetch_all(MYSQLI_ASSOC);
        $instructor_courses[]=$row;
        $total_students+=$row['enrolled_count'];
    }
    $created_count=count($instructor_courses);
}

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

$initials   = strtoupper(substr($name,0,1));
$bgColors   = ['#10b981','#06b6d4','#6366f1','#f39c12','#e74c3c'];
$avatarColor= $bgColors[$uid % count($bgColors)];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($name) ?>'s Dashboard — LearnForge | <?= ucfirst($role) ?> Portal</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
/* PROFILE DRAWER */
.profile-btn{width:38px;height:38px;border-radius:50%;background:<?= $avatarColor ?>;display:flex;align-items:center;justify-content:center;font-size:1rem;font-weight:800;color:#fff;cursor:pointer;border:2px solid rgba(255,255,255,.15);transition:transform .2s,box-shadow .2s;flex-shrink:0;}
.profile-btn:hover{transform:scale(1.08);box-shadow:0 0 0 3px rgba(255,255,255,.1);}
.drawer-overlay{display:none;position:fixed;inset:0;z-index:500;background:rgba(0,0,0,.5);backdrop-filter:blur(3px);}
.drawer-overlay.open{display:block;animation:fi .2s ease;}
.drawer{position:fixed;top:0;right:0;bottom:0;width:340px;z-index:501;background:#0d1421;border-left:1px solid #1f2d45;transform:translateX(100%);transition:transform .3s ease;overflow-y:auto;display:flex;flex-direction:column;}
.drawer.open{transform:translateX(0);}
.drawer-header{padding:18px 20px 14px;border-bottom:1px solid #1f2d45;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;}
.drawer-header h3{font-size:.95rem;font-weight:700;}
.drawer-close{background:none;border:none;color:#64748b;font-size:1.2rem;cursor:pointer;}
.drawer-avatar-section{padding:22px 22px 16px;text-align:center;border-bottom:1px solid #1f2d45;}
.drawer-avatar{width:70px;height:70px;border-radius:50%;background:<?= $avatarColor ?>;display:flex;align-items:center;justify-content:center;font-size:1.7rem;font-weight:800;color:#fff;margin:0 auto 10px;box-shadow:0 4px 16px rgba(0,0,0,.3);}
.drawer-tabs{display:flex;border-bottom:1px solid #1f2d45;flex-shrink:0;}
.dtab{flex:1;padding:11px 8px;font-size:.78rem;font-weight:600;color:#64748b;background:none;border:none;border-bottom:2px solid transparent;cursor:pointer;transition:color .2s,border-color .2s;}
.dtab.active{color:#f1f5f9;border-bottom-color:var(--green);}
.dtab-pane{display:none;padding:18px 22px;flex:1;}
.dtab-pane.active{display:block;}
.dfield{margin-bottom:13px;}
.dfield label{display:block;font-size:.68rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.06em;margin-bottom:5px;}
.dfield input,.dfield select,.dfield textarea{width:100%;padding:9px 12px;background:#111d2e;border:1.5px solid #1f2d45;border-radius:8px;color:#f1f5f9;font-family:'Outfit',sans-serif;font-size:.88rem;outline:none;transition:border-color .2s;}
.dfield input:focus,.dfield select:focus,.dfield textarea:focus{border-color:var(--cyan);}
.dfield textarea{resize:vertical;min-height:70px;}
.pw-wrap-d{position:relative;}
.pw-wrap-d input{padding-right:38px;}
.pw-eye-d{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:#4b6080;cursor:pointer;font-size:.9rem;}
.btn-save{width:100%;padding:10px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;border:none;border-radius:8px;font-family:'Outfit',sans-serif;font-weight:700;font-size:.88rem;cursor:pointer;margin-top:4px;}
.alert-sm-s{background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.25);color:#6ee7b7;padding:8px 12px;border-radius:7px;font-size:.8rem;margin-bottom:12px;}
.alert-sm-e{background:rgba(231,76,60,.08);border:1px solid rgba(231,76,60,.25);color:#ff8a80;padding:8px 12px;border-radius:7px;font-size:.8rem;margin-bottom:12px;}

/* TABS */
.tabs{display:flex;gap:4px;border-bottom:1px solid var(--border);padding:0 40px;background:var(--bg-card,#111827);flex-wrap:wrap;}
.tab-btn{padding:13px 18px;font-family:'Outfit',sans-serif;font-size:.86rem;font-weight:600;color:var(--sub);background:none;border:none;border-bottom:2px solid transparent;cursor:pointer;transition:color .2s,border-color .2s;display:flex;align-items:center;gap:6px;margin-bottom:-1px;}
.tab-btn:hover{color:var(--text);}
.tab-btn.active{color:var(--text);border-bottom-color:var(--green);}
.tab-pane{display:none;}
.tab-pane.active{display:block;}

/* STATS */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;margin-bottom:24px;}
.stat-card{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;padding:20px;cursor:pointer;transition:transform .25s,border-color .25s;animation:fadeUp .5s ease both;}
.stat-card:hover{transform:translateY(-3px);border-color:rgba(16,185,129,.3);}
.sc-label{font-size:.7rem;color:var(--muted);text-transform:uppercase;letter-spacing:.08em;margin-bottom:8px;}
.sc-val{font-size:2rem;font-weight:800;}
.sc-val.green{color:var(--green);}
.sc-val.cyan{color:var(--cyan);}
.sc-val.gold{color:#f39c12;}
.sc-hint{font-size:.7rem;color:var(--muted);margin-top:5px;}

/* COURSE CARDS */
.my-courses-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;margin-top:16px;}
.mcc{background:var(--bg-card);border:1px solid var(--border);border-radius:13px;overflow:hidden;animation:fadeUp .4s ease both;transition:transform .25s,border-color .25s;}
.mcc:hover{transform:translateY(-4px);border-color:rgba(16,185,129,.3);}
.mcc-thumb{height:90px;display:flex;align-items:center;justify-content:center;font-size:2.2rem;border-bottom:1px solid var(--border);}
.mcc-body{padding:14px 16px;}
.mcc-body h4{font-size:.93rem;font-weight:700;margin-bottom:5px;}
.mcc-body p{font-size:.78rem;color:var(--sub);line-height:1.5;margin-bottom:10px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.prog-mini-label{display:flex;justify-content:space-between;font-size:.72rem;color:var(--muted);margin-bottom:4px;}
.prog-mini{height:5px;background:var(--bg-input,#1a2235);border-radius:3px;overflow:hidden;margin-bottom:10px;}
.prog-mini-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,var(--green),var(--cyan));}

/* INSTRUCTOR: student progress table */
.students-table{width:100%;border-collapse:collapse;font-size:.82rem;margin-top:10px;}
.students-table th{padding:8px 12px;text-align:left;font-size:.7rem;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;border-bottom:1px solid var(--border);font-weight:700;}
.students-table td{padding:9px 12px;border-bottom:1px solid rgba(31,45,69,.5);}
.students-table tr:hover td{background:rgba(255,255,255,.02);}
.prog-sm{height:6px;background:var(--bg-input,#1a2235);border-radius:3px;overflow:hidden;min-width:80px;}
.prog-sm-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,var(--green),var(--cyan));}
.prog-select{background:var(--bg-input);border:1px solid var(--border);border-radius:6px;color:var(--text);padding:4px 8px;font-size:.78rem;font-family:'Outfit',sans-serif;outline:none;cursor:pointer;}
.prog-select:focus{border-color:var(--cyan);}
.btn-update-prog{padding:5px 12px;background:var(--grad,linear-gradient(135deg,#10b981,#06b6d4));color:#fff;border:none;border-radius:6px;font-size:.75rem;font-weight:700;cursor:pointer;transition:opacity .2s;}
.btn-update-prog:hover{opacity:.85;}

.cert-link{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border-radius:7px;font-size:.75rem;font-weight:700;text-decoration:none;}
.enroll-bar-wrap{margin-bottom:8px;}
.enroll-bar-label{display:flex;justify-content:space-between;font-size:.72rem;color:var(--muted);margin-bottom:4px;}
.enroll-bar{height:6px;background:var(--bg-input,#1a2235);border-radius:3px;overflow:hidden;}
.enroll-bar-fill{height:100%;background:linear-gradient(90deg,var(--green),var(--cyan));border-radius:3px;}
.student-badge{display:inline-flex;align-items:center;gap:4px;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.25);color:var(--green);padding:2px 9px;border-radius:20px;font-size:.72rem;font-weight:700;}

.dashboard-body{padding:28px 40px;}
.quick-section h3{font-size:.76rem;color:var(--muted);text-transform:uppercase;letter-spacing:.1em;font-weight:700;margin-bottom:12px;}
.actions-row{display:flex;gap:10px;flex-wrap:wrap;}
.empty-state{text-align:center;padding:50px 20px;}
.empty-state .ei{font-size:2.8rem;margin-bottom:12px;}
.empty-state h3{font-size:1.05rem;margin-bottom:6px;}
.empty-state p{color:var(--sub);font-size:.85rem;margin-bottom:18px;}

@keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
@keyframes fi{from{opacity:0}to{opacity:1}}
@media(max-width:640px){.tabs,.dashboard-body{padding-left:16px;padding-right:16px}.my-courses-grid{grid-template-columns:1fr}.drawer{width:100%}}
</style>
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <div class="nav-right">
    <span class="nav-role-badge"><?= $role==='instructor'?'🎓 Instructor':'📚 Student' ?></span>
    <a href="../courses/list.php" class="nav-link">Courses</a>
    <a href="../auth/logout.php" class="nav-link" style="color:var(--sub);">Logout</a>
    <div class="profile-btn" onclick="openDrawer()" title="My Account"><?= $initials ?></div>
  </div>
</nav>

<!-- PROFILE DRAWER -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeDrawer()"></div>
<div class="drawer" id="profileDrawer">
  <div class="drawer-header"><h3>👤 My Account</h3><button class="drawer-close" onclick="closeDrawer()">✕</button></div>
  <div class="drawer-avatar-section">
    <div class="drawer-avatar"><?= $initials ?></div>
    <div style="font-size:1rem;font-weight:700;margin-bottom:2px;"><?= htmlspecialchars($name) ?></div>
    <div style="font-size:.78rem;color:var(--sub);margin-bottom:7px;"><?= htmlspecialchars($_SESSION['user']['email']??'') ?></div>
    <span class="drawer-role-badge <?= $role==='instructor'?'rb-instructor':'rb-student' ?>" style="display:inline-flex;align-items:center;gap:5px;padding:3px 12px;border-radius:20px;font-size:.72rem;font-weight:700;<?= $role==='instructor'?'background:rgba(243,156,18,.12);color:#f59e0b;border:1px solid rgba(243,156,18,.25);':'background:rgba(59,130,246,.12);color:#60a5fa;border:1px solid rgba(59,130,246,.25);' ?>">
      <?= $role==='instructor'?'🎓 Instructor':'📚 Student' ?>
    </span>
  </div>
  <div class="drawer-tabs">
    <button class="dtab active" onclick="switchDrawerTab('info',this)">📋 Profile</button>
    <button class="dtab" onclick="switchDrawerTab('pw',this)">🔐 Password</button>
  </div>
  <div class="dtab-pane active" id="dtab-info">
    <?php if(isset($profileSaved)): ?><div class="alert-sm-s">✅ Profile saved!</div><?php endif; ?>
    <form method="POST">
      <input type="hidden" name="save_profile" value="1">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div class="dfield"><label>First Name</label><input type="text" name="first_name" placeholder="John" value="<?= htmlspecialchars($profile['first_name']??'') ?>"></div>
        <div class="dfield"><label>Last Name</label><input type="text" name="last_name" placeholder="Doe" value="<?= htmlspecialchars($profile['last_name']??'') ?>"></div>
      </div>
      <div class="dfield"><label>Date of Birth</label><input type="date" name="dob" value="<?= htmlspecialchars($profile['dob']??'') ?>"></div>
      <div class="dfield"><label>Phone</label><input type="tel" name="phone" placeholder="+91 9876543210" value="<?= htmlspecialchars($profile['phone']??'') ?>"></div>
      <div class="dfield"><label>Current Designation</label><input type="text" name="education" placeholder="e.g. Software Engineer, Student" value="<?= htmlspecialchars($profile['education']??'') ?>"></div>
      <div class="dfield"><label>Bio</label><textarea name="bio" placeholder="Tell us about yourself..."><?= htmlspecialchars($profile['bio']??'') ?></textarea></div>
      <button type="submit" class="btn-save">💾 Save Profile</button>
    </form>
  </div>
  <div class="dtab-pane" id="dtab-pw">
    <?php if($pw_success): ?><div class="alert-sm-s">✅ <?= htmlspecialchars($pw_success) ?></div><?php endif; ?>
    <?php if($pw_error):   ?><div class="alert-sm-e">⚠️ <?= htmlspecialchars($pw_error) ?></div><?php endif; ?>
    <form method="POST">
      <input type="hidden" name="change_password" value="1">
      <div class="dfield"><label>Current Password</label><div class="pw-wrap-d"><input type="password" id="dpw1" name="current_password" placeholder="Current password"><button type="button" class="pw-eye-d" onclick="tpw('dpw1',this)">👁</button></div></div>
      <div class="dfield"><label>New Password</label><div class="pw-wrap-d"><input type="password" id="dpw2" name="new_password" placeholder="Min. 6 chars"><button type="button" class="pw-eye-d" onclick="tpw('dpw2',this)">👁</button></div></div>
      <div class="dfield"><label>Confirm Password</label><div class="pw-wrap-d"><input type="password" id="dpw3" name="confirm_password" placeholder="Repeat new password"><button type="button" class="pw-eye-d" onclick="tpw('dpw3',this)">👁</button></div></div>
      <button type="submit" class="btn-save">🔐 Update Password</button>
    </form>
  </div>
</div>

<!-- MAIN -->
<div class="page-wrapper" style="padding-top:64px;">
  <div class="dashboard-hero">
    <h1>Welcome back, <span class="grad-text"><?= htmlspecialchars($name) ?></span> 👋</h1>
    <p>Manage your <?= $role==='instructor'?'courses and students':'learning journey' ?> from here.</p>
  </div>

  <div class="tabs">
    <button class="tab-btn active" onclick="switchTab('overview',this)">📊 Overview</button>
    <button class="tab-btn" onclick="switchTab('mycourses',this)" id="myTab">
      <?= $role==='instructor'?'🎓 My Courses':'📚 My Courses' ?>
      <span style="background:var(--green);color:#fff;padding:1px 7px;border-radius:10px;font-size:.68rem;"><?= $role==='instructor'?$created_count:$enrolled_count ?></span>
    </button>
  </div>

  <div class="dashboard-body">

    <!-- OVERVIEW TAB -->
    <div class="tab-pane active" id="tab-overview">
      <div class="stats-grid">
        <?php if($role==='student'): ?>
        <div class="stat-card" onclick="switchTab('mycourses',document.getElementById('myTab'))">
          <div class="sc-label">Enrolled</div>
          <div class="sc-val green"><?= $enrolled_count ?></div>
          <div class="sc-hint">Click to view →</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Certificates</div>
          <div class="sc-val gold"><?= array_sum(array_column($enrolled_courses,'completed')) ?></div>
          <div class="sc-hint">Earned</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Account</div>
          <div class="sc-val cyan" style="font-size:1.2rem;">Student</div>
        </div>
        <?php else: ?>
        <div class="stat-card" onclick="switchTab('mycourses',document.getElementById('myTab'))">
          <div class="sc-label">Courses</div>
          <div class="sc-val green"><?= $created_count ?></div>
          <div class="sc-hint">Click to view →</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Total Students</div>
          <div class="sc-val cyan"><?= $total_students ?></div>
          <div class="sc-hint">Enrolled</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Account</div>
          <div class="sc-val gold" style="font-size:1.2rem;">Instructor</div>
        </div>
        <?php endif; ?>
      </div>

      <div class="quick-section">
        <h3>Quick Actions</h3>
        <div class="actions-row">
          <a href="../courses/list.php" class="action-btn primary">📚 Browse Courses</a>
          <?php if($role==='instructor'): ?>
          <a href="../courses/create.php" class="action-btn ghost">➕ Create Course</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- MY COURSES TAB -->
    <div class="tab-pane" id="tab-mycourses">
      <?php if($prog_msg): ?>
      <div class="alert alert-success" style="margin-bottom:18px;">✅ <?= htmlspecialchars($prog_msg) ?></div>
      <?php endif; ?>

      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
        <div>
          <h2 style="font-size:1.1rem;margin-bottom:3px;"><?= $role==='instructor'?'My Courses & Student Progress':'My Enrolled Courses' ?></h2>
          <p style="color:var(--sub);font-size:.83rem;"><?= $role==='instructor'?"$created_count courses · $total_students students":"$enrolled_count courses enrolled" ?></p>
        </div>
        <?php if($role==='instructor'): ?>
        <a href="../courses/create.php" class="action-btn primary">+ Create</a>
        <?php else: ?>
        <a href="../courses/list.php" class="action-btn primary">+ Explore</a>
        <?php endif; ?>
      </div>

      <?php if($role==='student'): ?>
        <?php if($enrolled_count>0): ?>
        <div class="my-courses-grid">
          <?php foreach($enrolled_courses as $i=>$c):
            [$icon,$ic]=getCourseIcon($c['title']); ?>
          <div class="mcc" style="animation-delay:<?= $i*.07 ?>s;">
            <div class="mcc-thumb" style="background:linear-gradient(135deg,<?= $ic ?>20,<?= $ic ?>06);">
              <?php if(!empty($c['image'])): ?>
                <img src="<?= htmlspecialchars($c['image']) ?>" style="width:50px;height:50px;object-fit:contain;border-radius:10px;filter:drop-shadow(0 3px 6px rgba(0,0,0,.3));" onerror="this.style.display='none';this.nextSibling.style.display='block'">
                <span style="display:none;font-size:2rem;"><?= $icon ?></span>
              <?php else: ?><span><?= $icon ?></span><?php endif; ?>
            </div>
            <div class="mcc-body">
              <h4><?= htmlspecialchars($c['title']) ?></h4>
              <p><?= htmlspecialchars($c['description']) ?></p>
              <?php if(!empty($c['instructor_name'])): ?>
              <div style="font-size:.72rem;color:var(--muted);margin-bottom:8px;">👨‍🏫 <span style="color:var(--cyan);"><?= htmlspecialchars($c['instructor_name']) ?></span></div>
              <?php endif; ?>
              <!-- READ-ONLY PROGRESS -->
              <div class="prog-mini-label">
                <span>Progress</span>
                <span style="color:<?= $c['completed']?'var(--green)':'var(--sub)' ?>;"><?= $c['progress'] ?>%<?= $c['completed']?' ✓':'' ?></span>
              </div>
              <div class="prog-mini"><div class="prog-mini-fill" style="width:<?= $c['progress'] ?>%;"></div></div>
              <div style="display:flex;gap:7px;flex-wrap:wrap;align-items:center;">
                <a href="../courses/course_detail.php?id=<?= (int)$c['id'] ?>" style="display:inline-flex;align-items:center;gap:5px;padding:6px 13px;background:var(--grad,linear-gradient(135deg,#10b981,#06b6d4));color:#fff;border-radius:7px;font-size:.78rem;font-weight:700;text-decoration:none;">
                  <?= $c['completed']?'📖 Review':'📖 View Course' ?>
                </a>
                <?php if($c['completed'] && $c['cert_number']): ?>
                <a href="../certificate/download.php?course_id=<?= (int)$c['id'] ?>" class="cert-link">🏆 Certificate</a>
                <?php endif; ?>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="empty-state"><div class="ei">📚</div><h3>No courses enrolled yet</h3><p>Start learning by enrolling in a course.</p><a href="../courses/list.php" class="action-btn primary">Browse Courses →</a></div>
        <?php endif; ?>

      <?php else: ?>
        <!-- INSTRUCTOR COURSES WITH STUDENT PROGRESS TABLE -->
        <?php if($created_count>0): ?>
          <?php foreach($instructor_courses as $ci=>$c):
            [$icon,$ic]=getCourseIcon($c['title']);
            $max=$c['slots']+$c['enrolled_count'];
            $pct=$max>0?round($c['enrolled_count']/$max*100):0;
          ?>
          <div class="mcc" style="border-radius:14px;margin-bottom:20px;animation-delay:<?= $ci*.07 ?>s;">
            <div style="display:flex;align-items:center;gap:14px;padding:16px 18px;border-bottom:1px solid var(--border);">
              <div style="font-size:1.8rem;"><?= $icon ?></div>
              <div style="flex:1;">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                  <h4 style="font-size:.95rem;font-weight:700;margin:0;"><?= htmlspecialchars($c['title']) ?></h4>
                  <span class="student-badge">👥 <?= $c['enrolled_count'] ?></span>
                  <?php if(!empty($c['is_paid'])): ?>
                  <span style="font-size:.7rem;font-weight:700;color:#f39c12;background:rgba(243,156,18,.1);border:1px solid rgba(243,156,18,.25);padding:2px 8px;border-radius:20px;">💎 Paid</span>
                  <?php else: ?>
                  <span style="font-size:.7rem;font-weight:700;color:var(--green);background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.25);padding:2px 8px;border-radius:20px;">✅ Free</span>
                  <?php endif; ?>
                </div>
                <div class="enroll-bar-label"><span><?= $c['enrolled_count'] ?> students enrolled</span><span><?= $pct ?>% full</span></div>
                <div class="enroll-bar"><div class="enroll-bar-fill" style="width:<?= $pct ?>%;"></div></div>
              </div>
            </div>

            <!-- STUDENT PROGRESS TABLE -->
            <div style="padding:14px 18px;">
              <?php if(!empty($c['students'])): ?>
              <div style="font-size:.75rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.08em;margin-bottom:10px;">📊 Student Progress</div>
              <form method="POST">
                <input type="hidden" name="update_student_progress" value="1">
                <table class="students-table">
                  <thead>
                    <tr>
                      <th>Student</th>
                      <th>Progress</th>
                      <th>Status</th>
                      <th>Update</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach($c['students'] as $s): ?>
                    <tr>
                      <td>
                        <div style="font-weight:600;"><?= htmlspecialchars($s['student_name']) ?></div>
                        <div style="font-size:.7rem;color:var(--muted);"><?= htmlspecialchars($s['email']) ?></div>
                      </td>
                      <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                          <div class="prog-sm"><div class="prog-sm-fill" style="width:<?= $s['progress'] ?>%;"></div></div>
                          <span style="font-size:.75rem;font-weight:700;color:<?= $s['completed']?'var(--green)':'var(--sub)' ?>;"><?= $s['progress'] ?>%</span>
                        </div>
                      </td>
                      <td>
                        <?php if($s['completed']): ?>
                        <span style="font-size:.72rem;font-weight:700;color:var(--green);background:rgba(16,185,129,.1);padding:2px 8px;border-radius:20px;">✅ Done</span>
                        <?php else: ?>
                        <span style="font-size:.72rem;color:var(--muted);">In Progress</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <div style="display:flex;gap:6px;align-items:center;">
                          <input type="hidden" name="student_id" value="<?= (int)$s['student_id'] ?>">
                          <input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>">
                          <select name="progress" class="prog-select" onchange="this.dataset.sid='<?= $s['student_id'] ?>'">
                            <?php foreach([0,25,50,75,100] as $pv): ?>
                            <option value="<?= $pv ?>" <?= $s['progress']==$pv?'selected':'' ?>><?= $pv ?>%</option>
                            <?php endforeach; ?>
                          </select>
                          <button type="submit" class="btn-update-prog" onclick="setStudentProgress(this, <?= $s['student_id'] ?>, <?= $c['id'] ?>)">Save</button>
                        </div>
                      </td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </form>
              <?php else: ?>
              <div style="text-align:center;padding:20px;color:var(--muted);font-size:.85rem;">No students enrolled yet.</div>
              <?php endif; ?>
              <!-- MANAGE BUTTON -->
              <div style="padding:10px 0 4px;border-top:1px solid var(--border);margin-top:10px;display:flex;gap:10px;">
                <a href="../courses/course_detail.php?id=<?= (int)$c['id'] ?>" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:var(--grad,linear-gradient(135deg,#10b981,#06b6d4));color:#fff;border-radius:7px;font-size:.78rem;font-weight:700;text-decoration:none;">👁 Preview</a>
                <a href="../courses/manage_content.php?course_id=<?= (int)$c['id'] ?>" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:rgba(99,102,241,.15);color:#a5b4fc;border:1px solid rgba(99,102,241,.3);border-radius:7px;font-size:.78rem;font-weight:700;text-decoration:none;">✏️ Manage</a>
                <a href="instructor_manage.php?course_id=<?= (int)$c['id'] ?>" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:rgba(99,102,241,.15);border:1px solid rgba(99,102,241,.3);color:#818cf8;border-radius:7px;font-size:.78rem;font-weight:700;text-decoration:none;">⚙️ Manage Content</a>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        <?php else: ?>
        <div class="empty-state"><div class="ei">🎓</div><h3>No courses yet</h3><p>Create your first course.</p><a href="../courses/create.php" class="action-btn primary">Create Course →</a></div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

  </div>
</div>

<footer><div class="footer-inner">
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <p>© 2025 LearnForge · Forge Your Future</p>
</div></footer>

<script src="../assets/app.js"></script>
<script>
function switchTab(id,btn){document.querySelectorAll('.tab-pane').forEach(p=>p.classList.remove('active'));document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));document.getElementById('tab-'+id).classList.add('active');btn.classList.add('active');}
function openDrawer(){document.getElementById('profileDrawer').classList.add('open');document.getElementById('drawerOverlay').classList.add('open');document.body.style.overflow='hidden';}
function closeDrawer(){document.getElementById('profileDrawer').classList.remove('open');document.getElementById('drawerOverlay').classList.remove('open');document.body.style.overflow='';}
function switchDrawerTab(id,btn){document.querySelectorAll('.dtab-pane').forEach(p=>p.classList.remove('active'));document.querySelectorAll('.dtab').forEach(b=>b.classList.remove('active'));document.getElementById('dtab-'+id).classList.add('active');btn.classList.add('active');}
function tpw(id,btn){const f=document.getElementById(id);f.type=f.type==='password'?'text':'password';btn.textContent=f.type==='password'?'👁':'🙈';}
function setStudentProgress(btn,sid,cid){const row=btn.closest('tr');row.querySelectorAll('input[name="student_id"]').forEach(i=>i.value=sid);row.querySelectorAll('input[name="course_id"]').forEach(i=>i.value=cid);}

<?php if(isset($profileSaved)||$pw_success||$pw_error): ?>openDrawer();<?php if($pw_success||$pw_error): ?>switchDrawerTab('pw',document.querySelectorAll('.dtab')[1]);<?php endif; ?><?php endif; ?>
<?php if($prog_msg): ?>switchTab('mycourses',document.getElementById('myTab'));<?php endif; ?>
</script>
</body>
</html>