<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$user = currentUser();

// Latest timetable for quick link
$latest_timetable = db()->query("
    SELECT timetable_id, semester, academic_year
    FROM timetables
    ORDER BY created_at DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head><title>Admin Dashboard</title></head>
<body>

<div style="float:right; text-align:right">
  <strong><?= htmlspecialchars($user['username']) ?></strong><br>
  <span style="color:#888">Administrator</span><br>
  <form method="POST" action="/logout.php" style="margin-top:4px">
    <input type="hidden" name="csrf_token"
           value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
    <button type="submit">Log out</button>
  </form>
</div>

<h1>Admin Dashboard</h1>

<!-- ── QUICK STATS ───────────────────────────────────────── -->
<?php
$stats = [
    'Courses'   => db()->query("SELECT COUNT(*) FROM courses")->fetchColumn(),
    'Rooms'     => db()->query("SELECT COUNT(*) FROM rooms")->fetchColumn(),
    'Lecturers' => db()->query("SELECT COUNT(*) FROM lecturers")->fetchColumn(),
    'Sections'  => db()->query("SELECT COUNT(*) FROM sections")->fetchColumn(),
    'Unassigned sections' => db()->query("
        SELECT COUNT(*) FROM sections
        WHERE lecturer_id IS NULL OR room_id IS NULL OR timeslot_id IS NULL
    ")->fetchColumn(),
];
?>
<table border="1" cellpadding="8" style="margin-bottom:24px">
  <?php foreach ($stats as $label => $count): ?>
  <tr>
    <td><?= $label ?></td>
    <td><strong><?= $count ?></strong></td>
  </tr>
  <?php endforeach; ?>
</table>

<!-- ── NAV ──────────────────────────────────────────────── -->
<h2>Manage</h2>
<ul>
  <li><a href="/admin/courses.php">Courses</a></li>
  <li><a href="/admin/rooms.php">Rooms</a></li>
  <li><a href="/admin/lecturers.php">Lecturers</a></li>
  <li><a href="/admin/sections.php">Sections</a></li>
  <li><a href="/admin/manage-users.php">User Accounts</a></li>
</ul>

<h2>Timetable</h2>
<ul>
  <li><a href="/admin/timetable.php">Generate Timetable</a></li>
  <?php if ($latest_timetable): ?>
    <li>
      <a href="/admin/view.php?timetable_id=<?= $latest_timetable['timetable_id'] ?>">
        View Latest —
        <?= htmlspecialchars($latest_timetable['semester'] . ' ' . $latest_timetable['academic_year']) ?>
      </a>
    </li>
    <li>
      <a href="/admin/export.php?timetable_id=<?= $latest_timetable['timetable_id'] ?>">
        Export Latest
      </a>
    </li>
  <?php else: ?>
    <li style="color:#888">No timetable generated yet</li>
  <?php endif; ?>
</ul>

</body>
</html>
