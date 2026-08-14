<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
$me = current_user();
$schema = ensure_customer_schema($pdo);

$errors = [];
if (!$schema['ok']) {
    $errors[] = 'Database setup incomplete: ' . implode('; ', $schema['errors']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $schema['ok']) {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $email = trim((string) ($_POST['email'] ?? ''));
        $expiresDays = (int) ($_POST['expires_days'] ?? 30);
        $expiresDays = max(1, min(365, $expiresDays));

        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        if ($code === '') {
            $code = generate_invite_code(8); // 16 hex chars
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Customer email is required and must be valid.';
        }

        if ($code === '' || strlen($code) < 6) {
            $errors[] = 'Invitation code is too short.';
        }

        if (!$errors) {
            $expiresAt = date('Y-m-d H:i:s', time() + ($expiresDays * 86400));
            $stmt = $pdo->prepare(
                'INSERT INTO customer_invitations (code, email, created_by, expires_at) VALUES (?, ?, ?, ?)'
            );
            try {
                $stmt->execute([$code, $email !== '' ? $email : null, $me['id'], $expiresAt]);
            } catch (Throwable $e) {
                $errors[] = 'Could not create invitation (code may already exist).';
            }
        }

        if (!$errors) {
            $link = url('register.php?code=' . rawurlencode($code));
            $body = "Hello,\n\n".
                "You have been invited to create your ISP repair account.\n\n".
                "Account code: {$code}\n".
                "Expires on: {$expiresAt}\n\n".
                "Create your account here:\n{$link}\n\n".
                "If you did not request this, please ignore this email.\n";
            $sent = send_email($email, 'ISP Repair Account Invitation', $body);
            if (!$sent) {
                flash_set('ok', 'Invitation created. Email may not have sent (check mail configuration). Code: ' . $code);
            } else {
                flash_set('ok', 'Invitation created and emailed.');
            }
        }

        if (!$errors) {
            header('Location: ' . url('admin/customer_invitations.php'));
            exit;
        }
    }
}

$invs = [];
if ($schema['ok']) {
    try {
        $invs = $pdo->query(
            "SELECT
                i.code,
                i.email,
                i.created_at,
                i.expires_at,
                i.used_at,
                i.used_by,
                u.full_name AS used_by_name
             FROM customer_invitations i
             LEFT JOIN users u ON u.id = i.used_by
             ORDER BY i.created_at DESC
             LIMIT 50"
        )->fetchAll();
    } catch (Throwable $e) {
        $errors[] = 'Could not load invitations. Check that the customer_invitations table exists.';
    }
}

$flash = flash_get('ok');
$pageTitle = 'Customer invitations';
$navSection = 'admin';
$active = 'customers';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Customer invitations</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<?php if (!empty($schema['applied'])): ?>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="grid-2">
    <div class="card">
        <h2>Create invitation</h2>
        <form method="post" action="">
            <input type="hidden" name="action" value="create">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="email">Customer email</label>
                <input type="email" id="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="expires_days">Expires after (days)</label>
                <input type="number" id="expires_days" name="expires_days" min="1" max="365" value="<?= (int) ($_POST['expires_days'] ?? 30) ?>">
            </div>
            <div class="form-group">
                <label for="code">Account code (optional, leave blank to auto-generate)</label>
                <input type="text" id="code" name="code" value="<?= e($_POST['code'] ?? '') ?>">
                <p style="color:var(--muted);font-size:0.85rem;margin:0.35rem 0 0;">Code is what the customer enters on the registration page.</p>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Create &amp; send</button>
                <a class="btn btn-ghost" href="<?= e(url('admin/customers.php')) ?>">Back to customers</a>
            </div>
        </form>
    </div>

    <div class="card" style="overflow-x:auto;">
        <h2>Recent invitations</h2>
        <?php if (!$invs): ?>
            <p class="empty">No invitations yet.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Email</th>
                        <th>Expires</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($invs as $i): ?>
                    <tr>
                        <td><code><?= e($i['code']) ?></code></td>
                        <td><?= e($i['email'] ?? '') ?></td>
                        <td><?= e(format_datetime($i['expires_at'] ?? null)) ?></td>
                        <td>
                            <?php if ($i['used_at']): ?>
                                Used by <?= e($i['used_by_name'] ?? 'customer') ?>
                            <?php else: ?>
                                Active
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

