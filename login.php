<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect_after_login();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        $error = 'Enter username and password.';
    } elseif (!login_user($username, $password)) {
        $error = 'Invalid username or password.';
    } else {
        redirect_after_login();
    }
}

$config = require __DIR__ . '/config/config.php';
$pdo = db();
ensure_profile_schema($pdo);
$pageTitle = 'Log in';
$navSection = 'guest';
require __DIR__ . '/includes/header.php';
?>
<div class="login-wrap">
    <div class="login-card">
        <?php if ($logoUrl = company_logo_url()): ?>
            <img src="<?= e($logoUrl) ?>" alt="" class="login-logo">
        <?php endif; ?>
        <h1><?= e($config['app_name']) ?></h1>
        <p class="sub">Sign in to your subscriber, technician, or admin account.</p>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" action="">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Log in</button>
            </div>
        </form>
        <p class="login-footer">
            New customer? <a href="<?= e(url('index.php')) ?>">View plans</a> or <a href="<?= e(url('request_installation.php')) ?>">request installation</a>.
        </p>
        <p class="login-footer">
            Have an invitation code? <a href="<?= e(url('register.php')) ?>">Create your account</a>
        </p>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
