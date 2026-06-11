<?php
require __DIR__ . '/../../config/session.php';
require __DIR__ . '/../../includes/conflict_checker.php';
requireRole('admin');

// ── LOAD SECTION ─────────────────────────────────────────────
$section_id = (int) ($_GET['section_id'] ?? $_POST['section_id'] ?? 0);

if (!$section_id) {
    header('Location: /admin/sections.php');
    exit;
}

$stmt = db()->prepare("
    SELECT s.*,
           c.course_name,
           t.day_of_week, t.start_time, t.end_time,
           t.timeslot_id AS current_timeslot_id
    FROM sections s
    JOIN courses c        ON c.course_id   = s.course_id
    LEFT JOIN timeslots t ON t.timeslot_id = s.timeslot_id
    WHERE s.section_id = ?
");
$stmt->execute([$section_id]);
$section = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$section) {
    header('Location: /admin/sections.php');
    exit;
}

$errors    = [];
$conflicts = [];
$success   = '';

// ── HANDLE SUBMIT ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $lecturer_id = (int) ($_POST['lecturer_id'] ?? 0);
    $room_id     = (int) ($_POST['room_id'] ?? 0);
    $day_of_week = trim($_POST['day_of_week'] ?? '');
    $start_time  = trim($_POST['start_time'] ?? '');
    $end_time    = trim($_POST['end_time'] ?? '');

    // ── VALIDATE ─────────────────────────────────────────────
    if (!$lecturer_id) $errors[] = 'Please select a lecturer.';
    if (!$room_id)     $errors[] = 'Please select a room.';
    if (!$day_of_week) $errors[] = 'Please select a day.';
    if (!$start_time)  $errors[] = 'Start time is required.';
    if (!$end_time)    $errors[] = 'End time is required.';

    if ($start_time && $end_time && $end_time <= $start_time) {
        $errors[] = 'End time must be after start time.';
    }

    if (!$errors) {
        // ── CONFLICT CHECK ───────────────────────────────────
        $conflicts = checkConflicts(
            $section_id,
            $lecturer_id,
            $room_id,
            $day_of_week,
            $start_time,
            $end_time
        );

        if (!$conflicts) {
            try {
                db()->beginTransaction();

                // Upsert timeslot — reuse if identical one exists
                $stmt = db()->prepare("
                    SELECT timeslot_id FROM timeslots
                    WHERE day_of_week = ? AND start_time = ? AND end_time = ?
                ");
                $stmt->execute([$day_of_week, $start_time, $end_time]);
                $existing_timeslot = $stmt->fetchColumn();

                if ($existing_timeslot) {
                    $timeslot_id = $existing_timeslot;
                } else {
                    $stmt = db()->prepare("
                        INSERT INTO timeslots (day_of_week, start_time, end_time)
                        VALUES (?, ?, ?)
                    ");
                    $stmt->execute([$day_of_week, $start_time, $end_time]);
                    $timeslot_id = db()->lastInsertId();
                }

                // Save assignment to section
                $stmt = db()->prepare("
                    UPDATE sections
                    SET lecturer_id = ?, room_id = ?, timeslot_id = ?
                    WHERE section_id = ?
                ");
                $stmt->execute([$lecturer_id, $room_id, $timeslot_id, $section_id]);

                db()->commit();
                $success = 'Assignment saved successfully.';

                // Reload section to reflect changes
                $stmt = db()->prepare("
                    SELECT s.*,
                           c.course_name,
                           t.day_of_week, t.start_time, t.end_time,
                           t.timeslot_id AS current_timeslot_id
                    FROM sections s
                    JOIN courses c        ON c.course_id   = s.course_id
                    LEFT JOIN timeslots t ON t.timeslot_id = s.timeslot_id
                    WHERE s.section_id = ?
                ");
                $stmt->execute([$section_id]);
                $section = $stmt->fetch(PDO::FETCH_ASSOC);

            } catch (PDOException $e) {
                db()->rollBack();
                $errors[] = 'Database error, please try again.';
            }
        }
    }
}

// ── FETCH DROPDOWNS ───────────────────────────────────────────
$lecturers = db()->query("
    SELECT lecturer_id, name FROM lecturers ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$rooms = db()->query("
    SELECT room_id, room_name, capacity FROM rooms ORDER BY room_name
")->fetchAll(PDO::FETCH_ASSOC);

$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
?>
<!DOCTYPE html>
<html>
<head><title>Assign Section</title></head>
<body>

<h1>Assign: <?= htmlspecialchars($section['course_name'] . ' — ' . $section['section_name']) ?></h1>
<a href="/admin/sections.php">← Back to Sections</a>

<!-- ── CURRENT ASSIGNMENT STATUS ────────────────────────── -->
<h2>Current Assignment</h2>
<table border="1" cellpadding="6">
  <tr><th>Class Size</th><td><?= $section['class_size'] ?></td></tr>
  <tr>
    <th>Lecturer</th>
    <td><?= $section['lecturer_id']
            ? htmlspecialchars($section['lecturer_name'] ?? '—')
            : '<span style="color:orange">Not assigned</span>' ?></td>
  </tr>
  <tr>
    <th>Room</th>
    <td><?= $section['room_id']
            ? htmlspecialchars($section['room_name'] ?? '—')
            : '<span style="color:orange">Not assigned</span>' ?></td>
  </tr>
  <tr>
    <th>Timeslot</th>
    <td><?= $section['day_of_week']
            ? htmlspecialchars($section['day_of_week'] . ' ' . substr($section['start_time'], 0, 5) . '–' . substr($section['end_time'], 0, 5))
            : '<span style="color:orange">Not assigned</span>' ?></td>
  </tr>
</table>

<!-- ── CONFLICT MESSAGES ────────────────────────────────── -->
<?php if ($conflicts): ?>
  <div style="background:#fff3cd; border:1px solid #ffc107; padding:10px; margin:10px 0">
    <strong>⚠ Conflicts detected — assignment not saved:</strong>
    <ul>
      <?php foreach ($conflicts as $c): ?>
        <li><?= $c ?></li>
      <?php endforeach; ?>
    </ul>
    <p>Please adjust your selection and try again.</p>
  </div>
<?php endif; ?>

<?php foreach ($errors as $e): ?>
  <p style="color:red"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>

<?php if ($success): ?>
  <p style="color:green"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<!-- ── ASSIGNMENT FORM ───────────────────────────────────── -->
<h2>New Assignment</h2>
<form method="POST">
  <input type="hidden" name="csrf_token"
         value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
  <input type="hidden" name="section_id" value="<?= $section_id ?>">

  <label>Lecturer
    <select name="lecturer_id" required>
      <option value="">— select lecturer —</option>
      <?php foreach ($lecturers as $l): ?>
        <option value="<?= $l['lecturer_id'] ?>"
          <?= (($_POST['lecturer_id'] ?? $section['lecturer_id']) == $l['lecturer_id']) ? 'selected' : '' ?>>
          <?= htmlspecialchars($l['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label><br>

  <label>Room
    <select name="room_id" required>
      <option value="">— select room —</option>
      <?php foreach ($rooms as $r): ?>
        <option value="<?= $r['room_id'] ?>"
          <?= (($_POST['room_id'] ?? $section['room_id']) == $r['room_id']) ? 'selected' : '' ?>>
          <?= htmlspecialchars($r['room_name']) ?> (capacity: <?= $r['capacity'] ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </label><br>

  <label>Day
    <select name="day_of_week" required>
      <option value="">— select day —</option>
      <?php foreach ($days as $d): ?>
        <option value="<?= $d ?>"
          <?= (($_POST['day_of_week'] ?? $section['day_of_week']) === $d) ? 'selected' : '' ?>>
          <?= $d ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label><br>

  <label>Start Time
    <input type="time" name="start_time" required
           value="<?= htmlspecialchars($_POST['start_time'] ?? substr($section['start_time'] ?? '', 0, 5)) ?>">
  </label><br>

  <label>End Time
    <input type="time" name="end_time" required
           value="<?= htmlspecialchars($_POST['end_time'] ?? substr($section['end_time'] ?? '', 0, 5)) ?>">
  </label><br>

  <button type="submit">Save Assignment</button>
</form>

</body>
</html>
