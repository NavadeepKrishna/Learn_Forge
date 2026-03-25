<?php
session_start();
include 'db.php';
include 'auth_check.php';
include 'layout.php';

$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $cid = (int)($_POST['course_id'] ?? 0);

    if ($act === 'delete_course' && $cid) {
        $conn->prepare("DELETE FROM enrollments WHERE course_id=?")->execute() || true;
        $de = $conn->prepare("DELETE FROM enrollments WHERE course_id=?");
        $de->bind_param("i", $cid); $de->execute();
        $dc = $conn->prepare("DELETE FROM courses WHERE id=?");
        $dc->bind_param("i", $cid); $dc->execute();
        logAction($conn, "Deleted course", "course_id: $cid");
        $msg = "Course deleted successfully.";
    }

    if ($act === 'edit_course' && $cid) {
        $title  = trim($_POST['title']);
        $desc   = trim($_POST['description']);
        $slots  = (int)$_POST['slots'];
        $image  = trim($_POST['image']);
        $u = $conn->prepare("UPDATE courses SET title=?, description=?, slots=?, image=? WHERE id=?");
        $u->bind_param("ssisi", $title, $desc, $slots, $image, $cid);
        $u->execute();
        logAction($conn, "Edited course", "course_id: $cid — $title");
        $msg = "Course updated successfully.";
    }

    if ($act === 'add_course') {
        $title  = trim($_POST['title']);
        $desc   = trim($_POST['description']);
        $slots  = (int)$_POST['slots'];
        $image  = trim($_POST['image']);
        $ins_id = (int)$_POST['instructor_id'];
        if (strlen($title) < 3 || strlen($desc) < 5 || $slots < 1) {
            $err = "Please fill all fields correctly.";
        } else {
            $ins = $conn->prepare("INSERT INTO courses (title, description, instructor_id, slots, image) VALUES (?,?,?,?,?)");
            $ins->bind_param("ssiis", $title, $desc, $ins_id, $slots, $image);
            $ins->execute();
            logAction($conn, "Admin added course", "$title");
            $msg = "Course added successfully.";
        }
    }
}

// Fetch courses with instructor name
$courses = $conn->query("
    SELECT c.*, u.name AS instructor_name,
           (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrolled
    FROM courses c
    LEFT JOIN users u ON c.instructor_id = u.id
    ORDER BY c.id DESC
");

// Fetch instructors for dropdown
$instructors = $conn->query("SELECT id, name FROM users WHERE role='instructor' ORDER BY name");

layout_head('Manage Courses', 'courses');
?>

<?php if ($msg): ?><div class="alert alert-success">✅ <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($err) ?></div><?php endif; ?>

<!-- ADD COURSE -->
<div class="form-card" style="margin-bottom:24px;">
  <div class="section-head" style="margin-bottom:18px;">
    <div><h3>➕ Add New Course</h3><p>Create a course and assign it to an instructor.</p></div>
  </div>
  <form method="POST">
    <input type="hidden" name="action" value="add_course">
    <div class="form-row">
      <div class="field"><label>Course Title</label><input type="text" name="title" placeholder="e.g. Python Programming" required></div>
      <div class="field"><label>Assign Instructor</label>
        <select name="instructor_id" required>
          <option value="">-- Select Instructor --</option>
          <?php if($instructors) while($i = $instructors->fetch_assoc()): ?>
          <option value="<?= $i['id'] ?>"><?= htmlspecialchars($i['name']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>
    </div>
    <div class="field"><label>Description</label><textarea name="description" placeholder="Course description..." required></textarea></div>
    <div class="form-row">
      <div class="field"><label>Available Slots</label><input type="number" name="slots" placeholder="e.g. 30" min="1" required></div>
      <div class="field"><label>Image URL <span style="color:var(--muted);font-weight:400;text-transform:none;">(optional)</span></label><input type="url" name="image" placeholder="https://..."></div>
    </div>
    <button type="submit" class="btn btn-solid-red">➕ Add Course</button>
  </form>
</div>

<!-- COURSES TABLE -->
<div class="section-head">
  <div><h3>All Courses</h3><p><?= $courses->num_rows ?> courses total</p></div>
</div>
<div class="table-wrap">
  <table>
    <thead>
      <tr>
        <th>#</th><th>Course</th><th>Instructor</th>
        <th>Slots</th><th>Enrolled</th><th>Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php if ($courses->num_rows > 0): while($c = $courses->fetch_assoc()): ?>
    <tr>
      <td class="muted" style="font-family:'JetBrains Mono',monospace;font-size:0.75rem;">#<?= $c['id'] ?></td>
      <td>
        <div style="font-weight:600;"><?= htmlspecialchars($c['title']) ?></div>
        <div style="font-size:0.75rem;color:var(--sub);"><?= htmlspecialchars(substr($c['description'],0,50)) ?>...</div>
      </td>
      <td class="muted"><?= htmlspecialchars($c['instructor_name'] ?? 'N/A') ?></td>
      <td>
        <span class="badge <?= $c['slots'] > 0 ? 'badge-green' : 'badge-red' ?>">
          <?= $c['slots'] ?> left
        </span>
      </td>
      <td style="font-family:'JetBrains Mono',monospace;font-size:0.82rem;"><?= $c['enrolled'] ?></td>
      <td>
        <div style="display:flex;gap:6px;">
          <!-- Quick Edit -->
          <button class="btn btn-gold" style="font-size:0.72rem;padding:5px 10px;"
            onclick="openEdit(<?= $c['id'] ?>, '<?= addslashes($c['title']) ?>', '<?= addslashes($c['description']) ?>', <?= $c['slots'] ?>, '<?= addslashes($c['image']??'') ?>')">
            ✏️ Edit
          </button>
          <!-- Delete -->
          <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this course and all its enrollments?');">
            <input type="hidden" name="action" value="delete_course">
            <input type="hidden" name="course_id" value="<?= $c['id'] ?>">
            <button type="submit" class="btn btn-red" style="font-size:0.72rem;padding:5px 10px;">🗑 Delete</button>
          </form>
        </div>
      </td>
    </tr>
    <?php endwhile;
    else: ?>
    <tr><td colspan="6" style="text-align:center;padding:36px;color:var(--muted);">No courses yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- EDIT MODAL (inline) -->
<div id="editModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.7);z-index:300;align-items:center;justify-content:center;">
  <div style="background:var(--card);border:1px solid var(--border);border-radius:14px;padding:32px;width:100%;max-width:500px;margin:20px;">
    <h3 style="margin-bottom:18px;">✏️ Edit Course</h3>
    <form method="POST">
      <input type="hidden" name="action" value="edit_course">
      <input type="hidden" name="course_id" id="editId">
      <div class="field"><label>Title</label><input type="text" name="title" id="editTitle" required></div>
      <div class="field"><label>Description</label><textarea name="description" id="editDesc" required></textarea></div>
      <div class="form-row">
        <div class="field"><label>Slots</label><input type="number" name="slots" id="editSlots" min="0" required></div>
        <div class="field"><label>Image URL</label><input type="url" name="image" id="editImage"></div>
      </div>
      <div style="display:flex;gap:10px;margin-top:6px;">
        <button type="submit" class="btn btn-solid-red">💾 Save Changes</button>
        <button type="button" class="btn btn-red" onclick="closeEdit()">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEdit(id, title, desc, slots, image) {
  document.getElementById('editId').value    = id;
  document.getElementById('editTitle').value = title;
  document.getElementById('editDesc').value  = desc;
  document.getElementById('editSlots').value = slots;
  document.getElementById('editImage').value = image;
  const m = document.getElementById('editModal');
  m.style.display = 'flex';
}
function closeEdit() {
  document.getElementById('editModal').style.display = 'none';
}
document.getElementById('editModal').addEventListener('click', function(e) {
  if (e.target === this) closeEdit();
});
</script>

<?php layout_foot(); ?>