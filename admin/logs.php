<?php
session_start();
include 'db.php';
include 'auth_check.php';
include 'layout.php';

// Clear old logs (keep last 500)
$conn->query("DELETE FROM admin_logs WHERE id NOT IN (SELECT id FROM (SELECT id FROM admin_logs ORDER BY id DESC LIMIT 500) t)");

$logs = $conn->query("
    SELECT al.*, a.username
    FROM admin_logs al
    JOIN admins a ON al.admin_id = a.id
    ORDER BY al.id DESC
    LIMIT 200
");

layout_head('Activity Logs', 'logs');
?>

<div class="section-head">
  <div><h3>📋 Admin Activity Logs</h3><p>Last 200 actions — all admin actions are recorded here.</p></div>
  <form method="POST" onsubmit="return confirm('Clear all logs?');">
    <input type="hidden" name="clear_logs" value="1">
  </form>
</div>

<div class="table-wrap">
  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>Admin</th>
        <th>Action</th>
        <th>Target</th>
        <th>Date & Time</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($logs && $logs->num_rows > 0): while($l = $logs->fetch_assoc()): ?>
      <tr class="log-row">
        <td style="font-family:'JetBrains Mono',monospace;font-size:0.72rem;color:var(--muted);"><?= $l['id'] ?></td>
        <td>
          <span class="badge badge-red" style="font-family:'JetBrains Mono',monospace;">
            <?= htmlspecialchars($l['username']) ?>
          </span>
        </td>
        <td style="font-weight:600;color:var(--text);"><?= htmlspecialchars($l['action']) ?></td>
        <td class="muted"><?= htmlspecialchars($l['target'] ?? '—') ?></td>
        <td style="font-family:'JetBrains Mono',monospace;font-size:0.76rem;color:var(--sub);">
          <?= date('d M Y H:i:s', strtotime($l['created_at'])) ?>
        </td>
      </tr>
      <?php endwhile;
      else: ?>
      <tr><td colspan="5" style="text-align:center;padding:48px;color:var(--muted);">No activity logs yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php layout_foot(); ?>