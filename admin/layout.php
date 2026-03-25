<?php
// layout.php — call layout_head($title, $active) at top of each admin page
function layout_head($title, $active = 'dashboard') {
    $username = $_SESSION['admin_username'] ?? 'Admin';
    $initial  = strtoupper(substr($username, 0, 1));
    $pages = [
        'dashboard'   => ['icon'=>'📊', 'label'=>'Dashboard',      'href'=>'dashboard.php'],
        'users'       => ['icon'=>'👥', 'label'=>'Manage Users',    'href'=>'users.php'],
        'courses'     => ['icon'=>'📚', 'label'=>'Manage Courses',  'href'=>'courses.php'],
        'online'      => ['icon'=>'🟢', 'label'=>'Online Users',    'href'=>'online.php'],
        'logs'        => ['icon'=>'📋', 'label'=>'Activity Logs',     'href'=>'logs.php'],
        'password'    => ['icon'=>'🔐', 'label'=>'Change Password',   'href'=>'change_password.php'],
    ];
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$title} — Skill Academy Admin</title>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/admin.css">
</head>
<body>

<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">🛡️</div>
    <div class="brand-text">
      <div class="t1">Skill Academy</div>
      <div class="t2">Admin Panel</div>
    </div>
  </div>

  <div class="admin-info">
    <div class="admin-avatar">{$initial}</div>
    <div>
      <div class="admin-name">{$username}</div>
      <div class="admin-role">SUPER ADMIN</div>
    </div>
  </div>

  <div class="nav-section">Main Menu</div>
HTML;

    foreach ($pages as $key => $page) {
        $cls = ($active === $key) ? ' active' : '';
        echo "<a href='{$page['href']}' class='nav-item{$cls}'><span class='ni'>{$page['icon']}</span>{$page['label']}</a>\n";
    }

    echo <<<HTML

  <div class="nav-section">Site</div>
  <a href="../index.php" class="nav-item" target="_blank"><span class="ni">🌐</span>View Website</a>

  <div class="sidebar-footer">
    <a href="logout.php" class="btn-logout">🚪 Logout</a>
  </div>
</aside>

<div class="main">
  <div class="topbar">
    <div class="topbar-title">{$title}</div>
    <div class="topbar-right">
      <div class="online-pill" id="onlinePill">
        <span class="online-dot"></span>
        <span id="onlineCount">...</span> Online
      </div>
      <div class="time-display" id="clock">--:--:--</div>
    </div>
  </div>
  <div class="page">
HTML;
}

function layout_foot() {
    echo <<<HTML
  </div><!-- /page -->
</div><!-- /main -->

<script>
// Live clock
(function() {
  const el = document.getElementById('clock');
  function tick() {
    const n = new Date();
    el.textContent = n.toLocaleTimeString();
  }
  tick(); setInterval(tick, 1000);
})();

// Fetch online count every 30s
(function() {
  function fetchOnline() {
    fetch('api.php?action=online_count')
      .then(r => r.json())
      .then(d => { document.getElementById('onlineCount').textContent = d.count ?? 0; })
      .catch(() => {});
  }
  fetchOnline();
  setInterval(fetchOnline, 30000);
})();
</script>
</body>
</html>
HTML;
}
?>