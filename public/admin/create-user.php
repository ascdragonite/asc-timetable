<?php
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? '';

    // Validate
    if (!$username)                                          $errors[] = 'Username is required.';
    if (strlen($username) > 50)                              $errors[] = 'Username too long.';
    if (strlen($password) < 8)                               $errors[] = 'Password must be at least 8 characters.';
    if (!in_array($role, ['admin','lecturer','student']))     $errors[] = 'Invalid role.';

    if (!$errors) {
        try {
            $stmt = db()->prepare("
                INSERT INTO users (username, password_hash, role)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([
                $username,
                password_hash($password, PASSWORD_BCRYPT),
                $role
            ]);
            $success = "User \"$username\" created successfully.";
        } catch (PDOException $e) {
            // 23000 = duplicate entry
            $errors[] = $e->getCode() === '23000'
                ? 'Username already exists.'
                : 'Database error, please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>Create User</title></head>
<body>
  <h1>Create User</h1>

  <?php if ($success) : ?>
    <p style="color:green"><?= htmlspecialchars($success) ?></p>
  <?php endif; ?>

  <?php foreach ($errors as $e) : ?>
    <p style="color:red"><?= htmlspecialchars($e) ?></p>
  <?php endforeach; ?>

  <form method="POST">
    <input type="hidden" name="csrf_token"
           value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">

    <label>Username
      <input type="text" name="username"
             value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
    </label><br>

    <label>Password
      <input type="password" name="password" required>
    </label><br>

    <label>Role
      <select name="role">
        <?php foreach (['student','lecturer','admin'] as $r) : ?>
          <option value="<?= $r ?>" <?= (($_POST['role'] ?? '') === $r) ? 'selected' : '' ?>>
            <?= ucfirst($r) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label><br>

    <button type="submit">Create User</button>
  </form>

  <a href="/admin/manage-users.php">← Back to users</a>
</body>
</html>
