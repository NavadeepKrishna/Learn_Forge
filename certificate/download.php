<?php
session_start();
include '../db.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['course_id'])) {
    header("Location: ../courses/list.php"); exit();
}

$uid = (int)$_SESSION['user_id'];
$cid = (int)$_GET['course_id'];

$stmt = $conn->prepare("
    SELECT cp.progress, cp.completed, c.title, c.duration, c.level,
           u.name AS student_name,
           ins.name AS instructor_name,
           cert.cert_number, cert.issued_at
    FROM course_progress cp
    JOIN courses c   ON c.id   = cp.course_id
    JOIN users u     ON u.id   = cp.user_id
    LEFT JOIN users ins ON ins.id = c.instructor_id
    LEFT JOIN certificates cert ON cert.user_id=cp.user_id AND cert.course_id=cp.course_id
    WHERE cp.user_id=? AND cp.course_id=? AND cp.completed=1
");
$stmt->bind_param("ii", $uid, $cid);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();

if (!$data) { header("Location: ../courses/course_detail.php?id=$cid"); exit(); }

$cert_no  = $data['cert_number'] ?? 'LF-'.strtoupper(substr(md5($uid.'-'.$cid),0,8));
$issued   = $data['issued_at'] ? date('d F Y', strtotime($data['issued_at'])) : date('d F Y');
$inst     = $data['instructor_name'] ?? 'LearnForge Expert';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>🏆 Certificate — <?= htmlspecialchars($data['title']) ?> | LearnForge</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,600;0,700;0,900;1,400&family=Outfit:wght@300;400;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{background:#f0f4f8;font-family:'Outfit',sans-serif;min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:30px 20px;}

.actions{display:flex;gap:12px;margin-bottom:28px;flex-wrap:wrap;justify-content:center;}
.btn-print{padding:11px 26px;background:linear-gradient(135deg,#10b981,#06b6d4);color:#fff;border:none;border-radius:9px;font-weight:700;font-size:.92rem;cursor:pointer;transition:opacity .2s;box-shadow:0 4px 14px rgba(16,185,129,.3);}
.btn-print:hover{opacity:.88;}
.btn-back{padding:11px 20px;background:#fff;color:#374151;border:1px solid #d1d5db;border-radius:9px;text-decoration:none;font-weight:600;font-size:.9rem;transition:background .2s;}
.btn-back:hover{background:#f9fafb;}

/* CERTIFICATE */
.certificate{width:297mm;min-height:210mm;background:#fff;position:relative;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.15);}

/* Decorative side bands */
.cert-left-band{position:absolute;top:0;left:0;bottom:0;width:14px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}
.cert-right-band{position:absolute;top:0;right:0;bottom:0;width:14px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}

/* Border */
.cert-border{position:absolute;inset:22px;border:1.5px solid #0f766e;pointer-events:none;}
.cert-border-inner{position:absolute;inset:27px;border:0.5px solid rgba(15,118,110,.3);pointer-events:none;}

/* Corner diamonds */
.corner-diamond{position:absolute;width:14px;height:14px;background:#0f766e;transform:rotate(45deg);}
.cd-tl{top:16px;left:16px;}
.cd-tr{top:16px;right:16px;}
.cd-bl{bottom:16px;left:16px;}
.cd-br{bottom:16px;right:16px;}

/* Background pattern */
.cert-bg{position:absolute;inset:0;background-image:radial-gradient(circle,rgba(15,118,110,.035) 1px,transparent 1px);background-size:24px 24px;}

/* Watermark */
.cert-wm{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-28deg);font-size:6rem;font-weight:900;color:rgba(15,118,110,.04);white-space:nowrap;pointer-events:none;user-select:none;font-family:'Playfair Display',serif;letter-spacing:.05em;}

/* Top accent line */
.cert-accent-top{position:absolute;top:0;left:14px;right:14px;height:4px;background:linear-gradient(90deg,#0f766e,#0891b2,#0f766e);}
.cert-accent-bot{position:absolute;bottom:0;left:14px;right:14px;height:4px;background:linear-gradient(90deg,#0f766e,#0891b2,#0f766e);}

.cert-body{position:relative;z-index:2;padding:44px 72px 36px;min-height:210mm;display:flex;flex-direction:column;align-items:center;}

/* Logo row */
.cert-logo-row{display:flex;align-items:center;gap:14px;margin-bottom:4px;}
.cert-logo-badge{width:54px;height:54px;background:linear-gradient(135deg,#0f766e,#0891b2);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.7rem;box-shadow:0 4px 16px rgba(15,118,110,.35);}
.cert-org{font-family:'Playfair Display',serif;font-size:1.55rem;font-weight:700;color:#0f766e;letter-spacing:.02em;}
.cert-tagline{font-size:.62rem;color:#6b7280;letter-spacing:.18em;text-transform:uppercase;}

/* Dividers */
.cert-div{display:flex;align-items:center;gap:10px;width:100%;margin:14px 0;}
.cert-div-line{flex:1;height:1px;background:linear-gradient(90deg,transparent,#0f766e);}
.cert-div-line-r{flex:1;height:1px;background:linear-gradient(90deg,#0f766e,transparent);}
.cert-div-diamond{width:8px;height:8px;background:#0f766e;transform:rotate(45deg);flex-shrink:0;}

/* Main title */
.cert-main-title{font-family:'Playfair Display',serif;font-size:2rem;font-weight:900;color:#111827;letter-spacing:.06em;text-transform:uppercase;margin-bottom:12px;text-align:center;}

.cert-presented{font-size:.75rem;color:#6b7280;letter-spacing:.1em;text-transform:uppercase;margin-bottom:8px;}

.cert-name{font-family:'Playfair Display',serif;font-size:2.9rem;font-weight:700;color:#0f766e;margin:6px 0 14px;letter-spacing:.02em;text-align:center;}

.cert-for-text{font-size:.75rem;color:#6b7280;letter-spacing:.1em;text-transform:uppercase;margin-bottom:7px;}
.cert-course{font-family:'Outfit',sans-serif;font-size:1.3rem;font-weight:800;color:#1e40af;margin-bottom:4px;text-align:center;}
.cert-duration{font-size:.75rem;color:#6b7280;margin-bottom:4px;}

/* Instructor line */
.cert-instructor{font-size:.8rem;color:#374151;margin-bottom:4px;}
.cert-instructor span{font-weight:700;color:#0f766e;}

/* Footer */
.cert-footer{display:flex;justify-content:space-between;align-items:flex-end;width:100%;margin-top:auto;padding-top:18px;border-top:1px solid rgba(15,118,110,.2);}
.cert-footer-item{text-align:center;}
.cfi-label{font-size:.58rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.1em;margin-bottom:4px;}
.cfi-value{font-size:.82rem;font-weight:700;color:#374151;}

/* SEAL */
.cert-seal{width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,#0f766e,#0891b2);display:flex;align-items:center;justify-content:center;font-size:1.8rem;box-shadow:0 4px 18px rgba(15,118,110,.4);margin:0 auto 4px;}

/* Signature line */
.cert-sig{text-align:center;}
.cert-sig-line{width:130px;height:1px;background:#374151;margin:0 auto 4px;}
.cert-sig-name{font-size:.75rem;font-weight:700;color:#374151;}
.cert-sig-title{font-size:.6rem;color:#9ca3af;letter-spacing:.08em;text-transform:uppercase;}

@media print{
  body{background:#fff;padding:0;}
  .actions{display:none;}
  .certificate{width:100%;box-shadow:none;}
  @page{size:A4 landscape;margin:0;}
}
</style>
</head>
<body>

<div class="actions">
  <button class="btn-print" onclick="window.print()">🖨️ Print / Save as PDF</button>
  <a href="../courses/course_detail.php?id=<?= $cid ?>" class="btn-back">← Back to Course</a>
  <a href="../dashboard/dashboard.php" class="btn-back">📊 Dashboard</a>
</div>

<div class="certificate">
  <!-- Structural decorations -->
  <div class="cert-bg"></div>
  <div class="cert-wm">LEARNFORGE</div>
  <div class="cert-left-band"></div>
  <div class="cert-right-band"></div>
  <div class="cert-accent-top"></div>
  <div class="cert-accent-bot"></div>
  <div class="cert-border"></div>
  <div class="cert-border-inner"></div>
  <div class="corner-diamond cd-tl"></div>
  <div class="corner-diamond cd-tr"></div>
  <div class="corner-diamond cd-bl"></div>
  <div class="corner-diamond cd-br"></div>

  <div class="cert-body">

    <!-- Header -->
    <div class="cert-logo-row">
      <div class="cert-logo-badge">🔥</div>
      <div>
        <div class="cert-org">LearnForge</div>
        <div class="cert-tagline">Excellence in Professional Development</div>
      </div>
    </div>

    <div class="cert-div">
      <div class="cert-div-line"></div>
      <div class="cert-div-diamond"></div>
      <div class="cert-div-line-r"></div>
    </div>

    <div class="cert-main-title">Certificate of Completion</div>

    <div class="cert-presented">This certificate is proudly presented to</div>
    <div class="cert-name"><?= htmlspecialchars($data['student_name']) ?></div>
    <div class="cert-for-text">for successfully completing the course</div>
    <div class="cert-course"><?= htmlspecialchars($data['title']) ?></div>
    <div class="cert-duration">Duration: <?= htmlspecialchars($data['duration']??'3 Months') ?> · Level: <?= htmlspecialchars($data['level']??'Beginner') ?></div>
    <div class="cert-instructor">Instructed by: <span><?= htmlspecialchars($inst) ?></span></div>

    <div class="cert-div" style="margin-bottom:0;">
      <div class="cert-div-line"></div>
      <div class="cert-div-diamond"></div>
      <div class="cert-div-line-r"></div>
    </div>

    <!-- Footer -->
    <div class="cert-footer">
      <div class="cert-footer-item" style="text-align:left;">
        <div class="cfi-label">Certificate No.</div>
        <div class="cfi-value" style="font-family:'Courier New',monospace;color:#0f766e;font-size:.9rem;"><?= htmlspecialchars($cert_no) ?></div>
        <div class="cfi-label" style="margin-top:8px;">Date of Completion</div>
        <div class="cfi-value"><?= $issued ?></div>
      </div>

      <div style="text-align:center;">
        <div class="cert-seal">🏆</div>
        <div class="cfi-label">Official Seal</div>
      </div>

      <div class="cert-footer-item" style="text-align:right;">
        <div class="cert-sig">
          <div style="font-family:'Playfair Display',serif;font-size:1.1rem;color:#0f766e;margin-bottom:4px;font-style:italic;"><?= htmlspecialchars($inst) ?></div>
          <div class="cert-sig-line"></div>
          <div class="cert-sig-name"><?= htmlspecialchars($inst) ?></div>
          <div class="cert-sig-title">Course Instructor · LearnForge</div>
        </div>
      </div>
    </div>

  </div>
</div>

</body>
</html>