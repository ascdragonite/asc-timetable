<?php
require __DIR__ . '/../../config/session.php';
requireRole('student');

$user = currentUser();

$timetables = db()->query("
    SELECT timetable_id, semester, academic_year
    FROM timetables
    ORDER BY academic_year DESC, semester
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head><title>HUST Timetable</title></head>
<body>

<div style="float:right; text-align:right">
  <strong><?= htmlspecialchars($user['username']) ?></strong><br>
  <span style="color:#888">Student</span><br>
  <form method="POST" action="/logout.php" style="margin-top:4px">
    <input type="hidden" name="csrf_token"
           value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
    <button type="submit">Log out</button>
  </form>
</div>

<h1>Welcome, <?= htmlspecialchars($user['username']) ?></h1>

<h2>Timetables</h2>
<?php if (!$timetables): ?>
  <p>No timetable has been published yet. Check back later.</p>
<?php else: ?>
  <ul>
    <?php foreach ($timetables as $t): ?>
      <li>
        <a href="/view.php?timetable_id=<?= $t['timetable_id'] ?>">
          <?= htmlspecialchars($t['semester'] . ' ' . $t['academic_year']) ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

</body>
</html>
