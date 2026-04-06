<?php
/**
 * LearnForge — Public Certificate Verification
 * URL: /certificate/verify.php?id=LF-XXXX-XXXX
 * Anyone (employer, institution) can verify a certificate here.
 */
include '../db.php';

$cert_id = strtoupper(trim($_GET['id'] ?? ''));
$cert_id = preg_replace('/[^A-Z0-9\-]/', '', $cert_id);
$result  = null;
$error   = '';

if ($cert_id) {
    $stmt = $conn->prepare("
        SELECT cert.cert_number, cert.issued_at, cert.verified_count,
               u.name    AS student_name,
               c.title   AS course_title,
               c.duration, c.level,
               ins.name  AS instructor_name
        FROM certificates cert
        JOIN users u    ON u.id   = cert.user_id
        JOIN courses c  ON c.id   = cert.course_id
        LEFT JOIN users ins ON ins.id = c.instructor_id
        WHERE cert.cert_number = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $cert_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if ($result) {
        // Log this verification
        $log = $conn->prepare("INSERT INTO cert_verifications (cert_number, verified_ip) VALUES (?,?)");
        $ip  = $_SERVER['REMOTE_ADDR'];
        $log->bind_param("ss", $cert_id, $ip);
        $log->execute();
    } else {
        $error = "No certificate found with ID: " . htmlspecialchars($cert_id);
    }
}

$verify_url = 'http://' . $_SERVER['HTTP_HOST'] . '/skill-academy/certificate/verify.php?id=' . urlencode($cert_id);
$qr_url     = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=' . urlencode($verify_url);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify Certificate — LearnForge</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Nunito:wght@400;600&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Outfit',sans-serif;background:#f1f5f9;min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:40px 20px;}

.brand{display:flex;align-items:center;gap:10px;margin-bottom:30px;text-decoration:none;}
.brand-icon{width:44px;height:44px;background:linear-gradient(135deg,#0f766e,#0891b2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.4rem;}
.brand-name{font-size:1.3rem;font-weight:800;color:#0f766e;}

.card{background:#fff;border-radius:16px;padding:36px;max-width:620px;width:100%;box-shadow:0 4px 24px rgba(0,0,0,.08);}
.card h1{font-size:1.25rem;font-weight:700;margin-bottom:5px;color:#111;}
.card .sub{font-size:.86rem;color:#6b7280;margin-bottom:22px;}

.search-row{display:flex;gap:10px;margin-bottom:22px;}
.search-row input{
  flex:1;padding:11px 14px;
  background:#f9fafb;border:1.5px solid #e5e7eb;
  border-radius:9px;font-family:'Outfit',sans-serif;font-size:.92rem;
  outline:none;transition:border-color .2s;
  text-transform:uppercase;letter-spacing:.04em;
}
.search-row input:focus{border-color:#0f766e;}
.search-row input::placeholder{text-transform:none;letter-spacing:normal;color:#9ca3af;}
.btn-verify{
  padding:11px 22px;
  background:linear-gradient(135deg,#0f766e,#0891b2);
  color:#fff;border:none;border-radius:9px;
  font-weight:700;font-size:.9rem;cursor:pointer;
  white-space:nowrap;transition:opacity .2s;
}
.btn-verify:hover{opacity:.88;}

/* VALID */
.cert-valid{background:linear-gradient(135deg,#f0fdf4,#ecfdf5);border:2px solid #10b981;border-radius:14px;padding:26px;}
.valid-header{display:flex;align-items:center;gap:12px;margin-bottom:20px;}
.valid-tick{width:44px;height:44px;border-radius:50%;background:#10b981;display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0;}
.valid-title{font-size:1.05rem;font-weight:800;color:#065f46;}
.valid-sub{font-size:.8rem;color:#6b7280;margin-top:2px;}

.cert-num-box{background:#fff;border:1px solid #d1fae5;border-radius:9px;padding:11px 16px;text-align:center;margin-bottom:18px;}
.cert-num{font-family:'Courier New',monospace;font-size:1.15rem;font-weight:700;color:#0f766e;letter-spacing:.1em;}
.cert-num-lbl{font-size:.68rem;color:#6b7280;margin-top:2px;}

.detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:18px;}
.dfield .dl{font-size:.68rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.07em;margin-bottom:3px;}
.dfield .dv{font-size:.9rem;font-weight:700;color:#111;}

.qr-row{display:flex;align-items:center;gap:16px;background:#fff;border:1px solid #d1fae5;border-radius:10px;padding:14px;}
.qr-row img{width:80px;height:80px;border-radius:6px;flex-shrink:0;}
.qr-info{font-size:.78rem;color:#6b7280;line-height:1.6;}
.qr-info strong{color:#065f46;}

/* INVALID */
.cert-invalid{background:#fef2f2;border:2px solid #f87171;border-radius:14px;padding:24px;text-align:center;}
.inv-icon{font-size:2.5rem;margin-bottom:10px;}
.inv-title{font-size:1.05rem;font-weight:700;color:#991b1b;margin-bottom:6px;}
.inv-sub{font-size:.84rem;color:#6b7280;}

.divider{height:1px;background:#f1f5f9;margin:20px 0;}
.footer-note{font-size:.73rem;color:#9ca3af;text-align:center;margin-top:18px;}

@media(max-width:480px){.detail-grid{grid-template-columns:1fr}.search-row{flex-direction:column}.qr-row{flex-direction:column;text-align:center}}
</style>
</head>
<body>

<a href="../index.php" class="brand">
  <div class="brand-icon">🔥</div>
  <span class="brand-name">LearnForge</span>
</a>

<div class="card">
  <h1>🔍 Certificate Verification</h1>
  <p class="sub">Enter a certificate ID to verify its authenticity. For use by employers and institutions.</p>

  <form method="GET">
    <div class="search-row">
      <input type="text" name="id"
             placeholder="e.g. LF-A3F2-B9C1"
             value="<?= htmlspecialchars($cert_id) ?>"
             maxlength="20" required>
      <button type="submit" class="btn-verify">🔍 Verify</button>
    </div>
  </form>

  <?php if ($result): ?>
  <div class="cert-valid">
    <div class="valid-header">
      <div class="valid-tick">✅</div>
      <div>
        <div class="valid-title">Certificate Verified Successfully</div>
        <div class="valid-sub">This is an authentic LearnForge certificate. Verified <?= (int)$result['verified_count'] ?> time<?= $result['verified_count'] != 1 ? 's' : '' ?>.</div>
      </div>
    </div>

    <div class="cert-num-box">
      <div class="cert-num"><?= htmlspecialchars($result['cert_number']) ?></div>
      <div class="cert-num-lbl">Certificate Number</div>
    </div>

    <div class="detail-grid">
      <div class="dfield"><div class="dl">Certificate Holder</div><div class="dv"><?= htmlspecialchars($result['student_name']) ?></div></div>
      <div class="dfield"><div class="dl">Issue Date</div><div class="dv"><?= date('d M Y', strtotime($result['issued_at'])) ?></div></div>
      <div class="dfield"><div class="dl">Course Completed</div><div class="dv"><?= htmlspecialchars($result['course_title']) ?></div></div>
      <div class="dfield"><div class="dl">Instructor</div><div class="dv"><?= htmlspecialchars($result['instructor_name'] ?? 'LearnForge Expert') ?></div></div>
      <div class="dfield"><div class="dl">Duration</div><div class="dv"><?= htmlspecialchars($result['duration'] ?? '3 Months') ?></div></div>
      <div class="dfield"><div class="dl">Level</div><div class="dv"><?= htmlspecialchars($result['level'] ?? 'Beginner') ?></div></div>
    </div>

    <div class="qr-row">
      <img src="<?= $qr_url ?>" alt="Verification QR Code">
      <div class="qr-info">
        <strong>Scan to verify online</strong><br>
        Share this QR code with employers — it links directly to this verification page.<br><br>
        Issued by <strong>LearnForge</strong> · <?= date('Y') ?>
      </div>
    </div>
  </div>

  <?php elseif ($cert_id && $error): ?>
  <div class="cert-invalid">
    <div class="inv-icon">❌</div>
    <div class="inv-title">Certificate Not Found</div>
    <div class="inv-sub">The ID <strong><?= htmlspecialchars($cert_id) ?></strong> does not match any LearnForge certificate. Please check the ID and try again.</div>
  </div>
  <?php endif; ?>

  <div class="divider"></div>
  <p class="footer-note">This verification service is provided by LearnForge. For support contact <strong>admin@learnforge.com</strong></p>
</div>
</body>
</html>