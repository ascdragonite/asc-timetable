<?php

require __DIR__ . '/../config/session.php';
requireLogin();

$timetable_id = (int) ($_GET['timetable_id'] ?? 0);
$role         = currentRole();

// ── FETCH TIMETABLE META ──────────────────────────────────────
if ($timetable_id) {
    $stmt = db()->prepare("SELECT * FROM timetables WHERE timetable_id = ?");
    $stmt->execute([$timetable_id]);
    $timetable = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    // Default to most recent timetable
    $timetable = db()->query("
        SELECT * FROM timetables ORDER BY created_at DESC LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);
}

if (!$timetable) {
    echo '<p>No timetable has been generated yet.</p>';
    exit;
}

// ── FETCH SECTIONS ────────────────────────────────────────────
// Filter by role
$params = [$timetable['timetable_id']];

if ($role === 'lecturer') {
    // Lecturer sees only their own sections
    $user_id = $_SESSION['user_id'];
    $sql = "
        SELECT s.section_name, s.class_size,
               c.course_name,
               l.name        AS lecturer_name,
               r.room_name,
               t.day_of_week, t.start_time, t.end_time
        FROM sections s
        JOIN courses   c ON c.course_id   = s.course_id
        JOIN lecturers l ON l.lecturer_id = s.lecturer_id
        JOIN rooms     r ON r.room_id     = s.room_id
        JOIN timeslots t ON t.timeslot_id = s.timeslot_id
        WHERE s.timetable_id = ?
        AND   l.user_id      = ?
        ORDER BY t.day_of_week, t.start_time
    ";
    $params[] = $user_id;

} else {
    // Admin and student see all sections
    $sql = "
        SELECT s.section_name, s.class_size,
               c.course_name,
               l.name        AS lecturer_name,
               r.room_name,
               t.day_of_week, t.start_time, t.end_time
        FROM sections s
        JOIN courses   c ON c.course_id   = s.course_id
        JOIN lecturers l ON l.lecturer_id = s.lecturer_id
        JOIN rooms     r ON r.room_id     = s.room_id
        JOIN timeslots t ON t.timeslot_id = s.timeslot_id
        WHERE s.timetable_id = ?
        ORDER BY t.day_of_week, t.start_time
    ";
}

$stmt = db()->prepare($sql);
$stmt->execute($params);
$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── BUILD GRID DATA ───────────────────────────────────────────
$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

// Collect all unique timeslots for row headers
$timeslots = [];
foreach ($sections as $s) {
    $key = substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5);
    $timeslots[$key] = true;
}
ksort($timeslots);
$timeslots = array_keys($timeslots);

// Index sections by day and timeslot for easy grid lookup
$grid = [];
foreach ($sections as $s) {
    $slot = substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5);
    $grid[$s['day_of_week']][$slot][] = $s;
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Timetable — <?= htmlspecialchars($timetable['semester'] . ' ' . $timetable['academic_year']) ?></title>
  <style>
    table  { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #ccc; padding: 8px; vertical-align: top; min-width: 120px; }
    th     { background: #f0f0f0; text-align: center; }
    .cell  { font-size: 0.85em; padding-bottom: 0.25rem; padding-top:0.25rem; border-bottom: 1px solid #bcbdbe; }
    .cell:last-child { border-bottom: none; }
    .course    { font-weight: bold; }
    .details   { color: #555; }
  </style>
</head>
<body>

<h1>
  Timetable —
  <?= htmlspecialchars($timetable['semester'] . ' ' . $timetable['academic_year']) ?>
</h1>

<?php if ($role === 'admin'): ?>
  <a href="/admin/timetable.php">← Back</a>
  <a href="/admin/export.php?timetable_id=<?= $timetable['timetable_id'] ?>"
     style="margin-left:16px">Export / Print</a>
<?php elseif ($role === 'lecturer'): ?>
  <a href="/lecturer/index.php">← Dashboard</a>
<?php else: ?>
  <a href="/student/index.php">← Dashboard</a>
<?php endif; ?>

<?php if (!$sections): ?>
  <p>No sections found for your schedule.</p>
<?php else: ?>

<!-- ── WEEKLY GRID ───────────────────────────────────────── -->
<table>
  <tr>
    <th>Time</th>
    <?php foreach ($days as $day): ?>
      <th><?= $day ?></th>
    <?php endforeach; ?>
  </tr>

  <?php foreach ($timeslots as $slot): ?>
  <tr>
    <td><strong><?= $slot ?></strong></td>
    <?php foreach ($days as $day): ?>
      <td>
        <?php if (!empty($grid[$day][$slot])): ?>
          <?php foreach ($grid[$day][$slot] as $entry): ?>
            <div class="cell">
              <div class="course">
                <?= htmlspecialchars($entry['course_name']) ?>
              </div>
              <div class="details">
                <?= htmlspecialchars($entry['section_name']) ?><br>
                <?= htmlspecialchars($entry['room_name']) ?><br>
                <?= htmlspecialchars($entry['lecturer_name']) ?>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </td>
    <?php endforeach; ?>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

</body>
</html>
