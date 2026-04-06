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

$cert_no    = $data['cert_number'] ?? 'LF-'.strtoupper(substr(md5($uid.'-'.$cid),0,8));
$issued     = $data['issued_at'] ? date('d F Y', strtotime($data['issued_at'])) : date('d F Y');
$inst       = $data['instructor_name'] ?? 'LearnForge Expert';

// Generate verify URL and QR code
$protocol   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$verify_url = $protocol . '://' . $_SERVER['HTTP_HOST'] . '/skill-academy/certificate/verify.php?id=' . urlencode($cert_no);
$qr_url     = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&color=0f766e&data=' . urlencode($verify_url);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>🏆 Certificate — <?= htmlspecialchars($data['title']) ?> | LearnForge</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,600;0,700;0,900;1,400&family=Outfit:wght@300;400;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{background:#f0f4f8;font-family:'Outfit',sans-serif;min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:28px 20px;}

.actions{display:flex;gap:12px;margin-bottom:26px;flex-wrap:wrap;justify-content:center;}

.btn-download{
  padding:12px 28px;
  background:linear-gradient(135deg,#10b981,#06b6d4);
  color:#fff;border:none;border-radius:9px;
  font-weight:700;font-size:.95rem;cursor:pointer;
  transition:opacity .2s,transform .2s;
  box-shadow:0 4px 14px rgba(16,185,129,.3);
  display:flex;align-items:center;gap:8px;
}
.btn-download:hover{opacity:.88;transform:translateY(-1px);}
.btn-download:disabled{opacity:.5;cursor:not-allowed;transform:none;}

.btn-print{
  padding:12px 22px;
  background:#fff;color:#374151;
  border:1px solid #d1d5db;border-radius:9px;
  font-weight:600;font-size:.9rem;cursor:pointer;
  transition:background .2s;
  display:flex;align-items:center;gap:7px;
}
.btn-print:hover{background:#f3f4f6;}

.btn-back{
  padding:12px 20px;background:#fff;color:#374151;
  border:1px solid #d1d5db;border-radius:9px;
  text-decoration:none;font-weight:600;font-size:.9rem;
  display:flex;align-items:center;gap:7px;
  transition:background .2s;
}
.btn-back:hover{background:#f3f4f6;}

.loading-msg{
  font-size:.82rem;color:#6b7280;margin-top:8px;
  display:none;text-align:center;
}

/* ── CERTIFICATE ── */
#certificateCanvas{
  width:900px;
  background:#fff;
  position:relative;overflow:hidden;
  box-shadow:0 20px 60px rgba(0,0,0,.15);
}

.cert-left-band{position:absolute;top:0;left:0;bottom:0;width:16px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}
.cert-right-band{position:absolute;top:0;right:0;bottom:0;width:16px;background:linear-gradient(180deg,#0f766e,#0891b2,#0f766e);}
.cert-accent-top{position:absolute;top:0;left:16px;right:16px;height:5px;background:linear-gradient(90deg,#0f766e,#0891b2,#0f766e);}
.cert-accent-bot{position:absolute;bottom:0;left:16px;right:16px;height:5px;background:linear-gradient(90deg,#0f766e,#0891b2,#0f766e);}
.cert-border-outer{position:absolute;inset:24px;border:2px solid #0f766e;pointer-events:none;}
.cert-border-inner{position:absolute;inset:30px;border:0.5px solid rgba(15,118,110,.3);pointer-events:none;}

.corner-d{position:absolute;width:16px;height:16px;background:#0f766e;transform:rotate(45deg);}
.cd-tl{top:18px;left:18px;}
.cd-tr{top:18px;right:18px;}
.cd-bl{bottom:18px;left:18px;}
.cd-br{bottom:18px;right:18px;}

.cert-bg-dots{
  position:absolute;inset:0;
  background-image:radial-gradient(circle,rgba(15,118,110,.03) 1px,transparent 1px);
  background-size:26px 26px;
}

.cert-wm{
  position:absolute;top:50%;left:50%;
  transform:translate(-50%,-50%) rotate(-28deg);
  font-size:80px;font-weight:900;
  color:rgba(15,118,110,.04);
  white-space:nowrap;pointer-events:none;user-select:none;
  font-family:'Playfair Display',serif;letter-spacing:.05em;
}

.cert-body{
  position:relative;z-index:2;
  padding:52px 80px 44px;
  display:flex;flex-direction:column;align-items:center;
  min-height:600px;
}

.cert-logo-row{display:flex;align-items:center;justify-content:center;gap:16px;margin-bottom:6px;}
.cert-logo-badge{
  width:58px;height:58px;
  background:linear-gradient(135deg,#0f766e,#0891b2);
  border-radius:15px;
  display:flex;align-items:center;justify-content:center;
  font-size:1.8rem;
  box-shadow:0 4px 16px rgba(15,118,110,.35);
}
.cert-org-name{font-family:'Playfair Display',serif;font-size:1.65rem;font-weight:700;color:#0f766e;}
.cert-tagline{font-size:.65rem;color:#6b7280;letter-spacing:.18em;text-transform:uppercase;margin-top:2px;}

.cert-div{display:flex;align-items:center;gap:12px;width:100%;margin:16px 0;}
.cert-div-l{flex:1;height:1px;background:linear-gradient(90deg,transparent,#0f766e);}
.cert-div-r{flex:1;height:1px;background:linear-gradient(90deg,#0f766e,transparent);}
.cert-div-d{width:10px;height:10px;background:#0f766e;transform:rotate(45deg);flex-shrink:0;}

.cert-main-title{
  font-family:'Playfair Display',serif;
  font-size:2.2rem;font-weight:900;
  color:#111827;letter-spacing:.06em;
  text-transform:uppercase;margin-bottom:14px;
  text-align:center;
}

.cert-presented{font-size:.78rem;color:#6b7280;letter-spacing:.12em;text-transform:uppercase;margin-bottom:10px;}

.cert-name{
  font-family:'Playfair Display',serif;
  font-size:3rem;font-weight:700;
  color:#0f766e;margin:8px 0 16px;
  letter-spacing:.02em;text-align:center;
}

.cert-for-text{font-size:.78rem;color:#6b7280;letter-spacing:.1em;text-transform:uppercase;margin-bottom:8px;}

.cert-course-title{
  font-family:'Outfit',sans-serif;
  font-size:1.4rem;font-weight:800;
  color:#1e40af;margin-bottom:5px;text-align:center;
}

.cert-meta{font-size:.78rem;color:#6b7280;margin-bottom:4px;}
.cert-inst{font-size:.82rem;color:#374151;margin-bottom:4px;}
.cert-inst strong{color:#0f766e;}

.cert-footer{
  display:flex;justify-content:space-between;align-items:center;
  width:100%;margin-top:auto;
  padding-top:20px;border-top:1px solid rgba(15,118,110,.2);
}

.cfi{text-align:center;}
.cfi-label{font-size:.6rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.1em;margin-bottom:4px;}
.cfi-val{font-size:.84rem;font-weight:700;color:#374151;}

.cert-seal{
  width:80px;height:80px;border-radius:50%;
  background:linear-gradient(135deg,#0f766e,#0891b2);
  display:flex;align-items:center;justify-content:center;
  font-size:1.9rem;
  box-shadow:0 4px 18px rgba(15,118,110,.4);
  margin:0 auto 5px;
}

.cert-sig{text-align:center;}
.cert-sig-name{font-family:'Playfair Display',serif;font-size:1rem;color:#0f766e;font-style:italic;margin-bottom:4px;}
.cert-sig-line{width:130px;height:1px;background:#374151;margin:0 auto 4px;}
.cert-sig-title{font-size:.62rem;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;}

@media print{
  body{background:#fff;padding:0;}
  .actions,.loading-msg{display:none !important;}
  #certificateCanvas{box-shadow:none;width:100%;}
  @page{size:A4 landscape;margin:0;}
}
</style>
</head>
<body>

<div class="actions">
  <button class="btn-download" id="downloadBtn" onclick="downloadPDF()">
    ⬇️ Download Certificate
  </button>
  <button class="btn-print" onclick="window.print()">🖨️ Print</button>
  <a href="../courses/course_detail.php?id=<?= $cid ?>" class="btn-back">← Back to Course</a>
  <a href="../dashboard/dashboard.php" class="btn-back">📊 Dashboard</a>
</div>
<div class="loading-msg" id="loadingMsg">⏳ Generating your certificate... please wait.</div>

<!-- CERTIFICATE -->
<div id="certificateCanvas">
  <div class="cert-bg-dots"></div>
  <div class="cert-wm">LEARNFORGE</div>
  <div class="cert-left-band"></div>
  <div class="cert-right-band"></div>
  <div class="cert-accent-top"></div>
  <div class="cert-accent-bot"></div>
  <div class="cert-border-outer"></div>
  <div class="cert-border-inner"></div>
  <div class="corner-d cd-tl"></div>
  <div class="corner-d cd-tr"></div>
  <div class="corner-d cd-bl"></div>
  <div class="corner-d cd-br"></div>

  <div class="cert-body">

    <div class="cert-logo-row">
      <div class="cert-logo-badge">🔥</div>
      <div>
        <div class="cert-org-name">LearnForge</div>
        <div class="cert-tagline">Excellence in Professional Development</div>
      </div>
    </div>

    <div class="cert-div">
      <div class="cert-div-l"></div><div class="cert-div-d"></div><div class="cert-div-r"></div>
    </div>

    <div class="cert-main-title">Certificate of Completion</div>

    <div class="cert-presented">This certificate is proudly presented to</div>
    <div class="cert-name"><?= htmlspecialchars($data['student_name']) ?></div>
    <div class="cert-for-text">for successfully completing the course</div>
    <div class="cert-course-title"><?= htmlspecialchars($data['title']) ?></div>
    <div class="cert-meta">Duration: <?= htmlspecialchars($data['duration']??'3 Months') ?> &middot; Level: <?= htmlspecialchars($data['level']??'Beginner') ?></div>
    <div class="cert-inst">Instructed by: <strong><?= htmlspecialchars($inst) ?></strong></div>

    <div class="cert-div" style="margin-bottom:0;">
      <div class="cert-div-l"></div><div class="cert-div-d"></div><div class="cert-div-r"></div>
    </div>

    <div class="cert-footer">
      <div class="cfi" style="text-align:left;flex:1;">
        <div class="cfi-label">Certificate No.</div>
        <div class="cfi-val" style="font-family:'Courier New',monospace;color:#0f766e;font-size:.9rem;"><?= htmlspecialchars($cert_no) ?></div>
        <div class="cfi-label" style="margin-top:8px;">Date of Completion</div>
        <div class="cfi-val"><?= $issued ?></div>
      </div>

      <!-- QR CODE — centered, equal width column -->
      <div class="cfi" style="text-align:center;flex:1;">
        <img src="<?= $qr_url ?>" alt="Verify Certificate" width="140" height="140"
             style="border-radius:8px;border:2px solid rgba(15,118,110,.25);padding:6px;background:#fff;display:block;margin:0 auto;">
        <div class="cfi-label" style="margin-top:6px;">Scan to Verify</div>
        <div style="font-size:.55rem;color:#9ca3af;margin-top:2px;font-family:'Courier New',monospace;"><?= htmlspecialchars($cert_no) ?></div>
      </div>

      <div class="cfi cert-sig" style="text-align:right;flex:1;">
        <div class="cert-sig-name"><?= htmlspecialchars($inst) ?></div>
        <div class="cert-sig-line"></div>
        <div class="cfi-val"><?= htmlspecialchars($inst) ?></div>
        <div class="cert-sig-title">Course Instructor &middot; LearnForge</div>
      </div>
    </div>

  </div>
</div>

<script>
async function downloadPDF() {
  const btn = document.getElementById('downloadBtn');
  const msg = document.getElementById('loadingMsg');

  btn.disabled = true;
  btn.textContent = '⏳ Generating...';
  msg.style.display = 'block';

  try {
    const { jsPDF } = window.jspdf;
    const el = document.getElementById('certificateCanvas');

    const canvas = await html2canvas(el, {
      scale: 2,
      useCORS: true,
      allowTaint: true,
      backgroundColor: '#ffffff',
      logging: false
    });

    const imgData = canvas.toDataURL('image/jpeg', 0.95);

    // A4 landscape
    const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
    const pdfW = pdf.internal.pageSize.getWidth();
    const pdfH = pdf.internal.pageSize.getHeight();

    pdf.addImage(imgData, 'JPEG', 0, 0, pdfW, pdfH);
    pdf.save('LearnForge_Certificate_<?= preg_replace('/[^a-zA-Z0-9_]/', '_', $data['student_name']) ?>_<?= preg_replace('/[^a-zA-Z0-9_]/', '_', $data['title']) ?>.pdf');

  } catch(e) {
    alert('Download failed. Please use Print → Save as PDF instead.');
    console.error(e);
  } finally {
    btn.disabled = false;
    btn.innerHTML = '⬇️ Download Certificate';
    msg.style.display = 'none';
  }
}
</script>
</body>
</html>