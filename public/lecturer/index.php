<?php
require __DIR__ . '/../../config/session.php';
requireRole('lecturer');

$user = currentUser();

// Get lecturer profile linked to this user
$stmt = db()->prepare("
    SELECT lecturer_id, name, email
    FROM lecturers
    WHERE user_id = ?
");
$stmt->execute([$user['user_id']]);
$lecturer = $stmt->fetch(PDO::FETCH_ASSOC);

// Get timetables that have sections assigned to this lecturer
$timetables = [];
if ($lecturer) {
    $stmt = db()->prepare("
        SELECT DISTINCT t.timetable_id, t.semester, t.academic_year
        FROM timetables t
        JOIN sections s ON s.timetable_id = t.timetable_id
        WHERE s.lecturer_id = ?
        ORDER BY t.academic_year DESC, t.semester
    ");
    $stmt->execute([$lecturer['lecturer_id']]);
    $timetables = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html>
<head><title>Lecturer Dashboard</title></head>
<body>

<div style="float:right; text-align:right">
  <strong><?= htmlspecialchars($user['username']) ?></strong><br>
  <span style="color:#888">Lecturer</span><br>
  <form method="POST" action="/logout.php" style="margin-top:4px">
    <input type="hidden" name="csrf_token"
           value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
    <button type="submit">Log out</button>
  </form>
</div>

<h1>Welcome, <?= htmlspecialchars($lecturer['name'] ?? $user['username']) ?></h1>

<?php if ($lecturer): ?>
  <p style="color:#555">
    <?= htmlspecialchars($lecturer['email']) ?>
  </p>
<?php else: ?>
  <p style="color:orange">
    Your account is not linked to a lecturer profile yet.
    Please contact the administrator.
  </p>
<?php endif; ?>

<h2>Your Timetables</h2>
<?php if (!$timetables): ?>
  <p>You have not been assigned to any sections yet.</p>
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
