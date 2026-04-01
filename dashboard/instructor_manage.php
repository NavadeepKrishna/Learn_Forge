<?php
// instructor_manage.php — Manage a specific course's content
session_start();
include '../db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'instructor') {
    header("Location: ../auth/login.php"); exit();
}

$uid = (int)$_SESSION['user_id'];
$cid = isset($_GET['course_id']) && is_numeric($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
if (!$cid) { header("Location: dashboard.php"); exit(); }

// Verify this course belongs to this instructor
$cv = $conn->prepare("SELECT * FROM courses WHERE id=? AND instructor_id=?");
$cv->bind_param("ii", $cid, $uid); $cv->execute();
$course = $cv->get_result()->fetch_assoc();
if (!$course) { header("Location: dashboard.php"); exit(); }

$msg = ''; $err = '';

// ── ADD TOPIC
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['add_topic'])) {
    $week  = max(1,(int)$_POST['week_number']);
    $title = trim($_POST['title']);
    $desc  = trim($_POST['description']);
    $sort  = (int)$conn->query("SELECT COUNT(*) AS c FROM course_topics WHERE course_id=$cid")->fetch_assoc()['c'];
    if (strlen($title) >= 2) {
        $s = $conn->prepare("INSERT INTO course_topics (course_id, week_number, title, description, sort_order) VALUES (?,?,?,?,?)");
        $s->bind_param("iissi", $cid, $week, $title, $desc, $sort);
        $s->execute();
        $msg = "Topic added!";
    } else { $err = "Title too short."; }
}

// ── DELETE TOPIC
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['delete_topic'])) {
    $tid = (int)$_POST['topic_id'];
    $conn->prepare("DELETE FROM course_topics WHERE id=? AND course_id=?")->execute() || null;
    $d = $conn->prepare("DELETE FROM course_topics WHERE id=? AND course_id=?");
    $d->bind_param("ii", $tid, $cid); $d->execute();
    $msg = "Topic deleted.";
}

// ── ADD RESOURCE
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['add_resource'])) {
    $rt  = trim($_POST['title']);
    $url = trim($_POST['resource_url']);
    $typ = $_POST['resource_type'];
    if (strlen($rt)>=2 && strlen($url)>=5) {
        $s = $conn->prepare("INSERT INTO course_resources (course_id, title, resource_url, resource_type, added_by) VALUES (?,?,?,?,?)");
        $s->bind_param("isssi", $cid, $rt, $url, $typ, $uid);
        $s->execute();
        $msg = "Resource added!";
    } else { $err = "Title and URL required."; }
}

// ── DELETE RESOURCE
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['delete_resource'])) {
    $rid = (int)$_POST['resource_id'];
    $d = $conn->prepare("DELETE FROM course_resources WHERE id=? AND course_id=?");
    $d->bind_param("ii", $rid, $cid); $d->execute();
    $msg = "Resource deleted.";
}

// ── ADD ANNOUNCEMENT
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['add_announcement'])) {
    $at  = trim($_POST['ann_title']);
    $am  = trim($_POST['ann_message']);
    if (strlen($at)>=2 && strlen($am)>=5) {
        $s = $conn->prepare("INSERT INTO course_announcements (course_id, instructor_id, title, message) VALUES (?,?,?,?)");
        $s->bind_param("iiss", $cid, $uid, $at, $am);
        $s->execute();
        $msg = "Announcement posted!";
    } else { $err = "Title and message required."; }
}

// ── DELETE ANNOUNCEMENT
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['delete_announcement'])) {
    $aid = (int)$_POST['ann_id'];
    $d = $conn->prepare("DELETE FROM course_announcements WHERE id=? AND course_id=?");
    $d->bind_param("ii", $aid, $cid); $d->execute();
    $msg = "Announcement deleted.";
}

// ── ADD QUIZ QUESTION
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['add_question'])) {
    $q   = trim($_POST['question']);
    $oa  = trim($_POST['option_a']);
    $ob  = trim($_POST['option_b']);
    $oc  = trim($_POST['option_c']);
    $od  = trim($_POST['option_d']);
    $ans = strtoupper(trim($_POST['correct_answer']));
    if (strlen($q)>=5 && in_array($ans,['A','B','C','D'])) {
        $s = $conn->prepare("INSERT INTO quiz_questions (course_id, question, option_a, option_b, option_c, option_d, correct_answer) VALUES (?,?,?,?,?,?,?)");
        $s->bind_param("issssss", $cid, $q, $oa, $ob, $oc, $od, $ans);
        $s->execute();
        $msg = "Question added!";
    } else { $err = "Fill all fields and select correct answer."; }
}

// ── DELETE QUESTION
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['delete_question'])) {
    $qid = (int)$_POST['question_id'];
    $d = $conn->prepare("DELETE FROM quiz_questions WHERE id=? AND course_id=?");
    $d->bind_param("ii", $qid, $cid); $d->execute();
    $msg = "Question deleted.";
}

// Fetch data
$topics        = $conn->query("SELECT * FROM course_topics WHERE course_id=$cid ORDER BY sort_order, week_number, id")->fetch_all(MYSQLI_ASSOC);
$resources     = $conn->query("SELECT * FROM course_resources WHERE course_id=$cid ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
$announcements = $conn->query("SELECT * FROM course_announcements WHERE course_id=$cid ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
$questions     = $conn->query("SELECT * FROM quiz_questions WHERE course_id=$cid ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$resourceIcons = ['pdf'=>'📄','link'=>'🔗','doc'=>'📝','video'=>'🎬','zip'=>'📦'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage: <?= htmlspecialchars($course['title']) ?> — LearnForge Instructor</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.manage-page{padding-top:64px;min-height:100vh;}
.manage-header{padding:32px 40px 24px;border-bottom:1px solid var(--border);}
.manage-header h1{font-size:1.4rem;margin-bottom:4px;}
.manage-header p{color:var(--sub);font-size:.87rem;}
.manage-body{max-width:900px;margin:0 auto;padding:32px 24px 60px;}

/* TABS */
.mtabs{display:flex;gap:4px;border-bottom:1px solid var(--border);margin-bottom:24px;flex-wrap:wrap;}
.mtab{padding:11px 18px;font-family:'Outfit',sans-serif;font-size:.85rem;font-weight:600;color:var(--sub);background:none;border:none;border-bottom:2px solid transparent;cursor:pointer;transition:color .2s,border-color .2s;display:flex;align-items:center;gap:6px;white-space:nowrap;}
.mtab:hover{color:var(--text);}
.mtab.active{color:var(--text);border-bottom-color:var(--green);}
.mtab-pane{display:none;}
.mtab-pane.active{display:block;}

/* FORM CARDS */
.form-card{background:var(--bg-card);border:1px solid var(--border);border-radius:13px;padding:22px;margin-bottom:20px;}
.form-card h3{font-size:.92rem;font-weight:700;margin-bottom:16px;display:flex;align-items:center;gap:7px;}
.frow{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.field{margin-bottom:13px;}
.field label{display:block;font-size:.72rem;font-weight:700;color:var(--sub);text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px;}
.field input,.field select,.field textarea{width:100%;padding:10px 13px;background:var(--bg-input);border:1.5px solid var(--border);border-radius:8px;color:var(--text);font-family:'Outfit',sans-serif;font-size:.9rem;outline:none;transition:border-color .2s;}
.field input:focus,.field select:focus,.field textarea:focus{border-color:var(--cyan);}
.field select{cursor:pointer;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath fill='%234b6080' d='M8 11L2 5h12z'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;background-size:11px;padding-right:34px;background-color:var(--bg-input);}
.field select option{background:var(--bg-card);}
.field textarea{resize:vertical;min-height:80px;}
.btn-add{padding:10px 20px;background:linear-gradient(135deg,var(--green),var(--cyan));color:#fff;border:none;border-radius:8px;font-family:'Outfit',sans-serif;font-weight:700;font-size:.88rem;cursor:pointer;transition:opacity .2s;}
.btn-add:hover{opacity:.88;}

/* LIST ITEMS */
.list-item{display:flex;align-items:flex-start;gap:12px;padding:12px 14px;background:var(--bg-input);border:1px solid var(--border);border-radius:10px;margin-bottom:8px;}
.list-item-body{flex:1;}
.list-item-title{font-size:.88rem;font-weight:700;margin-bottom:2px;}
.list-item-sub{font-size:.78rem;color:var(--sub);}
.btn-del{padding:5px 12px;background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.25);color:#f87171;border-radius:6px;font-size:.75rem;font-weight:700;cursor:pointer;flex-shrink:0;transition:background .2s;}
.btn-del:hover{background:rgba(248,113,113,.2);}
.week-badge{display:inline-block;padding:2px 9px;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.25);color:var(--green);border-radius:20px;font-size:.68rem;font-weight:700;margin-right:6px;}
.type-badge{display:inline-block;padding:2px 8px;background:rgba(6,182,212,.1);border:1px solid rgba(6,182,212,.25);color:var(--cyan);border-radius:20px;font-size:.68rem;font-weight:700;}
.correct-badge{display:inline-block;padding:2px 9px;background:rgba(16,185,129,.1);border:1px solid rgba(16,185,129,.25);color:var(--green);border-radius:20px;font-size:.68rem;font-weight:700;}
.empty-msg{text-align:center;padding:30px;color:var(--muted);font-size:.85rem;}

.alert-s{background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.25);color:#6ee7b7;padding:10px 14px;border-radius:8px;font-size:.86rem;margin-bottom:16px;}
.alert-e{background:rgba(231,76,60,.08);border:1px solid rgba(231,76,60,.25);color:#ff8a80;padding:10px 14px;border-radius:8px;font-size:.86rem;margin-bottom:16px;}

.options-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
.opt-label{display:flex;align-items:center;gap:7px;font-size:.75rem;font-weight:700;color:var(--sub);text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;}

@media(max-width:600px){.frow,.options-grid{grid-template-columns:1fr}.manage-header,.manage-body{padding-left:16px;padding-right:16px}}
</style>
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <div class="nav-right">
    <a href="dashboard.php" class="nav-link">← Dashboard</a>
    <a href="../courses/course_detail.php?id=<?= $cid ?>" class="nav-link" target="_blank">Preview ↗</a>
    <a href="../auth/logout.php" class="nav-link nav-cta">Logout</a>
  </div>
</nav>

<div class="manage-page">
  <div class="manage-header">
    <h1>📚 <?= htmlspecialchars($course['title']) ?></h1>
    <p>Manage curriculum, resources, announcements, and quiz for this course.</p>
  </div>

  <div class="manage-body">
    <?php if($msg): ?><div class="alert-s">✅ <?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if($err): ?><div class="alert-e">⚠️ <?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="mtabs">
      <button class="mtab active" onclick="switchMTab('curriculum',this)">📋 Curriculum <span style="background:var(--green);color:#fff;padding:1px 7px;border-radius:9px;font-size:.65rem;"><?= count($topics) ?></span></button>
      <button class="mtab" onclick="switchMTab('resources',this)">📁 Resources <span style="background:var(--cyan);color:#fff;padding:1px 7px;border-radius:9px;font-size:.65rem;"><?= count($resources) ?></span></button>
      <button class="mtab" onclick="switchMTab('announce',this)">📢 Announcements <span style="background:#f39c12;color:#fff;padding:1px 7px;border-radius:9px;font-size:.65rem;"><?= count($announcements) ?></span></button>
      <button class="mtab" onclick="switchMTab('quiz',this)">🧠 Quiz <span style="background:#6366f1;color:#fff;padding:1px 7px;border-radius:9px;font-size:.65rem;"><?= count($questions) ?>Q</span></button>
    </div>

    <!-- ═══ CURRICULUM ═══ -->
    <div class="mtab-pane active" id="mtab-curriculum">
      <div class="form-card">
        <h3>➕ Add Topic / Lesson</h3>
        <form method="POST">
          <input type="hidden" name="add_topic" value="1">
          <div class="frow">
            <div class="field"><label>Week Number</label><input type="number" name="week_number" value="1" min="1" max="52" required></div>
            <div class="field"><label>Topic Title</label><input type="text" name="title" placeholder="e.g. Introduction to Variables" required></div>
          </div>
          <div class="field"><label>Description <span style="color:var(--muted);font-weight:400;text-transform:none;">(optional)</span></label>
            <textarea name="description" placeholder="What will students learn in this topic?"></textarea></div>
          <button type="submit" class="btn-add">➕ Add Topic</button>
        </form>
      </div>

      <?php if(count($topics)>0):
        $weeks=[];
        foreach($topics as $t) $weeks[$t['week_number']][]=$t;
        ksort($weeks);
        foreach($weeks as $week=>$wt): ?>
        <div style="font-size:.72rem;font-weight:800;color:var(--green);text-transform:uppercase;letter-spacing:.1em;margin:16px 0 8px;display:flex;align-items:center;gap:7px;">
          Week <?= $week ?><span style="flex:1;height:1px;background:rgba(16,185,129,.2);display:block;"></span>
        </div>
        <?php foreach($wt as $t): ?>
        <div class="list-item">
          <div class="list-item-body">
            <div class="list-item-title"><?= htmlspecialchars($t['title']) ?></div>
            <?php if(!empty($t['description'])): ?>
            <div class="list-item-sub"><?= htmlspecialchars(mb_substr($t['description'],0,100)) ?>...</div>
            <?php endif; ?>
          </div>
          <form method="POST" onsubmit="return confirm('Delete this topic?')">
            <input type="hidden" name="delete_topic" value="1">
            <input type="hidden" name="topic_id" value="<?= $t['id'] ?>">
            <button type="submit" class="btn-del">🗑 Delete</button>
          </form>
        </div>
        <?php endforeach; endforeach; ?>
      <?php else: ?>
        <div class="empty-msg">No topics yet. Add your first curriculum topic above.</div>
      <?php endif; ?>
    </div>

    <!-- ═══ RESOURCES ═══ -->
    <div class="mtab-pane" id="mtab-resources">
      <div class="form-card">
        <h3>➕ Add Resource</h3>
        <form method="POST">
          <input type="hidden" name="add_resource" value="1">
          <div class="frow">
            <div class="field"><label>Resource Title</label><input type="text" name="title" placeholder="e.g. Week 1 Notes PDF" required></div>
            <div class="field"><label>Type</label>
              <select name="resource_type">
                <option value="pdf">📄 PDF Document</option>
                <option value="link">🔗 External Link</option>
                <option value="doc">📝 Word Document</option>
                <option value="video">🎬 Video Link</option>
                <option value="zip">📦 ZIP File</option>
              </select>
            </div>
          </div>
          <div class="field"><label>URL / Link</label><input type="url" name="resource_url" placeholder="https://drive.google.com/..." required></div>
          <button type="submit" class="btn-add">➕ Add Resource</button>
        </form>
      </div>

      <?php if(count($resources)>0):
        foreach($resources as $r): ?>
        <div class="list-item">
          <div style="font-size:1.3rem;"><?= $resourceIcons[$r['resource_type']]??'📎' ?></div>
          <div class="list-item-body">
            <div class="list-item-title"><?= htmlspecialchars($r['title']) ?></div>
            <div class="list-item-sub">
              <span class="type-badge"><?= strtoupper($r['resource_type']) ?></span>
              <a href="<?= htmlspecialchars($r['resource_url']) ?>" target="_blank" style="color:var(--cyan);font-size:.74rem;text-decoration:none;margin-left:6px;">View link ↗</a>
            </div>
          </div>
          <form method="POST" onsubmit="return confirm('Delete this resource?')">
            <input type="hidden" name="delete_resource" value="1">
            <input type="hidden" name="resource_id" value="<?= $r['id'] ?>">
            <button type="submit" class="btn-del">🗑 Delete</button>
          </form>
        </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-msg">No resources yet. Add PDFs, links, or docs above.</div>
      <?php endif; ?>
    </div>

    <!-- ═══ ANNOUNCEMENTS ═══ -->
    <div class="mtab-pane" id="mtab-announce">
      <div class="form-card">
        <h3>📢 Post Announcement</h3>
        <form method="POST">
          <input type="hidden" name="add_announcement" value="1">
          <div class="field"><label>Title</label><input type="text" name="ann_title" placeholder="e.g. Week 3 materials uploaded!" required></div>
          <div class="field"><label>Message</label><textarea name="ann_message" placeholder="Write your announcement here..." required></textarea></div>
          <button type="submit" class="btn-add">📢 Post Announcement</button>
        </form>
      </div>

      <?php if(count($announcements)>0):
        foreach($announcements as $a): ?>
        <div class="list-item" style="border-left:3px solid var(--green);border-radius:0 10px 10px 0;">
          <div class="list-item-body">
            <div class="list-item-title">📢 <?= htmlspecialchars($a['title']) ?></div>
            <div class="list-item-sub" style="margin-top:4px;"><?= htmlspecialchars(mb_substr($a['message'],0,120)) ?><?= mb_strlen($a['message'])>120?'...':'' ?></div>
            <div style="font-size:.7rem;color:var(--muted);margin-top:5px;"><?= date('d M Y H:i', strtotime($a['created_at'])) ?></div>
          </div>
          <form method="POST" onsubmit="return confirm('Delete this announcement?')">
            <input type="hidden" name="delete_announcement" value="1">
            <input type="hidden" name="ann_id" value="<?= $a['id'] ?>">
            <button type="submit" class="btn-del">🗑</button>
          </form>
        </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-msg">No announcements yet. Post updates for your students.</div>
      <?php endif; ?>
    </div>

    <!-- ═══ QUIZ ═══ -->
    <div class="mtab-pane" id="mtab-quiz">
      <div class="form-card">
        <h3>🧠 Add Quiz Question</h3>
        <form method="POST">
          <input type="hidden" name="add_question" value="1">
          <div class="field"><label>Question</label><textarea name="question" placeholder="e.g. What is the output of print(2+3) in Python?" required></textarea></div>
          <div class="options-grid">
            <div class="field"><div class="opt-label">🅐 Option A</div><input type="text" name="option_a" placeholder="Option A" required></div>
            <div class="field"><div class="opt-label">🅑 Option B</div><input type="text" name="option_b" placeholder="Option B" required></div>
            <div class="field"><div class="opt-label">🅒 Option C</div><input type="text" name="option_c" placeholder="Option C" required></div>
            <div class="field"><div class="opt-label">🅓 Option D</div><input type="text" name="option_d" placeholder="Option D" required></div>
          </div>
          <div class="field"><label>Correct Answer</label>
            <select name="correct_answer" required>
              <option value="">— Select correct option —</option>
              <option value="A">A</option>
              <option value="B">B</option>
              <option value="C">C</option>
              <option value="D">D</option>
            </select>
          </div>
          <button type="submit" class="btn-add">🧠 Add Question</button>
        </form>
      </div>

      <?php if(count($questions)>0):
        foreach($questions as $qi=>$q): ?>
        <div class="list-item">
          <div style="width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;color:#fff;flex-shrink:0;"><?= $qi+1 ?></div>
          <div class="list-item-body">
            <div class="list-item-title"><?= htmlspecialchars($q['question']) ?></div>
            <div class="list-item-sub" style="margin-top:5px;display:flex;gap:6px;flex-wrap:wrap;">
              <span>A: <?= htmlspecialchars($q['option_a']) ?></span>
              <span style="color:var(--muted);">·</span>
              <span>B: <?= htmlspecialchars($q['option_b']) ?></span>
              <span style="color:var(--muted);">·</span>
              <span>C: <?= htmlspecialchars($q['option_c']) ?></span>
              <span style="color:var(--muted);">·</span>
              <span>D: <?= htmlspecialchars($q['option_d']) ?></span>
            </div>
            <div style="margin-top:5px;"><span class="correct-badge">✓ Answer: <?= $q['correct_answer'] ?></span></div>
          </div>
          <form method="POST" onsubmit="return confirm('Delete this question?')">
            <input type="hidden" name="delete_question" value="1">
            <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
            <button type="submit" class="btn-del">🗑</button>
          </form>
        </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-msg">No quiz questions yet. Add MCQ questions above.</div>
      <?php endif; ?>
    </div>

  </div>
</div>

<script>
function switchMTab(id, btn) {
  document.querySelectorAll('.mtab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.mtab').forEach(b => b.classList.remove('active'));
  document.getElementById('mtab-' + id).classList.add('active');
  btn.classList.add('active');
}
</script>
</body>
</html>