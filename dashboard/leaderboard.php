<?php
session_start();
include '../db.php';
include_once '../gamification/xp.php';

$base = 'http://' . $_SERVER['HTTP_HOST'] . '/skill-academy';
if (!isset($_SESSION['user_id'])) { header("Location: $base/auth/login.php"); exit(); }

$uid        = (int)$_SESSION['user_id'];
$board      = XP::leaderboard($conn, 20);
$my_data    = XP::getUser($conn, $uid);
$my_badges  = XP::getUserBadges($conn, $uid);
$my_log     = XP::getLog($conn, $uid, 8);

// Find my rank
$my_rank = 0;
foreach ($board as $i => $row) {
    if ($row['id'] == $uid) { $my_rank = $i + 1; break; }
}

$bgColors = ['#10b981','#06b6d4','#6366f1','#f39c12','#e74c3c','#8b5cf6','#f43f5e'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Leaderboard & XP — LearnForge | Your Gamification Dashboard</title>
<link rel="stylesheet" href="../assets/style.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Nunito:wght@400;600;700&display=swap" rel="stylesheet">
<style>
.lb-page{padding-top:64px;min-height:100vh;}
.lb-hero{padding:32px 40px 28px;border-bottom:1px solid var(--border);}
.lb-hero h1{font-size:1.5rem;margin-bottom:6px;}

/* MY STATS */
.my-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:14px;margin-bottom:28px;}
.stat-c{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;padding:18px 16px;text-align:center;}
.stat-c .sv{font-size:1.8rem;font-weight:800;font-family:'Outfit',sans-serif;margin-bottom:4px;}
.stat-c .sl{font-size:.72rem;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;}
.sv.green{color:var(--green);}
.sv.gold{color:#f39c12;}
.sv.cyan{color:var(--cyan);}
.sv.purple{color:#a78bfa;}

/* XP PROGRESS BAR */
.xp-progress-wrap{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;padding:20px 22px;margin-bottom:22px;}
.xp-bar-label{display:flex;justify-content:space-between;font-size:.82rem;margin-bottom:8px;}
.xp-bar-label .lv{font-weight:800;font-family:'Outfit',sans-serif;font-size:1rem;color:var(--green);}
.xp-bar{height:12px;background:var(--bg-input);border-radius:6px;overflow:hidden;margin-bottom:6px;}
.xp-fill{height:100%;border-radius:6px;background:linear-gradient(90deg,var(--green),var(--cyan));transition:width 1s ease;}
.xp-sub{font-size:.75rem;color:var(--muted);}

/* BADGES */
.badges-row{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:6px;}
.badge-pill{display:flex;align-items:center;gap:6px;padding:6px 12px;background:var(--bg-input);border:1px solid var(--border);border-radius:24px;font-size:.8rem;font-weight:600;animation:popIn .4s ease both;}
.badge-pill .bi{font-size:1rem;}
@keyframes popIn{from{opacity:0;transform:scale(.8)}to{opacity:1;transform:scale(1)}}
.no-badges{color:var(--muted);font-size:.84rem;padding:8px 0;}

/* LEADERBOARD TABLE */
.lb-table{width:100%;border-collapse:collapse;}
.lb-table th{padding:10px 14px;text-align:left;font-size:.72rem;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;border-bottom:1px solid var(--border);font-weight:700;}
.lb-table td{padding:12px 14px;border-bottom:1px solid rgba(31,45,69,.4);}
.lb-table tr:hover td{background:rgba(255,255,255,.02);}
.lb-table tr.me td{background:rgba(16,185,129,.05);border-left:3px solid var(--green);}

.rank-num{font-size:1rem;font-weight:800;font-family:'Outfit',sans-serif;width:40px;}
.rank-1{color:#f59e0b;}
.rank-2{color:#94a3b8;}
.rank-3{color:#b45309;}

.user-av{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.82rem;font-weight:800;color:#fff;flex-shrink:0;}
.user-row{display:flex;align-items:center;gap:10px;}
.user-name{font-size:.9rem;font-weight:700;}
.user-level{font-size:.72rem;color:var(--muted);}

.xp-badge{display:inline-block;padding:3px 10px;background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.25);color:var(--green);border-radius:20px;font-size:.78rem;font-weight:700;font-family:'Outfit',sans-serif;}
.done-badge{display:inline-block;padding:2px 8px;background:rgba(6,182,212,.1);border:1px solid rgba(6,182,212,.25);color:var(--cyan);border-radius:20px;font-size:.72rem;font-weight:700;}

/* XP LOG */
.log-item{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid rgba(31,45,69,.4);}
.log-item:last-child{border-bottom:none;}
.log-xp{font-family:'Outfit',sans-serif;font-weight:800;color:var(--green);font-size:.92rem;white-space:nowrap;}
.log-reason{font-size:.82rem;color:var(--sub);flex:1;}
.log-date{font-size:.72rem;color:var(--muted);white-space:nowrap;}

.lb-body{max-width:960px;margin:0 auto;padding:28px 24px 60px;}
.section-head{font-size:.75rem;color:var(--muted);text-transform:uppercase;letter-spacing:.1em;font-weight:700;margin-bottom:12px;}
.card-box{background:var(--bg-card);border:1px solid var(--border);border-radius:13px;padding:20px 22px;margin-bottom:22px;}

@media(max-width:640px){.lb-hero,.lb-body{padding-left:16px;padding-right:16px}.my-stats{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>
<div class="bg-dots"></div>

<nav>
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <div class="nav-right">
    <a href="dashboard.php" class="nav-link">← Dashboard</a>
    <a href="../courses/list.php" class="nav-link">Courses</a>
    <a href="../auth/logout.php" class="nav-link nav-cta">Logout</a>
  </div>
</nav>

<div class="lb-page">
  <div class="lb-hero">
    <h1>🏆 Leaderboard & <span class="grad-text">Achievements</span></h1>
    <p style="color:var(--sub);font-size:.9rem;">Earn XP by completing courses and quizzes. Climb the ranks!</p>
  </div>

  <div class="lb-body">

    <!-- MY STATS -->
    <div class="section-head">📊 My Stats</div>
    <div class="my-stats" style="margin-bottom:16px;">
      <div class="stat-c"><div class="sv green"><?= number_format($my_data['xp']) ?></div><div class="sl">Total XP</div></div>
      <div class="stat-c"><div class="sv gold">Level <?= $my_data['level'] ?></div><div class="sl"><?= $my_data['level_name'] ?></div></div>
      <div class="stat-c"><div class="sv cyan"><?= $my_rank > 0 ? "#$my_rank" : 'N/A' ?></div><div class="sl">My Rank</div></div>
      <div class="stat-c"><div class="sv purple"><?= count($my_badges) ?></div><div class="sl">Badges</div></div>
    </div>

    <!-- XP PROGRESS TO NEXT LEVEL -->
    <div class="xp-progress-wrap">
      <div class="xp-bar-label">
        <span><span class="lv">Level <?= $my_data['level'] ?></span> — <?= $my_data['level_name'] ?></span>
        <span style="color:var(--sub);"><?= number_format($my_data['xp']) ?> / <?= number_format($my_data['next_xp']) ?> XP</span>
      </div>
      <div class="xp-bar"><div class="xp-fill" style="width:<?= $my_data['xp_pct'] ?>%;"></div></div>
      <?php if ($my_data['level'] < 10): ?>
      <div class="xp-sub">⚡ <?= number_format($my_data['xp_to_next']) ?> XP to reach Level <?= $my_data['level'] + 1 ?></div>
      <?php else: ?>
      <div class="xp-sub">🏆 Maximum level reached — Elite status!</div>
      <?php endif; ?>
    </div>

    <!-- BADGES -->
    <div class="card-box">
      <div class="section-head" style="margin-bottom:14px;">🎖 My Badges</div>
      <?php if (count($my_badges) > 0): ?>
      <div class="badges-row">
        <?php foreach ($my_badges as $i => $b): ?>
        <div class="badge-pill" style="animation-delay:<?= $i * .07 ?>s;" title="Earned <?= date('d M Y', strtotime($b['earned_at'])) ?>">
          <span class="bi"><?= $b['icon'] ?></span>
          <span><?= htmlspecialchars($b['name']) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <p class="no-badges">No badges yet — complete courses and quizzes to earn your first badge! 🎯</p>
      <?php endif; ?>
    </div>

    <div style="display:grid;grid-template-columns:1fr 320px;gap:22px;align-items:flex-start;">

      <!-- LEADERBOARD -->
      <div class="card-box" style="padding:0;overflow:hidden;">
        <div style="padding:16px 22px;border-bottom:1px solid var(--border);">
          <div class="section-head" style="margin:0;">🏅 Top Students</div>
        </div>
        <table class="lb-table">
          <thead>
            <tr>
              <th>Rank</th>
              <th>Student</th>
              <th>XP</th>
              <th>Done</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($board) > 0): ?>
            <?php foreach ($board as $i => $row):
              $rank   = $i + 1;
              $isMe   = ($row['id'] == $uid);
              $color  = $bgColors[$i % count($bgColors)];
              $initials = strtoupper(substr($row['name'], 0, 1));
              $rnk_cls  = $rank === 1 ? 'rank-1' : ($rank === 2 ? 'rank-2' : ($rank === 3 ? 'rank-3' : ''));
            ?>
            <tr class="<?= $isMe ? 'me' : '' ?>">
              <td>
                <div class="rank-num <?= $rnk_cls ?>">
                  <?= $rank === 1 ? '🥇' : ($rank === 2 ? '🥈' : ($rank === 3 ? '🥉' : "#$rank")) ?>
                </div>
              </td>
              <td>
                <div class="user-row">
                  <div class="user-av" style="background:<?= $color ?>;"><?= $initials ?></div>
                  <div>
                    <div class="user-name"><?= htmlspecialchars($row['name']) ?><?= $isMe ? ' <span style="color:var(--green);font-size:.7rem;">(you)</span>' : '' ?></div>
                    <div class="user-level">Level <?= $row['level'] ?> · <?= XP::LEVEL_NAMES[$row['level']] ?? 'Beginner' ?></div>
                  </div>
                </div>
              </td>
              <td><span class="xp-badge"><?= number_format($row['xp']) ?> XP</span></td>
              <td><span class="done-badge">✓ <?= $row['courses_done'] ?></span></td>
            </tr>
            <?php endforeach; ?>
            <?php else: ?>
            <tr><td colspan="4" style="text-align:center;padding:30px;color:var(--muted);">No students on the board yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- XP LOG -->
      <div class="card-box">
        <div class="section-head" style="margin-bottom:16px;">📜 Recent XP Activity</div>
        <?php if (count($my_log) > 0): ?>
          <?php foreach ($my_log as $l): ?>
          <div class="log-item">
            <div class="log-xp">+<?= $l['xp_earned'] ?></div>
            <div class="log-reason"><?= htmlspecialchars($l['reason']) ?></div>
            <div class="log-date"><?= date('d M', strtotime($l['created_at'])) ?></div>
          </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p style="color:var(--muted);font-size:.84rem;">No XP activity yet. Enroll in a course to start earning!</p>
        <?php endif; ?>

        <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);">
          <div class="section-head" style="margin-bottom:10px;">⚡ How to Earn XP</div>
          <?php foreach ([
            ['🎯','Enroll in a course', XP::ENROLL_XP],
            ['📈','Reach 25% progress', XP::PROGRESS_25],
            ['📈','Reach 50% progress', XP::PROGRESS_50],
            ['📈','Reach 75% progress', XP::PROGRESS_75],
            ['🏆','Complete a course',  XP::COMPLETE_XP],
            ['📝','Pass a quiz',        XP::QUIZ_PASS_XP],
            ['💯','Perfect quiz score', XP::QUIZ_PERFECT],
          ] as [$ic,$lbl,$pts]): ?>
          <div style="display:flex;align-items:center;justify-content:space-between;padding:5px 0;font-size:.8rem;color:var(--sub);">
            <span><?= $ic ?> <?= $lbl ?></span>
            <span style="color:var(--green);font-weight:700;">+<?= $pts ?> XP</span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

    </div>
  </div>
</div>

<footer><div class="footer-inner">
  <a href="../index.php" class="nav-brand"><div class="nav-icon">🔥</div><span>LearnForge</span></a>
  <p>© 2025 LearnForge</p>
</div></footer>

<script src="../assets/app.js"></script>
</body>
</html>