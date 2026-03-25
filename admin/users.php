<?php
session_start();
include 'db.php';
include 'auth_check.php';
include 'layout.php';

$msg = ''; $err = '';

// ── Handle POST actions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);

    if ($act === 'suspend' && $uid) {
        $s = $conn->prepare("UPDATE users SET status='suspended' WHERE id=?");
        $s->bind_param("i", $uid);
        $s->execute();
        logAction($conn, "Suspended user", "user_id: $uid");
        $msg = "User suspended successfully.";
    }

    if ($act === 'activate' && $uid) {
        $s = $conn->prepare("UPDATE users SET status='active' WHERE id=?");
        $s->bind_param("i", $uid);
        $s->execute();
        logAction($conn, "Activated user", "user_id: $uid");
        $msg = "User activated successfully.";
    }

    if ($act === 'delete' && $uid) {
        // Remove enrollments first
        $d = $conn->prepare("DELETE FROM enrollments WHERE user_id=?");
        $d->bind_param("i", $uid); $d->execute();
        $d2 = $conn->prepare("DELETE FROM users WHERE id=?");
        $d2->bind_param("i", $uid); $d2->execute();
        logAction($conn, "Deleted user", "user_id: $uid");
        $msg = "User deleted successfully.";
    }

    if ($act === 'change_role' && $uid) {
        $role = $_POST['role'] === 'instructor' ? 'instructor' : 'student';
        $s = $conn->prepare("UPDATE users SET role=? WHERE id=?");
        $s->bind_param("si", $role, $uid);
        $s->execute();
        logAction($conn, "Changed user role to $role", "user_id: $uid");
        $msg = "User role updated.";
    }

    if ($act === 'add_user') {
        $name  = trim($_POST['name']);
        $email = trim($_POST['email']);
        $pass  = $_POST['password'];
        $role  = $_POST['role'];
        if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
            $err = "Invalid input. Name ≥2 chars, valid email, password ≥6 chars.";
        } else {
            $chk = $conn->prepare("SELECT id FROM users WHERE email=?");
            $chk->bind_param("s", $email); $chk->execute(); $chk->store_result();
            if ($chk->num_rows > 0) {
                $err = "Email already exists.";
            } else {
                $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
                $ins = $conn->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?,?,?,?,'active')");
                $ins->bind_param("ssss", $name, $email, $hash, $role);
                $ins->execute();
                logAction($conn, "Admin added user", "$name ($email)");
                $msg = "User added successfully.";
            }
        }
    }
}

// ── Search & filter ──
$search = trim($_GET['q'] ?? '');
$filter = $_GET['role'] ?? 'all';
$where  = [];
$params = [];
$types  = '';
if ($search) { $like = "%$search%"; $where[] = "(name LIKE ? OR email LIKE ?)"; $params = array_merge($params, [$like, $like]); $types .= 'ss'; }
if ($filter !== 'all') { $where[] = "role = ?"; $params[] = $filter; $types .= 's'; }
$sql = "SELECT * FROM users" . ($where ? " WHERE " . implode(" AND ", $where) : "") . " ORDER BY id DESC";
$stmt = $conn->prepare($sql);
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$users = $stmt->get_result();

layout_head('Manage Users', 'users');
?>

<?php if ($msg): ?><div class="alert alert-success">✅ <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($err) ?></div><?php endif; ?>

<!-- ADD USER FORM -->
<div class="form-card" style="margin-bottom:24px;">
  <div class="section-head" style="margin-bottom:18px;">
    <div><h3>➕ Add New User</h3><p>Create a student or instructor account directly.</p></div>
  </div>
  <form method="POST">
    <input type="hidden" name="action" value="add_user">
    <div class="form-row">
      <div class="field"><label>Full Name</label><input type="text" name="name" placeholder="John Doe" required></div>
      <div class="field"><label>Email Address</label><input type="email" name="email" placeholder="user@example.com" required></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Password</label><input type="password" name="password" placeholder="Min. 6 characters" required></div>
      <div class="field"><label>Role</label>
        <select name="role">
          <option value="student">📚 Student</option>
          <option value="instructor">🎓 Instructor</option>
        </select>
      </div>
    </div>
    <button type="submit" class="btn btn-solid-red">➕ Add User</button>
  </form>
</div>

<!-- FILTER BAR -->
<div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;flex-wrap:wrap;">
  <form method="GET" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
    <div class="search-box">
      <input type="text" name="q" placeholder="Search name or email..." value="<?= htmlspecialchars($search) ?>" style="padding:8px 8px 8px 32px;">
    </div>
    <select name="role" style="background:var(--input);border:1px solid var(--border);border-radius:8px;color:var(--text);padding:8px 12px;font-family:'Outfit',sans-serif;outline:none;cursor:pointer;">
      <option value="all" <?= $filter==='all'?'selected':'' ?>>All Roles</option>
      <option value="student" <?= $filter==='student'?'selected':'' ?>>Students</option>
      <option value="instructor" <?= $filter==='instructor'?'selected':'' ?>>Instructors</option>
    </select>
    <button type="submit" class="btn btn-blue">Filter</button>
    <a href="users.php" class="btn btn-red">Reset</a>
  </form>
</div>

<!-- USERS TABLE -->
<div class="table-wrap">
  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>User</th>
        <th>Role</th>
        <th>Status</th>
        <th>Enrolled</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($users->num_rows > 0): while($u = $users->fetch_assoc()):
        $enr = $conn->prepare("SELECT COUNT(*) AS c FROM enrollments WHERE user_id=?");
        $enr->bind_param("i", $u['id']); $enr->execute();
        $ec = $enr->get_result()->fetch_assoc()['c'];
      ?>
      <tr>
        <td class="muted" style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;">#<?= $u['id'] ?></td>
        <td>
          <div style="font-weight:600;"><?= htmlspecialchars($u['name']) ?></div>
          <div style="font-size:0.75rem;color:var(--sub);"><?= htmlspecialchars($u['email']) ?></div>
        </td>
        <td>
          <span class="badge <?= $u['role']==='instructor'?'badge-gold':'badge-blue' ?>">
            <span class="badge-dot"></span><?= ucfirst($u['role']) ?>
          </span>
        </td>
        <td>
          <span class="badge <?= ($u['status']??'active')==='active'?'badge-green':'badge-red' ?>">
            <?= ucfirst($u['status'] ?? 'active') ?>
          </span>
        </td>
        <td style="font-family:'JetBrains Mono',monospace;font-size:0.82rem;"><?= $ec ?></td>
        <td>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <!-- Change Role -->
            <form method="POST" style="display:inline;">
              <input type="hidden" name="action" value="change_role">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <input type="hidden" name="role" value="<?= $u['role']==='student'?'instructor':'student' ?>">
              <button type="submit" class="btn btn-gold" style="font-size:0.72rem;padding:5px 10px;">
                🔄 <?= $u['role']==='student'?'→ Instructor':'→ Student' ?>
              </button>
            </form>
            <!-- Suspend/Activate -->
            <form method="POST" style="display:inline;">
              <input type="hidden" name="action" value="<?= ($u['status']??'active')==='active'?'suspend':'activate' ?>">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <button type="submit" class="btn <?= ($u['status']??'active')==='active'?'btn-red':'btn-green' ?>" style="font-size:0.72rem;padding:5px 10px;">
                <?= ($u['status']??'active')==='active'?'🚫 Suspend':'✅ Activate' ?>
              </button>
            </form>
            <!-- Delete -->
            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this user permanently?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <button type="submit" class="btn btn-red" style="font-size:0.72rem;padding:5px 10px;">🗑 Delete</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endwhile;
      else: ?>
      <tr><td colspan="6" style="text-align:center;padding:36px;color:var(--muted);">No users found.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php layout_foot(); ?>