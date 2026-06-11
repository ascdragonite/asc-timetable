<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$errors  = [];
$success = '';
$editing = null;

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    try {
        $stmt = db()->prepare("DELETE FROM rooms WHERE room_id = ?");
        $stmt->execute([$id]);
        $success = 'Room deleted.';
    } catch (PDOException $e) {
        $errors[] = 'Cannot delete — this room is assigned to a section.';
    }
}

if (isset($_GET['edit'])) {
    $stmt = db()->prepare("SELECT * FROM rooms WHERE room_id = ?");
    $stmt->execute([(int) $_GET['edit']]);
    $editing = $stmt->fetch(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $room_name = trim($_POST['room_name'] ?? '');
    $capacity  = (int) ($_POST['capacity'] ?? 0);
    $edit_id   = (int) ($_POST['edit_id'] ?? 0);

    if (!$room_name)    $errors[] = 'Room name is required.';
    if ($capacity <= 0) $errors[] = 'Capacity must be a positive number.';

    if (!$errors) {
        if ($edit_id) {
            $stmt = db()->prepare("
                UPDATE rooms SET room_name = ?, capacity = ?
                WHERE room_id = ?
            ");
            $stmt->execute([$room_name, $capacity, $edit_id]);
            $success = 'Room updated.';
        } else {
            $stmt = db()->prepare("
                INSERT INTO rooms (room_name, capacity) VALUES (?, ?)
            ");
            $stmt->execute([$room_name, $capacity]);
            $success = 'Room created.';
        }
        $editing = null;
    }
}

$rooms = db()->query("
    SELECT r.*, COUNT(s.section_id) AS section_count
    FROM rooms r
    LEFT JOIN sections s ON s.room_id = r.room_id
    GROUP BY r.room_id
    ORDER BY r.room_name
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head><title>Manage Rooms</title></head>
<body>

<h1>Rooms</h1>
<a href="/admin/index.php">← Dashboard</a>

<?php foreach ($errors as $e) : ?>
  <p style="color:red"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success) : ?>
  <p style="color:green"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<h2><?= $editing ? 'Edit Room'  : 'Add Room' ?></h2>
<form method="POST">
  <input type="hidden" name="csrf_token"
         value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
  <input type="hidden" name="edit_id"
         value="<?= $editing ? $editing['room_id']  : 0 ?>">

  <label>Room Name
    <input type="text" name="room_name" required
           value="<?= htmlspecialchars($editing['room_name'] ?? $_POST['room_name'] ?? '') ?>">
  </label><br>

  <label>Capacity
    <input type="number" name="capacity" min="1" required
           value="<?= htmlspecialchars($editing['capacity'] ?? $_POST['capacity'] ?? '') ?>">
  </label><br>

  <button type="submit"><?= $editing ? 'Update Room'  : 'Add Room' ?></button>
  <?php if ($editing) : ?>
    <a href"/admin/rooms.php">Cancel</a>
  <?php endif; ?>
</form>

<h2>All Rooms</h2>
<?php if (!$rooms) : ?>
  <p>No rooms yet.</p>
<?php else : ?>
<table border="1" cellpadding="6">
  <tr>
    <th>ID</th>
    <th>Name</th>
    <th>Capacity</th>
    <th>Sections</th>
    <th>Actions</th>
  </tr>
    <?php foreach ($rooms as $r) : ?>
  <tr>
    <td><?= $r['room_id'] ?></td>
    <td><?= htmlspecialchars($r['room_name']) ?></td>
    <td><?= $r['capacity'] ?></td>
    <td><?= $r['section_count'] ?></td>
    <td>
      <a href="?edit=<?= $r['room_id'] ?>">Edit</a>
        <?php if ($r['section_count'] == 0) : ?>
        <a href="?delete=<?= $r['room_id'] ?>"
           onclick="return confirm('Delete <?= htmlspecialchars($r['room_name']) ?>?')">
          Delete
        </a>
        <?php else : ?>
        <span style="color:grey" title="Assigned to a section">Delete</span>
        <?php endif; ?>
    </td>
  </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

</body>
</html>
