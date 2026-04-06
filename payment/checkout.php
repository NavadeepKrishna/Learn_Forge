<?php
/**
 * LearnForge — Payment Checkout (Razorpay)
 *
 * SETUP:
 * 1. Sign up at https://razorpay.com → Dashboard → Settings → API Keys
 * 2. Copy your Key ID and Key Secret into the constants below
 * 3. For testing use Test Mode keys — no real money charged
 */
session_start();
include '../db.php';

$base = 'http://' . $_SERVER['HTTP_HOST'] . '/skill-academy';

// ── YOUR RAZORPAY KEYS ────────────────────────────────────
// Get these from https://dashboard.razorpay.com/#/access/apisecurity
define('RAZORPAY_KEY_ID',     'rzp_test_XXXXXXXXXXXXXXXX'); // ← replace this
define('RAZORPAY_KEY_SECRET', 'XXXXXXXXXXXXXXXXXXXXXXXX');  // ← replace this

if (!isset($_SESSION['user_id'])) {
    header("Location: $base/auth/login.php"); exit();
}
if (empty($_GET['course_id']) || !is_numeric($_GET['course_id'])) {
    header("Location: $base/courses/list.php"); exit();
}

$uid = (int)$_SESSION['user_id'];
$cid = (int)$_GET['course_id'];

// Fetch course
$stmt = $conn->prepare("SELECT * FROM courses WHERE id = ? AND is_paid = 1");
$stmt->bind_param("i", $cid); $stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
if (!$course) { header("Location: $base/courses/list.php"); exit(); }

// Already enrolled?
$chk = $conn->prepare("SELECT id FROM enrollments WHERE user_id = ? AND course_id = ?");
$chk->bind_param("ii", $uid, $cid); $chk->execute();
if ($chk->get_result()->num_rows > 0) {
    header("Location: $base/courses/course_detail.php?id=$cid"); exit();
}

// ── HANDLE PAYMENT VERIFICATION (POST from Razorpay) ────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['razorpay_payment_id'])) {
    $order_id   = $_POST['razorpay_order_id']   ?? '';
    $payment_id = $_POST['razorpay_payment_id']  ?? '';
    $signature  = $_POST['razorpay_signature']   ?? '';

    // Verify signature — HMAC SHA256
    $expected = hash_hmac('sha256', $order_id . '|' . $payment_id, RAZORPAY_KEY_SECRET);

    if (hash_equals($expected, $signature)) {
        // ✅ Payment verified — enroll student
        $ins = $conn->prepare("INSERT IGNORE INTO enrollments (user_id, course_id) VALUES (?,?)");
        $ins->bind_param("ii", $uid, $cid); $ins->execute();

        // Reduce slot count safely
        $s2 = $conn->prepare("UPDATE courses SET slots = slots - 1 WHERE id = ? AND slots > 0");
        $s2->bind_param("i", $cid); $s2->execute();

        // Save payment record (iissss + d = use string for amount)
        $amount_str = number_format((float)$course['price'], 2, '.', '');
        $pmt = $conn->prepare("INSERT INTO payments (user_id, course_id, razorpay_order_id, razorpay_payment_id, razorpay_signature, amount, status) VALUES (?,?,?,?,?,?,'paid')");
        $pmt->bind_param("iissss", $uid, $cid, $order_id, $payment_id, $signature, $amount_str);
        $pmt->execute();

        // Award XP for enrollment
        if (class_exists('XP')) {
            XP::award($conn, $uid, XP::ENROLL_XP, 'Enrolled in ' . $course['title']);
        }

        header("Location: $base/courses/course_detail.php?id=$cid&paid=1"); exit();
    } else {
        // ❌ Signature mismatch — payment tampered
        $pay_error = "Payment verification failed. Please contact support.";
    }
}

// ── CREATE RAZORPAY ORDER ────────────────────────────────
$order_id      = '';
$pay_error     = $pay_error ?? '';
$amount_cents  = (int)($course['price'] * 100); // Razorpay uses smallest currency unit (paise)

$ch = curl_init('https://api.razorpay.com/v1/orders');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_USERPWD        => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => json_encode([
        'amount'   => $amount_cents,
        'currency' => 'INR',
        'receipt'  => 'lf_' . $uid . '_' . $cid . '_' . time(),
        'notes'    => ['course_id' => $cid, 'user_id' => $uid]
    ]),
]);
$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch); // Note: curl_close is fine in PHP 8.0 on XAMPP; deprecated only in PHP 8.4+

if ($http_code === 200) {
    $order    = json_decode($response, true);
    $order_id = $order['id'] ?? '';
    if ($order_id) {
        // Save pending payment record
        $amt_str  = number_format((float)$course['price'], 2, '.', '');
        $pmt = $conn->prepare("INSERT INTO payments (user_id, course_id, razorpay_order_id, amount, status) VALUES (?,?,?,?,'pending')");
        $pmt->bind_param("iiss", $uid, $cid, $order_id, $amt_str);
        $pmt->execute();
    }
} else {
    $pay_error = "Could not create payment order. Check your Razorpay API keys in checkout.php.";
}

$student_name  = htmlspecialchars($_SESSION['name'] ?? '');
$student_email = htmlspecialchars($_SESSION['user']['email'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout — <?= htmlspecialchars($course['title']) ?> | LearnForge</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;600&display=swap" rel="stylesheet">
<style>
.checkout-page{padding-top:64px;min-height:100vh;}
.checkout-wrap{max-width:820px;margin:0 auto;padding:36px 24px 60px;display:grid;grid-template-columns:1fr 320px;gap:22px;align-items:flex-start;}
.checkout-card{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;padding:28px;animation:fadeUp .5s ease both;}
@keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}

.order-title{font-size:1.1rem;font-weight:700;margin-bottom:20px;display:flex;align-items:center;gap:8px;}
.price-summary table{width:100%;font-size:.88rem;}
.price-summary td{padding:9px 0;border-bottom:1px solid rgba(31,45,69,.4);}
.price-summary td:last-child{text-align:right;font-weight:700;}
.price-summary tr:last-child td{border-bottom:none;font-size:1rem;color:var(--green);}

.btn-pay{
  width:100%;padding:14px;
  background:linear-gradient(135deg,#f39c12,#e67e22);
  color:#fff;border:none;border-radius:10px;
  font-family:'Outfit',sans-serif;font-weight:800;font-size:1rem;
  cursor:pointer;transition:opacity .2s,transform .2s;
  box-shadow:0 4px 16px rgba(243,156,18,.35);
  margin-top:16px;
}
.btn-pay:hover{opacity:.88;transform:translateY(-1px);}
.btn-pay:disabled{opacity:.5;cursor:not-allowed;transform:none;}

.security-note{display:flex;align-items:center;gap:6px;font-size:.74rem;color:var(--muted);margin-top:10px;justify-content:center;}
.course-summary-box{background:var(--bg-input);border:1px solid var(--border);border-radius:10px;padding:16px;margin-bottom:16px;}
.cs-title{font-size:.92rem;font-weight:700;margin-bottom:4px;}
.cs-meta{font-size:.78rem;color:var(--sub);}

.alert-e{background:rgba(231,76,60,.08);border:1px solid rgba(231,76,60,.25);color:#ff8a80;padding:10px 14px;border-radius:8px;font-size:.86rem;margin-bottom:16px;}
</style>
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <div class="nav-right">
    <a href="../courses/course_detail.php?id=<?= $cid ?>" class="nav-link">← Back to Course</a>
    <a href="../auth/logout.php" class="nav-link nav-cta">Logout</a>
  </div>
</nav>

<div class="checkout-page">
  <div class="checkout-wrap">

    <!-- ORDER SUMMARY -->
    <div class="checkout-card">
      <div class="order-title">🛒 Order Summary</div>

      <?php if ($pay_error): ?>
      <div class="alert-e">⚠️ <?= htmlspecialchars($pay_error) ?></div>
      <?php endif; ?>

      <div class="course-summary-box">
        <div class="cs-title"><?= htmlspecialchars($course['title']) ?></div>
        <div class="cs-meta">
          ⏱ <?= htmlspecialchars($course['duration'] ?? '3 Months') ?> &nbsp;·&nbsp;
          🎓 <?= htmlspecialchars($course['level'] ?? 'Beginner') ?> &nbsp;·&nbsp;
          🏆 Certificate included
        </div>
      </div>

      <div class="price-summary">
        <table>
          <tr><td>Course Price</td><td>₹<?= number_format($course['price'], 2) ?></td></tr>
          <tr><td>GST (18%)</td><td>₹<?= number_format($course['price'] * 0.18, 2) ?></td></tr>
          <tr><td><strong>Total</strong></td><td style="color:var(--green);">₹<?= number_format($course['price'] * 1.18, 2) ?></td></tr>
        </table>
      </div>

      <?php if ($order_id): ?>
      <button class="btn-pay" id="payBtn" onclick="startPayment()">
        🔒 Pay ₹<?= number_format($course['price'], 0) ?> & Enroll
      </button>
      <?php else: ?>
      <button class="btn-pay" disabled>⚠️ Payment unavailable</button>
      <?php endif; ?>

      <div class="security-note">🔒 Secured by Razorpay · 256-bit SSL encryption</div>
    </div>

    <!-- RIGHT: WHAT YOU GET -->
    <div class="checkout-card" style="animation-delay:.1s;">
      <div class="order-title">✅ What you get</div>
      <?php foreach ([
        ['🎓','Full course access'],
        ['📁','All learning resources'],
        ['🧠','Interactive quiz'],
        ['💬','Instructor chat access'],
        ['🏆','Verified certificate'],
        ['♾️','Lifetime access'],
      ] as [$ic,$lbl]): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:8px 0;font-size:.87rem;border-bottom:1px solid rgba(31,45,69,.35);">
        <span style="font-size:1.1rem;"><?= $ic ?></span>
        <span style="color:var(--sub);"><?= $lbl ?></span>
      </div>
      <?php endforeach; ?>

      <div style="margin-top:16px;padding:12px;background:rgba(16,185,129,.06);border:1px solid rgba(16,185,129,.2);border-radius:8px;font-size:.8rem;color:var(--sub);text-align:center;">
        📞 Need help? Email <strong style="color:var(--green);">support@learnforge.com</strong>
      </div>
    </div>

  </div>
</div>

<!-- RAZORPAY SDK -->
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
function startPayment() {
  const btn = document.getElementById('payBtn');
  btn.disabled = true;
  btn.textContent = '⏳ Opening payment...';

  const options = {
    key:         '<?= RAZORPAY_KEY_ID ?>',
    amount:      <?= $amount_cents ?>,
    currency:    'INR',
    name:        'LearnForge',
    description: '<?= addslashes(htmlspecialchars($course['title'])) ?>',
    order_id:    '<?= $order_id ?>',
    image:       '<?= $base ?>/assets/logo.png',

    handler: function(response) {
      // Payment success — POST to server for verification
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = '';
      ['razorpay_payment_id','razorpay_order_id','razorpay_signature'].forEach(key => {
        const inp = document.createElement('input');
        inp.type  = 'hidden';
        inp.name  = key;
        inp.value = response[key];
        form.appendChild(inp);
      });
      document.body.appendChild(form);
      form.submit();
    },

    prefill: {
      name:  '<?= $student_name ?>',
      email: '<?= $student_email ?>'
    },

    theme: { color: '#10b981' },

    modal: {
      ondismiss: function() {
        btn.disabled = false;
        btn.textContent = '🔒 Pay ₹<?= number_format($course['price'], 0) ?> & Enroll';
      }
    }
  };

  try {
    const rzp = new Razorpay(options);
    rzp.on('payment.failed', function(resp) {
      alert('Payment failed: ' + resp.error.description);
      btn.disabled = false;
      btn.textContent = '🔒 Pay ₹<?= number_format($course['price'], 0) ?> & Enroll';
    });
    rzp.open();
  } catch(e) {
    alert('Could not open payment. Please try again.');
    btn.disabled = false;
    btn.textContent = '🔒 Pay ₹<?= number_format($course['price'], 0) ?> & Enroll';
  }
}
</script>
</body>
</html>