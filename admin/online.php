<?php
session_start();
include 'db.php';
include 'auth_check.php';
include 'layout.php';

// Online = last_seen within 5 minutes
$online = $conn->query("
    SELECT id, name, email, role, last_seen
    FROM users
    WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
    ORDER BY last_seen DESC
");
$online_count = $online->num_rows;

// All users with last_seen
$all_recent = $conn->query("
    SELECT id, name, email, role, last_seen, status
    FROM users
    WHERE last_seen IS NOT NULL
    ORDER BY last_seen DESC
    LIMIT 30
");

layout_head('Online Users', 'online');
?>

<div class="stats-row" style="grid-template-columns:repeat(3,1fr);">
  <div class="stat-card green d1">
    <div class="sc-icon">🟢</div>
    <div class="sc-val green" id="liveCount"><?= $online_count ?></div>
    <div class="sc-label">Online Right Now</div>
  </div>
  <div class="stat-card blue d2">
    <div class="sc-icon">⏱️</div>
    <div class="sc-val blue">5 min</div>
    <div class="sc-label">Active Window</div>
  </div>
  <div class="stat-card gold d3">
    <div class="sc-icon">🔄</div>
    <div class="sc-val gold" id="refreshIn">30</div>
    <div class="sc-label">Refresh In (sec)</div>
  </div>
</div>

<!-- LIVE ONLINE USERS -->
<div class="online-card">
  <div class="card-head">
    <span class="online-dot"></span>
    <h4>Currently Online (<?= $online_count ?>)</h4>
    <span style="margin-left:auto;font-size:0.75rem;color:var(--sub);">Auto-refreshes every 30 seconds</span>
  </div>
  <table>
    <thead>
      <tr><th>User</th><th>Role</th><th>Last Seen</th><th>Active For</th></tr>
    </thead>
    <tbody id="onlineTable">
      <?php if ($online_count > 0): while($u = $online->fetch_assoc()): ?>
      <tr>
        <td>
          <div style="display:flex;align-items:center;gap:8px;">
            <span style="width:8px;height:8px;border-radius:50%;background:var(--green);display:inline-block;"></span>
            <div>
              <div style="font-weight:600;"><?= htmlspecialchars($u['name']) ?></div>
              <div style="font-size:0.72rem;color:var(--sub);"><?= htmlspecialchars($u['email']) ?></div>
            </div>
          </div>
        </td>
        <td><span class="badge <?= $u['role']==='instructor'?'badge-gold':'badge-blue' ?>"><?= ucfirst($u['role']) ?></span></td>
        <td style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;color:var(--sub);">
          <?= date('H:i:s', strtotime($u['last_seen'])) ?>
        </td>
        <td>
          <?php
            $diff = time() - strtotime($u['last_seen']);
            echo $diff < 60 ? "{$diff}s ago" : floor($diff/60)."m ago";
          ?>
        </td>
      </tr>
      <?php endwhile;
      else: ?>
      <tr><td colspan="4" style="text-align:center;padding:36px;color:var(--muted);">No users currently online.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- RECENT ACTIVITY TABLE -->
<div class="section-head">
  <div><h3>Recent User Activity</h3><p>Last 30 users with session activity</p></div>
</div>
<div class="table-wrap">
  <table>
    <thead>
      <tr><th>User</th><th>Role</th><th>Status</th><th>Last Seen</th></tr>
    </thead>
    <tbody>
      <?php if ($all_recent): while($u = $all_recent->fetch_assoc()): ?>
      <tr>
        <td>
          <div style="font-weight:600;"><?= htmlspecialchars($u['name']) ?></div>
          <div style="font-size:0.72rem;color:var(--sub);"><?= htmlspecialchars($u['email']) ?></div>
        </td>
        <td><span class="badge <?= $u['role']==='instructor'?'badge-gold':'badge-blue' ?>"><?= ucfirst($u['role']) ?></span></td>
        <td><span class="badge <?= ($u['status']??'active')==='active'?'badge-green':'badge-red' ?>"><?= ucfirst($u['status']??'active') ?></span></td>
        <td style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;color:var(--sub);">
          <?php
            if ($u['last_seen']) {
              $diff = time() - strtotime($u['last_seen']);
              if ($diff < 300) echo "<span style='color:var(--green);'>● </span>";
              echo date('d/m H:i', strtotime($u['last_seen']));
            } else { echo 'Never'; }
          ?>
        </td>
      </tr>
      <?php endwhile; endif; ?>
    </tbody>
  </table>
</div>

<script>
// Countdown + auto refresh online table
let countdown = 30;
const cntEl = document.getElementById('refreshIn');
const cntLive = document.getElementById('liveCount');

setInterval(() => {
  countdown--;
  cntEl.textContent = countdown;
  if (countdown <= 0) {
    countdown = 30;
    fetch('api.php?action=online_users')
      .then(r => r.json())
      .then(d => {
        cntLive.textContent = d.users.length;
        const tb = document.getElementById('onlineTable');
        if (d.users.length === 0) {
          tb.innerHTML = '<tr><td colspan="4" style="text-align:center;padding:36px;color:var(--muted);">No users currently online.</td></tr>';
          return;
        }
        tb.innerHTML = d.users.map(u => `
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:8px;">
                <span style="width:8px;height:8px;border-radius:50%;background:var(--green);display:inline-block;"></span>
                <div>
                  <div style="font-weight:600;">${u.name}</div>
                  <div style="font-size:0.72rem;color:var(--sub);">${u.email}</div>
                </div>
              </div>
            </td>
            <td><span class="badge ${u.role==='instructor'?'badge-gold':'badge-blue'}">${u.role}</span></td>
            <td style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;color:var(--sub);">${u.last_seen}</td>
            <td>just now</td>
          </tr>`).join('');
      }).catch(() => {});
  }
}, 1000);
</script>

<?php layout_foot(); ?>