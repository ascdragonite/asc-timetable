<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $target_id = (int) ($_POST['user_id'] ?? 0);
    $action    = $_POST['action'] ?? '';

    // Prevent admin from modifying themselves
    if ($target_id === (int) $_SESSION['user_id']) {
        $error = "You can't modify your own account here.";
    } elseif ($action === 'change_role') {
        $new_role = $_POST['role'] ?? '';
        if (in_array($new_role, ['admin', 'lecturer', 'student'])) {
            $stmt = db()->prepare("UPDATE users SET role = ? WHERE user_id = ?");
            $stmt->execute([$new_role, $target_id]);
            $success = 'Role updated.';
        } else {
            $error = 'Invalid role.';
        }
    } elseif ($action === 'delete') {
        $stmt = db()->prepare("DELETE FROM users WHERE user_id = ?");
        $stmt->execute([$target_id]);
        $success = 'User deleted.';
    }
}

$users = db()->query("SELECT user_id, username, role FROM users ORDER BY role, username")
             ->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head><title>Manage Users</title></head>
<body>
  <h1>Manage Users</h1>
  <a href="/admin/create-user.php">+ Create New User</a>

  <?php if ($success) : ?>
    <p style="color:green"><?= htmlspecialchars($success) ?></p>
  <?php endif; ?>
  <?php if ($error) : ?>
    <p style="color:red"><?= htmlspecialchars($error) ?></p>
  <?php endif; ?>

  <table border="1" cellpadding="6">
    <tr>
      <th>ID</th><th>Username</th><th>Role</th><th>Change Role</th><th>Delete</th>
    </tr>
    <?php foreach ($users as $u) : ?>
    <tr>
      <td><?= $u['user_id'] ?></td>
      <td><?= htmlspecialchars($u['username']) ?></td>
      <td><?= $u['role'] ?></td>

      <!-- Change role -->
      <td>
        <?php if ($u['user_id'] !== (int)$_SESSION['user_id']) : ?>
        <form method="POST" style="display:inline">
          <input type="hidden" name="csrf_token"
                 value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
          <input type="hidden" name="action"  value="change_role">
          <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
          <select name="role">
            <?php foreach (['student','lecturer','admin'] as $r) : ?>
              <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>>
                <?= ucfirst($r) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <button type="submit">Save</button>
        </form>
        <?php else : ?>
          <em>You</em>
        <?php endif; ?>
      </td>

      <!-- Delete -->
      <td>
        <?php if ($u['user_id'] !== (int)$_SESSION['user_id']) : ?>
        <form method="POST"
              onsubmit="return confirm('Delete <?= htmlspecialchars($u['username']) ?>?')">
          <input type="hidden" name="csrf_token"
                 value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
          <input type="hidden" name="action"  value="delete">
          <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
          <button type="submit">Delete</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</body>
</html>
