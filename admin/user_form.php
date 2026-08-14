<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
$errors = [];

function load_technician(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, username, full_name, role FROM users WHERE id = ? AND role = 'technician'");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$editUser = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $postEditId = (int) ($_POST['user_id'] ?? 0);
    if ($postEditId > 0) {
        $editUser = load_technician($pdo, $postEditId);
        if (!$editUser) {
            http_response_code(404);
            echo 'Technician not found.';
            exit;
        }
    }
} else {
    $getId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($getId > 0) {
        $editUser = load_technician($pdo, $getId);
        if (!$editUser) {
            http_response_code(404);
            echo 'Technician not found.';
            exit;
        }
    }
}

$isEdit = $editUser !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    $username = trim((string) ($_POST['username'] ?? ''));
    $full_name = trim((string) ($_POST['full_name'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');

    if ($username === '' || $full_name === '') {
        $errors[] = 'Username and full name are required.';
    }

    if ($isEdit) {
        $pwChange = $password !== '' || $password2 !== '';
        if ($pwChange) {
            if (strlen($password) < 8) {
                $errors[] = 'New password must be at least 8 characters.';
            }
            if ($password !== $password2) {
                $errors[] = 'Passwords do not match.';
            }
        }
    } else {
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $password2) {
            $errors[] = 'Passwords do not match.';
        }
    }

    $excludeId = $isEdit ? (int) $editUser['id'] : 0;
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
        $stmt->execute([$username, $excludeId]);
        if ($stmt->fetch()) {
            $errors[] = 'That username is already taken.';
        }
    }

    if (!$errors) {
        if (!$isEdit) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, password_hash, role, full_name) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$username, $hash, 'technician', $full_name]);
            flash_set('ok', 'Technician account created.');
        } else {
            $id = (int) $editUser['id'];
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE users SET username = ?, full_name = ?, password_hash = ? WHERE id = ? AND role = ?');
                $stmt->execute([$username, $full_name, $hash, $id, 'technician']);
            } else {
                $stmt = $pdo->prepare('UPDATE users SET username = ?, full_name = ? WHERE id = ? AND role = ?');
                $stmt->execute([$username, $full_name, $id, 'technician']);
            }
            flash_set('ok', 'Technician updated.');
        }
        header('Location: ' . url('admin/users.php'));
        exit;
    }
} elseif ($editUser && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_POST['username'] = $editUser['username'];
    $_POST['full_name'] = $editUser['full_name'];
}

$pageTitle = $isEdit ? 'Edit technician' : 'Add technician';
$navSection = 'admin';
$active = 'users';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1><?= e($pageTitle) ?></h1>
<?php if ($isEdit): ?>
    <p style="color:var(--muted);max-width:520px;"></p>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>
<div class="card">
    <form method="post" action="">
        <?= csrf_field() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="user_id" value="<?= (int) $editUser['id'] ?>">
        <?php endif; ?>
        <div class="form-group">
            <label for="username">Username (login)</label>
            <input type="text" id="username" name="username" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" required value="<?= e($_POST['full_name'] ?? '') ?>">
        </div>
        <?php if ($isEdit): ?>
            <div class="form-group">
                <label for="password">New password (optional)</label>
                <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" placeholder="Leave blank to keep current password">
            </div>
            <div class="form-group">
                <label for="password2">Confirm new password</label>
                <input type="password" id="password2" name="password2" autocomplete="new-password" minlength="8" placeholder="Leave blank to keep current password">
            </div>
        <?php else: ?>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="new-password" minlength="8">
            </div>
            <div class="form-group">
                <label for="password2">Confirm password</label>
                <input type="password" id="password2" name="password2" required autocomplete="new-password" minlength="8">
            </div>
        <?php endif; ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Create account' ?></button>
            <a class="btn btn-ghost" href="<?= e(url('admin/users.php')) ?>">Cancel</a>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
