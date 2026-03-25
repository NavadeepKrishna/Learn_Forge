<?php
session_start();
include 'db.php';
include 'auth_check.php';
include 'layout.php';

// ── Safely add missing columns if they don't exist ──
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS last_seen TIMESTAMP NULL DEFAULT NULL");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS is_online TINYINT(1) DEFAULT 0");
$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('active','suspended') DEFAULT 'active'");

// ── Fetch all stats safely ──
$total_users    = $conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'] ?? 0;
$total_students = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='student'")->fetch_assoc()['c'] ?? 0;
$total_instruct = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='instructor'")->fetch_assoc()['c'] ?? 0;

$r = $conn->query("SELECT COUNT(*) AS c FROM courses");
$total_courses  = $r ? $r->fetch_assoc()['c'] : 0;

$r = $conn->query("SELECT COUNT(*) AS c FROM enrollments");
$total_enroll   = $r ? $r->fetch_assoc()['c'] : 0;

$r = $conn->query("SELECT COUNT(*) AS c FROM users WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
$online_now     = $r ? $r->fetch_assoc()['c'] : 0;

// ── Recent users ──
$recent_users = $conn->query("SELECT id, name, email, role, status FROM users ORDER BY id DESC LIMIT 6");

// ── Recent logs ──
$recent_logs = $conn->query("
    SELECT al.action, al.target, al.created_at, a.username
    FROM admin_logs al
    JOIN admins a ON al.admin_id = a.id
    ORDER BY al.id DESC LIMIT 8
");

layout_head('Dashboard', 'dashboard');
?>

<!-- STAT CARDS -->
<div class="stats-row">
  <div class="stat-card red d1">
    <div class="sc-icon">👥</div>
    <div class="sc-val red"><?= $total_users ?></div>
    <div class="sc-label">Total Users</div>
  </div>
  <div class="stat-card green d2">
    <div class="sc-icon">🟢</div>
    <div class="sc-val green"><?= $online_now ?></div>
    <div class="sc-label">Online Now</div>
  </div>
  <div class="stat-card gold d3">
    <div class="sc-icon">📚</div>
    <div class="sc-val gold"><?= $total_courses ?></div>
    <div class="sc-label">Total Courses</div>
  </div>
  <div class="stat-card blue d4">
    <div class="sc-icon">📝</div>
    <div class="sc-val blue"><?= $total_enroll ?></div>
    <div class="sc-label">Enrollments</div>
  </div>
  <div class="stat-card cyan d5">
    <div class="sc-icon">🎓</div>
    <div class="sc-val cyan"><?= $total_students ?></div>
    <div class="sc-label">Students</div>
  </div>
</div>

<!-- QUICK ACTIONS -->
<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:28px;">
  <a href="users.php"   class="btn btn-solid-red">👥 Manage Users</a>
  <a href="courses.php" class="btn btn-gold">📚 Manage Courses</a>
  <a href="online.php"  class="btn btn-green">🟢 Online Users</a>
  <a href="logs.php"    class="btn btn-blue">📋 Activity Logs</a>
</div>

<!-- TWO COLUMN GRID -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:22px;">

  <!-- Recent Users -->
  <div>
    <div class="section-head">
      <div><h3>Recent Users</h3><p>Latest registrations</p></div>
      <a href="users.php" class="btn btn-blue">View All</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Name</th>
            <th>Role</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($recent_users && $recent_users->num_rows > 0):
            while ($u = $recent_users->fetch_assoc()): ?>
          <tr>
            <td>
              <div style="font-weight:600;"><?= htmlspecialchars($u['name']) ?></div>
              <div style="font-size:0.75rem;color:var(--sub);"><?= htmlspecialchars($u['email']) ?></div>
            </td>
            <td>
              <span class="badge <?= $u['role'] === 'instructor' ? 'badge-gold' : 'badge-blue' ?>">
                <span class="badge-dot"></span>
                <?= ucfirst($u['role']) ?>
              </span>
            </td>
            <td>
              <?php $status = $u['status'] ?? 'active'; ?>
              <span class="badge <?= $status === 'active' ? 'badge-green' : 'badge-red' ?>">
                <?= ucfirst($status) ?>
              </span>
            </td>
          </tr>
          <?php endwhile;
          else: ?>
          <tr>
            <td colspan="3" style="text-align:center;padding:32px;color:var(--muted);">
              No users registered yet.
            </td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Recent Logs -->
  <div>
    <div class="section-head">
      <div><h3>Activity Logs</h3><p>Recent admin actions</p></div>
      <a href="logs.php" class="btn btn-blue">View All</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Action</th>
            <th>Target</th>
            <th>Time</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($recent_logs && $recent_logs->num_rows > 0):
            while ($l = $recent_logs->fetch_assoc()): ?>
          <tr class="log-row">
            <td><?= htmlspecialchars($l['action']) ?></td>
            <td class="muted"><?= htmlspecialchars($l['target'] ?? '-') ?></td>
            <td class="muted" style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;">
              <?= date('H:i d/m', strtotime($l['created_at'])) ?>
            </td>
          </tr>
          <?php endwhile;
          else: ?>
          <tr>
            <td colspan="3" style="text-align:center;padding:32px;color:var(--muted);">
              No logs yet.
            </td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php layout_foot(); ?>