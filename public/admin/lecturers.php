<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require __DIR__ . '/../../config/session.php';
requireRole('admin');

$errors  = [];
$success = '';
$editing = null;

// ── DELETE ───────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    try {
        $stmt = db()->prepare("SELECT user_id FROM lecturers WHERE lecturer_id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        db()->beginTransaction();

        $stmt = db()->prepare("DELETE FROM lecturers WHERE lecturer_id = ?");
        $stmt->execute([$id]);

        if ($row['user_id']) {
            $stmt = db()->prepare("DELETE FROM users WHERE user_id = ?");
            $stmt->execute([$row['user_id']]);
        }

        db()->commit();
        $success = 'Lecturer deleted.';
    } catch (PDOException $e) {
        db()->rollBack();
        $errors[] = 'Cannot delete — this lecturer is assigned to a section.';
    }
}

// ── LOAD FOR EDIT ────────────────────────────────────────────
if (isset($_GET['edit'])) {
    $stmt = db()->prepare("
        SELECT l.*, u.username
        FROM lecturers l
        LEFT JOIN users u ON u.user_id = l.user_id
        WHERE l.lecturer_id = ?
    ");
    $stmt->execute([(int) $_GET['edit']]);
    $editing = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ── CREATE / UPDATE ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token.');
    }

    $name         = trim($_POST['name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $password     = $_POST['password'] ?? '';
    $edit_id      = (int) ($_POST['edit_id'] ?? 0);
    $account_mode = $_POST['account_mode'] ?? 'new';

    if (!$name)  $errors[] = 'Name is required.';
    if (!$email) $errors[] = 'Email is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';

    if (!$errors) {
        try {
            db()->beginTransaction();

            if ($edit_id) {
                // ── UPDATE ──────────────────────────────────────
                $stmt = db()->prepare("
                    UPDATE lecturers SET name = ?, email = ?
                    WHERE lecturer_id = ?
                ");
                $stmt->execute([$name, $email, $edit_id]);

                // Update linked user account if one exists
                $stmt = db()->prepare("
                    SELECT user_id FROM lecturers WHERE lecturer_id = ?
                ");
                $stmt->execute([$edit_id]);
                $linked_user_id = $stmt->fetchColumn();

                if ($linked_user_id) {
                    if (!$username) $errors[] = 'Username is required.';

                    if ($password && strlen($password) < 8) {
                        $errors[] = 'New password must be at least 8 characters.';
                    }

                    if (!$errors) {
                        if ($password) {
                            $stmt = db()->prepare("
                                UPDATE users SET username = ?, password_hash = ?
                                WHERE user_id = ?
                            ");
                            $stmt->execute([
                                $username,
                                password_hash($password, PASSWORD_BCRYPT),
                                $linked_user_id
                            ]);
                        } else {
                            $stmt = db()->prepare("
                                UPDATE users SET username = ? WHERE user_id = ?
                            ");
                            $stmt->execute([$username, $linked_user_id]);
                        }
                    }
                }

                if (!$errors) {
                    db()->commit();
                    $success = 'Lecturer updated.';
                    $editing = null;
                } else {
                    db()->rollBack();
                }

            } else {
                // ── CREATE ──────────────────────────────────────
                if ($account_mode === 'existing') {
                    $existing_user_id = (int) ($_POST['existing_user_id'] ?? 0);

                    if (!$existing_user_id) {
                        $errors[] = 'Please select an existing account.';
                        db()->rollBack();
                    } else {
                        $stmt = db()->prepare("
                            INSERT INTO lecturers (name, email, user_id)
                            VALUES (?, ?, ?)
                        ");
                        $stmt->execute([$name, $email, $existing_user_id]);
                        db()->commit();
                        $success = 'Lecturer created and linked to existing account.';
                    }

                } else {
                    // Create new login account
                    if (!$username)            $errors[] = 'Username is required.';
                    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';

                    if (!$errors) {
                        $stmt = db()->prepare("
                            INSERT INTO users (username, password_hash, role)
                            VALUES (?, ?, 'lecturer')
                        ");
                        $stmt->execute([
                            $username,
                            password_hash($password, PASSWORD_BCRYPT)
                        ]);
                        $new_user_id = db()->lastInsertId();

                        $stmt = db()->prepare("
                            INSERT INTO lecturers (name, email, user_id)
                            VALUES (?, ?, ?)
                        ");
                        $stmt->execute([$name, $email, $new_user_id]);
                        db()->commit();
                        $success = 'Lecturer created with new login account.';
                    } else {
                        db()->rollBack();
                    }
                }
            }
        } catch (PDOException $e) {
            db()->rollBack();
            $errors[] = $e->getCode() === '23000'
                ? 'Username or email already exists.'
                : 'Database error, please try again.';
        }
    }
}

// ── FETCH LIST ───────────────────────────────────────────────
$lecturers = db()->query("
    SELECT l.*, u.username,
           COUNT(s.section_id) AS section_count
    FROM lecturers l
    LEFT JOIN users u ON u.user_id = l.user_id
    LEFT JOIN sections s ON s.lecturer_id = l.lecturer_id
    GROUP BY l.lecturer_id
    ORDER BY l.name
")->fetchAll(PDO::FETCH_ASSOC);

// Fetch unlinked lecturer accounts for the "link existing" dropdown
$available_users = db()->query("
    SELECT u.user_id, u.username
    FROM users u
    WHERE u.role = 'lecturer'
    AND u.user_id NOT IN (
        SELECT user_id FROM lecturers WHERE user_id IS NOT NULL
    )
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
  <title>Manage Lecturers</title>
</head>
<body>

<h1>Lecturers</h1>
<a href="/admin/index.php">← Dashboard</a>

<?php foreach ($errors as $e) : ?>
  <p style="color:red"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success) : ?>
  <p style="color:green"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<!-- ── FORM ─────────────────────────────────────────────── -->
<h2><?= $editing ? 'Edit Lecturer'  : 'Add Lecturer' ?></h2>
<form method="POST">
  <input type="hidden" name="csrf_token"
         value="<?= $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)) ?>">
  <input type="hidden" name="edit_id"
         value="<?= $editing ? $editing['lecturer_id']  : 0 ?>">

  <label>Full Name
    <input type="text" name="name" required
           value="<?= htmlspecialchars($editing['name'] ?? $_POST['name'] ?? '') ?>">
  </label><br>

  <label>Email
    <input type="email" name="email" required
           value="<?= htmlspecialchars($editing['email'] ?? $_POST['email'] ?? '') ?>">
  </label><br>

  <?php if ($editing) : ?>
    <!-- Edit mode : just show username/password fields -->
    <label>Login Username
      <input type="text" name="username"
             value="<?= htmlspecialchars($editing['username'] ?? '') ?>">
    </label><br>
    <label>Password <small>(leave blank to keep current)</small>
      <input type="password" name="password">
    </label><br>

  <?php else : ?>
    <!-- Create mode : choose new or existing account -->
    <label>Login Account
      <select name="account_mode" id="account_mode" onchange="toggleAccountFields()">
        <option value="new">Create new login</option>
        <?php if ($available_users) : ?>
          <option value="existing">Link existing account</option>
        <?php endif; ?>
      </select>
    </label><br>

    <div id="new_account_fields">
      <label>Username
        <input type="text" name="username"
               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
      </label><br>
      <label>Password
        <input type="password" name="password">
      </label><br>
    </div>

    <div id="existing_account_fields" style="display:none">
      <label>Existing User Account
        <select name="existing_user_id">
          <option value="">— select —</option>
          <?php foreach ($available_users as $u) : ?>
            <option value="<?= $u['user_id'] ?>">
                <?= htmlspecialchars($u['username']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label><br>
    </div>

    <script>
    function toggleAccountFields() {
        const mode = document.getElementById('account_mode').value;
        document.getElementById('new_account_fields').style.display =
            mode === 'new' ? 'block'  : 'none';
        document.getElementById('existing_account_fields').style.display =
            mode === 'existing' ? 'block'  : 'none';
    }
    </script>
  <?php endif; ?>

  <button type="submit"><?= $editing ? 'Update Lecturer'  : 'Create Lecturer' ?></button>
  <?php if ($editing) : ?>
    <a href="/admin/lecturers.php">Cancel</a>
  <?php endif; ?>
</form>

<!-- ── LIST ─────────────────────────────────────────────── -->
<h2>All Lecturers</h2>
<?php if (!$lecturers) : ?>
  <p>No lecturers yet.</p>
<?php else : ?>
<table border="1" cellpadding="6">
  <tr>
    <th>ID</th>
    <th>Name</th>
    <th>Email</th>
    <th>Username</th>
    <th>Sections</th>
    <th>Actions</th>
  </tr>
    <?php foreach ($lecturers as $l) : ?>
  <tr>
    <td><?= $l['lecturer_id'] ?></td>
    <td><?= htmlspecialchars($l['name']) ?></td>
    <td><?= htmlspecialchars($l['email']) ?></td>
    <td><?= htmlspecialchars($l['username'] ?? '—') ?></td>
    <td><?= $l['section_count'] ?></td>
    <td>
      <a href="?edit=<?= $l['lecturer_id'] ?>">Edit</a>
        <?php if ($l['section_count'] == 0) : ?>
        <a href="?delete=<?= $l['lecturer_id'] ?>"
           onclick="return confirm('Delete <?= htmlspecialchars($l['name']) ?> and their login account?')">
          Delete
        </a>
        <?php else : ?>
        <span style="color:grey" title="Assigned to sections">Delete</span>
        <?php endif; ?>
    </td>
  </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

</body>
</html>
