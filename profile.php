<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo = db();
ensure_profile_schema($pdo);
ensure_customer_schema($pdo);

$session = current_user();
$uid = $session['id'];
$profile = load_user_profile($pdo, $uid);
if (!$profile) {
    http_response_code(404);
    echo 'User not found.';
    exit;
}

$errors = [];
$pwErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $full_name = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        if ($full_name === '') {
            $errors[] = 'Full name is required.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }

        if ($profile['role'] === 'customer') {
            if ($phone === '' || $address === '') {
                $errors[] = 'Phone and service address are required for customer accounts.';
            }
        }

        if (!$errors) {
            if ($profile['role'] === 'customer') {
                $stmt = $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, phone = ?, address = ? WHERE id = ?'
                );
                $stmt->execute([$full_name, $email !== '' ? $email : null, $phone, $address, $uid]);
            } else {
                $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?');
                $stmt->execute([$full_name, $email !== '' ? $email : null, $uid]);
            }
            refresh_user_session($pdo, $uid);
            flash_set('ok', 'Profile updated.');
            header('Location: ' . url('profile.php'));
            exit;
        }
    }

    if ($action === 'upload_photo') {
        $result = save_image_upload(
            $_FILES['profile_photo'] ?? [],
            uploads_base_dir() . '/profiles',
            'user_' . $uid
        );
        if (!$result['ok']) {
            $errors[] = $result['error'] ?? 'Could not upload photo.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET profile_photo = ? WHERE id = ?');
            $stmt->execute([$result['path'], $uid]);
            refresh_user_session($pdo, $uid);
            flash_set('ok', 'Profile picture updated.');
            header('Location: ' . url('profile.php'));
            exit;
        }
    }

    if ($action === 'change_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $password2 = (string) ($_POST['password2'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($current, $row['password_hash'])) {
            $pwErrors[] = 'Current password is incorrect.';
        }
        if (strlen($password) < 8) {
            $pwErrors[] = 'New password must be at least 8 characters.';
        }
        if ($password !== $password2) {
            $pwErrors[] = 'New passwords do not match.';
        }

        if (!$pwErrors) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $up = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $up->execute([$hash, $uid]);
            flash_set('ok', 'Password updated.');
            header('Location: ' . url('profile.php#password'));
            exit;
        }
    }
}

$profile = load_user_profile($pdo, $uid) ?: $profile;
$flash = flash_get('ok');
$role = $profile['role'];
$navSection = $role === 'admin' ? 'admin' : ($role === 'customer' ? 'customer' : 'tech');
$pageTitle = 'My profile';
$active = 'profile';
$avatarUrl = user_avatar_url($profile['profile_photo'] ?? null);

require __DIR__ . '/includes/header.php';
?>
<h1>My profile</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="grid-2">
    <div class="card profile-card">
        <h2>Profile picture</h2>
        <div class="profile-avatar-wrap">
            <img src="<?= e($avatarUrl) ?>" alt="Your profile" class="profile-avatar-lg">
        </div>
        <form method="post" action="" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_photo">
            <div class="form-group">
                <label for="profile_photo">Upload new photo (JPG, PNG, WebP, max 2 MB)</label>
                <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <button type="submit" class="btn btn-primary">Save photo</button>
        </form>
    </div>

    <div class="card">
        <h2>Account details</h2>
        <form method="post" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">
            <div class="form-group">
                <label>Username</label>
                <input type="text" value="<?= e($profile['username']) ?>" disabled>
            </div>
            <div class="form-group">
                <label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" required value="<?= e($_POST['full_name'] ?? $profile['full_name']) ?>">
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?= e($_POST['email'] ?? $profile['email'] ?? '') ?>">
            </div>
            <?php if ($role === 'customer'): ?>
                <div class="form-group">
                    <label for="phone">Contact phone</label>
                    <input type="text" id="phone" name="phone" required value="<?= e($_POST['phone'] ?? $profile['phone'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="address">Service address</label>
                    <input type="text" id="address" name="address" required value="<?= e($_POST['address'] ?? $profile['address'] ?? '') ?>">
                </div>
            <?php endif; ?>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save details</button>
                <a class="btn btn-ghost" href="<?= e(profile_redirect_url($role)) ?>">Back to dashboard</a>
            </div>
        </form>
    </div>
</div>

<div class="card" id="password">
    <h2>Change password</h2>
    <?php foreach ($pwErrors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>
    <form method="post" action="#password">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <div class="form-group">
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
        </div>
        <div class="form-group">
            <label for="password">New password</label>
            <input type="password" id="password" name="password" required autocomplete="new-password" minlength="8">
        </div>
        <div class="form-group">
            <label for="password2">Confirm new password</label>
            <input type="password" id="password2" name="password2" required autocomplete="new-password" minlength="8">
        </div>
        <button type="submit" class="btn btn-primary">Update password</button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
