<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$errors  = [];
$success = '';

// ── GENERATE ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $semester      = trim($_POST['semester'] ?? '');
    $academic_year = trim($_POST['academic_year'] ?? '');

    if (!$semester)      $errors[] = 'Semester is required.';
    if (!$academic_year) $errors[] = 'Academic year is required.';

    if (!$errors) {
        // Check all sections are fully assigned
        $stmt = db()->query("
            SELECT COUNT(*) FROM sections
            WHERE lecturer_id IS NULL
            OR    room_id     IS NULL
            OR    timeslot_id IS NULL
        ");
        $unassigned = (int) $stmt->fetchColumn();

        if ($unassigned > 0) {
            $errors[] = "Cannot generate — $unassigned section(s) still have incomplete assignments.";
        }
    }

    if (!$errors) {
        try {
            db()->beginTransaction();

            // Create or fetch existing timetable for this semester/year
            $stmt = db()->prepare("
                INSERT INTO timetables (semester, academic_year)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE timetable_id = LAST_INSERT_ID(timetable_id)
            ");
            $stmt->execute([$semester, $academic_year]);
            $timetable_id = db()->lastInsertId();

            // Link all fully assigned sections to this timetable
            $stmt = db()->prepare("
                UPDATE sections
                SET timetable_id = ?
                WHERE lecturer_id IS NOT NULL
                AND   room_id     IS NOT NULL
                AND   timeslot_id IS NOT NULL
            ");
            $stmt->execute([$timetable_id]);

            db()->commit();
            $success = "Timetable generated for $semester $academic_year.";

        } catch (PDOException $e) {
            db()->rollBack();
            $errors[] = 'Database error, please try again.';
        }
    }
}

// ── FETCH EXISTING TIMETABLES ─────────────────────────────────
$timetables = db()->query("
    SELECT t.*, COUNT(s.section_id) AS section_count
    FROM timetables t
    LEFT JOIN sections s ON s.timetable_id = t.timetable_id
    GROUP BY t.timetable_id
    ORDER BY t.academic_year DESC, t.semester
")->fetchAll(PDO::FETCH_ASSOC);

// ── UNASSIGNED SECTIONS WARNING ───────────────────────────────
$unassigned_sections = db()->query("
    SELECT s.section_name, c.course_name
    FROM sections s
    JOIN courses c ON c.course_id = s.course_id
    WHERE s.lecturer_id IS NULL
    OR    s.room_id     IS NULL
    OR    s.timeslot_id IS NULL
    ORDER BY c.course_name, s.section_name
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head><title>Timetable Generation</title></head>
<body>

<h1>Timetable Generation</h1>
<a href="/admin/index.php">← Dashboard</a>

<?php foreach ($errors as $e): ?>
  <p style="color:red"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success): ?>
  <p style="color:green"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<!-- ── UNASSIGNED WARNING ────────────────────────────────── -->
<?php if ($unassigned_sections): ?>
  <div style="background:#fff3cd; border:1px solid #ffc107; padding:10px; margin:10px 0">
    <strong>⚠ The following sections are not fully assigned yet:</strong>
    <ul>
      <?php foreach ($unassigned_sections as $u): ?>
        <li><?= htmlspecialchars($u['course_name'] . ' — ' . $u['section_name']) ?></li>
      <?php endforeach; ?>
    </ul>
    <a href="/admin/sections.php">Go to Sections →</a>
  </div>
<?php endif; ?>

<!-- ── GENERATE FORM ─────────────────────────────────────── -->
<h2>Generate New Timetable</h2>
<form method="POST">
  <input type="hidden" name="csrf_token"
         value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">

  <label>Semester
    <select name="semester" required>
      <option value="">— select —</option>
      <option value="Semester 1">Semester 1</option>
      <option value="Semester 2">Semester 2</option>
      <option value="Summer">Summer</option>
    </select>
  </label><br>

  <label>Academic Year
    <input type="text" name="academic_year"
           placeholder="e.g. 2024-2025" required
           value="<?= htmlspecialchars($_POST['academic_year'] ?? '') ?>">
  </label><br>

  <button type="submit" <?= $unassigned_sections ? 'disabled title="Resolve unassigned sections first"' : '' ?>>
    Generate Timetable
  </button>
</form>

<!-- ── EXISTING TIMETABLES ───────────────────────────────── -->
<?php if ($timetables): ?>
<h2>Generated Timetables</h2>
<table border="1" cellpadding="6">
  <tr>
    <th>ID</th>
    <th>Semester</th>
    <th>Academic Year</th>
    <th>Sections</th>
    <th>Actions</th>
  </tr>
  <?php foreach ($timetables as $t): ?>
  <tr>
    <td><?= $t['timetable_id'] ?></td>
    <td><?= htmlspecialchars($t['semester']) ?></td>
    <td><?= htmlspecialchars($t['academic_year']) ?></td>
    <td><?= $t['section_count'] ?></td>
    <td>
      <a href="/view.php?timetable_id=<?= $t['timetable_id'] ?>">View</a>
      <a href="/admin/export.php?timetable_id=<?= $t['timetable_id'] ?>">Export</a>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

</body>
</html>
