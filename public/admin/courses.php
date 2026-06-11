<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$errors  = [];
$success = '';
$editing = null; // holds course being edited

// ── DELETE ──────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    try {
        $stmt = db()->prepare("DELETE FROM courses WHERE course_id = ?");
        $stmt->execute([$id]);
        $success = 'Course deleted.';
    } catch (PDOException $e) {
        // FK RESTRICT fires if sections exist for this course
        $errors[] = 'Cannot delete — sections are linked to this course.';
    }
}

// ── LOAD FOR EDIT ────────────────────────────────────────────
if (isset($_GET['edit'])) {
    $stmt = db()->prepare("SELECT * FROM courses WHERE course_id = ?");
    $stmt->execute([(int) $_GET['edit']]);
    $editing = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ── CREATE / UPDATE ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $course_name = trim($_POST['course_name'] ?? '');
    $credits     = (int) ($_POST['credits'] ?? 0);
    $edit_id     = (int) ($_POST['edit_id'] ?? 0);

    if (!$course_name)   $errors[] = 'Course name is required.';
    if ($credits <= 0)   $errors[] = 'Credits must be a positive number.';

    if (!$errors) {
        if ($edit_id) {
            $stmt = db()->prepare("
                UPDATE courses SET course_name = ?, credits = ?
                WHERE course_id = ?
            ");
            $stmt->execute([$course_name, $credits, $edit_id]);
            $success = 'Course updated.';
        } else {
            $stmt = db()->prepare("
                INSERT INTO courses (course_name, credits) VALUES (?, ?)
            ");
            $stmt->execute([$course_name, $credits]);
            $success = 'Course created.';
        }
        $editing = null;
    }
}

// ── FETCH LIST ───────────────────────────────────────────────
$courses = db()->query("
    SELECT c.*, COUNT(s.section_id) AS section_count
    FROM courses c
    LEFT JOIN sections s ON s.course_id = c.course_id
    GROUP BY c.course_id
    ORDER BY c.course_name
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head><title>Manage Courses</title></head>
<body>

<h1>Courses</h1>
<a href="/admin">← Dashboard</a>

<?php foreach ($errors as $e) : ?>
  <p style="color:red"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success) : ?>
  <p style="color:green"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<!-- CREATE / EDIT FORM -->
<h2><?= $editing ? 'Edit Course' : 'Add Course' ?></h2>
<form method="POST">
  <input type="hidden" name="csrf_token"
         value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
  <input type="hidden" name="edit_id"
         value="<?= $editing ? $editing['course_id'] : 0 ?>">

  <label>Course Name
    <input type="text" name="course_name" required
           value="<?= htmlspecialchars($editing['course_name'] ?? $_POST['course_name'] ?? '') ?>">
  </label><br>

  <label>Credits
    <input type="number" name="credits" min="1" required
           value="<?= htmlspecialchars($editing['credits'] ?? $_POST['credits'] ?? '') ?>">
  </label><br>

  <button type="submit"><?= $editing ? 'Update Course' : 'Create Course' ?></button>
  <?php if ($editing) : ?>
    <a href="/admin/courses.php">Cancel</a>
  <?php endif; ?>
</form>

<!-- LIST -->
<h2>All Courses</h2>
<?php if (!$courses) : ?>
  <p>No courses yet.</p>
<?php else : ?>
<table border="1" cellpadding="6">
  <tr>
    <th>ID</th>
    <th>Name</th>
    <th>Credits</th>
    <th>Sections</th>
    <th>Actions</th>
  </tr>
    <?php foreach ($courses as $c) : ?>
  <tr>
    <td><?= $c['course_id'] ?></td>
    <td><?= htmlspecialchars($c['course_name']) ?></td>
    <td><?= $c['credits'] ?></td>
    <td><?= $c['section_count'] ?></td>
    <td>
      <a href="?edit=<?= $c['course_id'] ?>">Edit</a>
        <?php if ($c['section_count'] == 0) : ?>
        <a href="?delete=<?= $c['course_id'] ?>"
           onclick="return confirm('Delete <?= htmlspecialchars($c['course_name']) ?>?')">
          Delete
        </a>
        <?php else : ?>
        <span style="color:grey" title="Has sections">Delete</span>
        <?php endif; ?>
    </td>
  </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

</body>
</html>
