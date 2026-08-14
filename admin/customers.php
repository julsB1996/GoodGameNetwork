<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
$schema = ensure_customer_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $uid = (int) ($_POST['user_id'] ?? 0);
    if ($action === 'toggle' && $uid > 0) {
        $stmt = $pdo->prepare('UPDATE users SET active = NOT active WHERE id = ? AND role = ?');
        $stmt->execute([$uid, 'customer']);
        flash_set('ok', 'Customer account updated.');
    }
    header('Location: ' . url('admin/customers.php'));
    exit;
}

$users = [];
$dbError = '';
$search = trim((string) ($_GET['q'] ?? ''));
if ($schema['ok']) {
    try {
        if ($search !== '') {
            $like = '%' . $search . '%';
            $stmt = $pdo->prepare(
                "SELECT id, username, full_name, phone, address,
                        account_number, monthly_due_amount, service_plan,
                        active, created_at
                 FROM users
                 WHERE role = 'customer'
                   AND (
                       account_number LIKE ?
                       OR full_name LIKE ?
                       OR username LIKE ?
                       OR phone LIKE ?
                   )
                 ORDER BY full_name"
            );
            $stmt->execute([$like, $like, $like, $like]);
            $users = $stmt->fetchAll();
        } else {
            $stmt = $pdo->query(
                "SELECT id, username, full_name, phone, address,
                        account_number, monthly_due_amount, service_plan,
                        active, created_at
                 FROM users
                 WHERE role = 'customer'
                 ORDER BY full_name"
            );
            $users = $stmt->fetchAll();
        }
    } catch (Throwable $e) {
        $dbError = 'Could not load customers. Make sure MySQL is running and migrations are applied.';
    }
} else {
    $dbError = 'Database setup incomplete: ' . implode('; ', $schema['errors']);
}

$flash = flash_get('ok');
$pageTitle = 'Customer accounts';
$navSection = 'admin';
$active = 'customers';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Customer accounts</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<?php if (!empty($schema['applied'])): ?>

<?php endif; ?>
<?php if ($dbError !== ''): ?>
    <div class="alert alert-error"><?= e($dbError) ?></div>
<?php endif; ?>

<div class="toolbar">
    <a class="btn btn-primary" href="<?= e(url('admin/customer_form.php')) ?>">Add customer</a>
    <form method="get" action="" class="toolbar-search customer-search">
        <label for="customer-q" class="sr-only">Search customers</label>
        <input
            type="search"
            name="q"
            id="customer-q"
            placeholder="Search by name, account #, username, or phone…"
            value="<?= e($search) ?>"
            autocomplete="off"
        >
        <button type="submit" class="btn btn-ghost">Search</button>
        <?php if ($search !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('admin/customers.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>
    <a class="btn btn-ghost" href="<?= e(url('admin/customer_invitations.php')) ?>">Customer invitations</a>
</div>

<div class="card" style="overflow-x:auto;">
    <?php if (!$users): ?>
        <p class="empty"><?= $search !== '' ? 'No customers match your search.' : 'No customer accounts yet.' ?></p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Account #</th>
                    <th>Username</th>
                    <th>Name</th>
                    <th>Phone</th>
                    <th>Internet plan</th>
                    <th>Monthly due</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><code><?= e($u['account_number'] ?? '—') ?></code></td>
                        <td><?= e($u['username']) ?></td>
                        <td><?= e($u['full_name']) ?></td>
                        <td><?= e($u['phone'] ?? '—') ?></td>
                        <td><?= !empty($u['service_plan']) ? e(format_service_plan((int) $u['service_plan'])) : '—' ?></td>
                        <td><?= $u['monthly_due_amount'] !== null && (float) $u['monthly_due_amount'] > 0
                            ? e(format_money((float) $u['monthly_due_amount']))
                            : '—' ?></td>
                        <td><?= (int) $u['active'] ? 'Active' : 'Disabled' ?></td>
                        <td><?= e(format_datetime($u['created_at'], true)) ?></td>
                        <td>
                            <a href="<?= e(url('admin/customer_form.php?id=' . (int) $u['id'])) ?>">Edit</a>
                            <form method="post" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn btn-ghost" style="padding:0.2rem 0.5rem;font-size:0.85rem;">
                                    <?= (int) $u['active'] ? 'Disable' : 'Enable' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
