<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$timetable_id = (int) ($_GET['timetable_id'] ?? 0);
if (!$timetable_id) {
    header('Location: /admin/timetable.php');
    exit;
}

$stmt = db()->prepare("SELECT * FROM timetables WHERE timetable_id = ?");
$stmt->execute([$timetable_id]);
$timetable = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$timetable) {
    header('Location: /admin/timetable.php');
    exit;
}

$sections = db()->prepare("
    SELECT s.section_name,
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
");
$sections->execute([$timetable_id]);
$sections = $sections->fetchAll(PDO::FETCH_ASSOC);

$days      = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
$timeslots = [];
foreach ($sections as $s) {
    $key = substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5);
    $timeslots[$key] = true;
}
ksort($timeslots);
$timeslots = array_keys($timeslots);

$grid = [];
foreach ($sections as $s) {
    $slot = substr($s['start_time'], 0, 5) . '–' . substr($s['end_time'], 0, 5);
    $grid[$s['day_of_week']][$slot][] = $s;
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Export — <?= htmlspecialchars($timetable['semester'] . ' ' . $timetable['academic_year']) ?></title>
  <style>
    body   { font-family: Arial, sans-serif; font-size: 12px; }
    h1     { text-align: center; }
    table  { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #000; padding: 6px; vertical-align: top; }
    th     { background: #ddd; text-align: center; }
    .cell  { font-size: 0.85em; padding-bottom: 0.25rem; padding-top:0.25rem; border-bottom: 1px solid #000000; }
    .cell:last-child { border-bottom: none; }
    .course  { font-weight: bold; }
    .no-print { margin-bottom: 16px; }
    @media print {
      .no-print { display: none; }
    }
  </style>
</head>
<body>

<div class="no-print">
  <button onclick="window.print()">Print / Save as PDF</button>
  <a href="/view.php?timetable_id=<?= $timetable_id ?>"
     style="margin-left:16px">← Back to View</a>
</div>

<h1>
  HUST Timetable —
  <?= htmlspecialchars($timetable['semester'] . ' ' . $timetable['academic_year']) ?>
</h1>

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
              <div class="course"><?= htmlspecialchars($entry['course_name']) ?></div>
              <div><?= htmlspecialchars($entry['section_name']) ?></div>
              <div><?= htmlspecialchars($entry['room_name']) ?></div>
              <div><?= htmlspecialchars($entry['lecturer_name']) ?></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </td>
    <?php endforeach; ?>
  </tr>
  <?php endforeach; ?>
</table>

</body>
</html>
