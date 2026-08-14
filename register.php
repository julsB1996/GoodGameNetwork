<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect_after_login();
}

$pdo = db();
$schema = ensure_customer_schema($pdo);
$errors = [];
if (!$schema['ok']) {
    $errors[] = 'Registration is not available until the database is set up. Contact the administrator.';
}

function load_invitation(PDO $pdo, string $code): ?array
{
    if ($code === '') {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT * FROM customer_invitations
         WHERE code = ?
           AND used_at IS NULL
           AND (expires_at IS NULL OR expires_at >= NOW())
         LIMIT 1'
    );
    $stmt->execute([$code]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$code = strtoupper(trim((string) ($_GET['code'] ?? $_POST['code'] ?? '')));
$invitation = load_invitation($pdo, $code);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $schema['ok']) {
    csrf_verify();

    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $invitation = load_invitation($pdo, $code);
    if (!$invitation) {
        $errors[] = 'Invalid, already used, or expired account code.';
    }

    $username = trim((string) ($_POST['username'] ?? ''));
    $full_name = trim((string) ($_POST['full_name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');

    if ($username === '' || $full_name === '' || $phone === '' || $address === '') {
        $errors[] = 'All fields are required.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password !== $password2) {
        $errors[] = 'Passwords do not match.';
    }
    if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $username)) {
        $errors[] = 'Username may only use letters, numbers, dots, dashes, and underscores (3–64 characters).';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors[] = 'That username is already taken.';
        } else {
            try {
                $pdo->beginTransaction();

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, role, full_name, phone, address)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([$username, $hash, 'customer', $full_name, $phone, $address]);
                $newId = (int) $pdo->lastInsertId();

                $up = $pdo->prepare('UPDATE customer_invitations SET used_at = NOW(), used_by = ? WHERE code = ? AND used_at IS NULL');
                $up->execute([$newId, $code]);

                assign_account_number($pdo, $newId);
                sync_customer_plan_from_installation($pdo, $newId);

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors[] = 'Could not create account. Please try again.';
            }
        }
    }

    if (!$errors) {
        if (login_user($username, $password)) {
            redirect_after_login();
        }
        flash_set('ok', 'Account created. Please log in.');
        header('Location: ' . url('login.php'));
        exit;
    }
}

$pageTitle = 'Customer registration';
$navSection = 'guest';
require __DIR__ . '/includes/header.php';
?>
<div class="login-wrap">
    <div class="login-card login-card-wide">
        <h1>Create subscriber account</h1>
        <p class="sub">For customers already installed. Use the invitation code from Good Game Network after your service is active.</p>
        <p class="sub">Need new installation? <a href="<?= e(url('index.php')) ?>">View plans</a> and contact us by phone or Facebook first.</p>
        <?php if ($code === ''): ?>
            <div class="alert alert-error">No account code provided. Please use the link from the email or open <code>register.php?code=YOUR_CODE</code>.</div>
        <?php endif; ?>
        <?php if (!$invitation && $code !== ''): ?>
            <div class="alert alert-error">Invalid, already used, or expired account code.</div>
        <?php endif; ?>
        <?php foreach ($errors as $err): ?>
            <div class="alert alert-error"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" action="">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="code">Account code</label>
                <input type="text" id="code" name="code" required value="<?= e($code) ?>" autocomplete="off" placeholder="Enter the code from admin email">
            </div>

            <div class="form-group">
                <label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" required value="<?= e($_POST['full_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="username">Username (for login)</label>
                <input type="text" id="username" name="username" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="phone">Contact phone</label>
                <input type="text" id="phone" name="phone" required value="<?= e($_POST['phone'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="address">Service address</label>
                <input type="text" id="address" name="address" required placeholder="Where the technician should go" value="<?= e($_POST['address'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="new-password" minlength="8">
            </div>
            <div class="form-group">
                <label for="password2">Confirm password</label>
                <input type="password" id="password2" name="password2" required autocomplete="new-password" minlength="8">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Create account</button>
                <a class="btn btn-ghost" href="<?= e(url('login.php')) ?>">Back to login</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
