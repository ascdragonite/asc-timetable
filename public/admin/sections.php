<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$errors  = [];
$success = '';
$editing = null;

// ── DELETE ───────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    try {
        $stmt = db()->prepare("DELETE FROM sections WHERE section_id = ?");
        $stmt->execute([$id]);
        $success = 'Section deleted.';
    } catch (PDOException $e) {
        $errors[] = 'Cannot delete this section.';
    }
}

// ── LOAD FOR EDIT ────────────────────────────────────────────
if (isset($_GET['edit'])) {
    $stmt = db()->prepare("SELECT * FROM sections WHERE section_id = ?");
    $stmt->execute([(int) $_GET['edit']]);
    $editing = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ── CREATE / UPDATE ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $section_name = trim($_POST['section_name'] ?? '');
    $class_size   = (int) ($_POST['class_size'] ?? 0);
    $course_id    = (int) ($_POST['course_id'] ?? 0);
    $edit_id      = (int) ($_POST['edit_id'] ?? 0);

    if (!$section_name)  $errors[] = 'Section name is required.';
    if ($class_size <= 0) $errors[] = 'Class size must be a positive number.';
    if (!$course_id)     $errors[] = 'Please select a course.';

    if (!$errors) {
        try {
            if ($edit_id) {
                $stmt = db()->prepare("
                    UPDATE sections
                    SET section_name = ?, class_size = ?, course_id = ?
                    WHERE section_id = ?
                ");
                $stmt->execute([$section_name, $class_size, $course_id, $edit_id]);
                $success = 'Section updated.';
            } else {
                $stmt = db()->prepare("
                    INSERT INTO sections (section_name, class_size, course_id)
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$section_name, $class_size, $course_id]);
                $success = 'Section created.';
            }
            $editing = null;
        } catch (PDOException $e) {
            $errors[] = 'Database error, please try again.';
        }
    }
}

// ── FETCH LIST ───────────────────────────────────────────────
$sections = db()->query("
    SELECT s.*,
           c.course_name,
           l.name        AS lecturer_name,
           r.room_name,
           t.day_of_week,
           t.start_time,
           t.end_time
    FROM sections s
    JOIN courses c        ON c.course_id    = s.course_id
    LEFT JOIN lecturers l ON l.lecturer_id  = s.lecturer_id
    LEFT JOIN rooms r     ON r.room_id      = s.room_id
    LEFT JOIN timeslots t ON t.timeslot_id  = s.timeslot_id
    ORDER BY c.course_name, s.section_name
")->fetchAll(PDO::FETCH_ASSOC);

// Courses dropdown
$courses = db()->query("
    SELECT course_id, course_name FROM courses ORDER BY course_name
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head><title>Manage Sections</title></head>
<body>

<h1>Sections</h1>
<a href="/admin/index.php">← Dashboard</a>

<?php foreach ($errors as $e): ?>
  <p style="color:red"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success): ?>
  <p style="color:green"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<?php if (!$courses): ?>
  <p style="color:orange">No courses exist yet. <a href="/admin/courses.php">Add a course first.</a></p>
<?php else: ?>

<!-- ── FORM ─────────────────────────────────────────────── -->
<h2><?= $editing ? 'Edit Section' : 'Add Section' ?></h2>
<form method="POST">
  <input type="hidden" name="csrf_token"
         value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
  <input type="hidden" name="edit_id"
         value="<?= $editing ? $editing['section_id'] : 0 ?>">

  <label>Course
    <select name="course_id" required>
      <option value="">— select course —</option>
      <?php foreach ($courses as $c): ?>
        <?php $selected = (
            ($editing && $editing['course_id'] == $c['course_id']) ||
            (!$editing && ($_POST['course_id'] ?? '') == $c['course_id'])
        ) ? 'selected' : ''; ?>
        <option value="<?= $c['course_id'] ?>" <?= $selected ?>>
          <?= htmlspecialchars($c['course_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label><br>

  <label>Section Name
    <input type="text" name="section_name" required
           placeholder="e.g. Section A"
           value="<?= htmlspecialchars($editing['section_name'] ?? $_POST['section_name'] ?? '') ?>">
  </label><br>

  <label>Class Size
    <input type="number" name="class_size" min="1" required
           value="<?= htmlspecialchars($editing['class_size'] ?? $_POST['class_size'] ?? '') ?>">
  </label><br>

  <button type="submit"><?= $editing ? 'Update Section' : 'Create Section' ?></button>
  <?php if ($editing): ?>
    <a href="/admin/sections.php">Cancel</a>
  <?php endif; ?>
</form>
<?php endif; ?>

<!-- ── LIST ─────────────────────────────────────────────── -->
<h2>All Sections</h2>
<?php if (!$sections): ?>
  <p>No sections yet.</p>
<?php else: ?>
<table border="1" cellpadding="6">
  <tr>
    <th>ID</th>
    <th>Course</th>
    <th>Section</th>
    <th>Class Size</th>
    <th>Lecturer</th>
    <th>Room</th>
    <th>Timeslot</th>
    <th>Actions</th>
  </tr>
  <?php foreach ($sections as $s): ?>
  <tr>
    <td><?= $s['section_id'] ?></td>
    <td><?= htmlspecialchars($s['course_name']) ?></td>
    <td><?= htmlspecialchars($s['section_name']) ?></td>
    <td><?= $s['class_size'] ?></td>

    <!-- Assignment status — shows what's been assigned so far -->
    <td><?= $s['lecturer_name']
            ? htmlspecialchars($s['lecturer_name'])
            : '<span style="color:orange">Unassigned</span>' ?></td>
    <td><?= $s['room_name']
            ? htmlspecialchars($s['room_name'])
            : '<span style="color:orange">Unassigned</span>' ?></td>
    <td><?= $s['day_of_week']
            ? htmlspecialchars($s['day_of_week'] . ' ' . substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5))
            : '<span style="color:orange">Unassigned</span>' ?></td>

    <td>
      <a href="?edit=<?= $s['section_id'] ?>">Edit</a>
      <a href="/admin/assign.php?section_id=<?= $s['section_id'] ?>">Assign</a>
      <a href="?delete=<?= $s['section_id'] ?>"
         onclick="return confirm('Delete section <?= htmlspecialchars($s['section_name']) ?>?')">
        Delete
      </a>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

</body>
</html>
