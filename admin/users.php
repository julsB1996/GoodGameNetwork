<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $uid = (int) ($_POST['user_id'] ?? 0);
    if ($action === 'toggle' && $uid > 0 && $uid !== $me['id']) {
        $stmt = $pdo->prepare('UPDATE users SET active = NOT active WHERE id = ? AND role = ?');
        $stmt->execute([$uid, 'technician']);
        flash_set('ok', 'Technician updated.');
    }
    header('Location: ' . url('admin/users.php'));
    exit;
}

$users = $pdo->query(
    "SELECT id, username, full_name, active, created_at FROM users WHERE role = 'technician' ORDER BY full_name"
)->fetchAll();

$flash = flash_get('ok');
$pageTitle = 'Technicians';
$navSection = 'admin';
$active = 'users';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Technicians</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<p><a class="btn btn-primary" href="<?= e(url('admin/user_form.php')) ?>">Add technician</a></p>
<div class="card" style="overflow-x:auto;">
    <table>
        <thead>
            <tr>
                <th>Username</th>
                <th>Name</th>
                <th>Status</th>
                <th>Created</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= e($u['username']) ?></td>
                    <td><?= e($u['full_name']) ?></td>
                    <td><?= (int) $u['active'] ? 'Active' : 'Disabled' ?></td>
                    <td><?= e(substr((string) $u['created_at'], 0, 10)) ?></td>
                    <td>
                        <?php if ((int) $u['id'] !== $me['id']): ?>
                            <a href="<?= e(url('admin/user_form.php?id=' . (int) $u['id'])) ?>" class="btn btn-ghost" style="padding:0.2rem 0.5rem;font-size:0.85rem;margin-right:0.35rem;">Edit</a>
                            <form method="post" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn btn-ghost" style="padding:0.2rem 0.5rem;font-size:0.85rem;">
                                    <?= (int) $u['active'] ? 'Disable' : 'Enable' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
