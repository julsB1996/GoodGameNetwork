<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
ensure_customer_schema($pdo);

$statusFilter = $_GET['status'] ?? '';
$search = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT j.*, u.full_name AS tech_name, cu.full_name AS portal_customer
        FROM jobs j
        LEFT JOIN users u ON u.id = j.assigned_to
        LEFT JOIN users cu ON cu.id = j.customer_id
        WHERE 1=1';
$params = [];
if ($statusFilter !== '' && in_array($statusFilter, ['pending', 'assigned', 'in_progress', 'completed', 'cancelled'], true)) {
    $sql .= ' AND j.status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $sql .= ' AND (j.customer_name LIKE ? OR j.phone LIKE ? OR j.address LIKE ? OR j.service_type LIKE ?)';
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
}
$sql .= ' ORDER BY j.created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$jobs = $stmt->fetchAll();

$flash = flash_get('ok');
$pageTitle = 'Job history';
$navSection = 'admin';
$active = 'jobs';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Job history</h1>
<p class="page-intro">Full record of all work orders, including completed jobs removed from technician dashboards after 24 hours.</p>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<div class="toolbar">
    <form method="get" action="" class="toolbar-search">
        <label for="q" class="sr-only">Search</label>
        <input type="search" name="q" id="q" placeholder="Customer, phone, address…" value="<?= e($search) ?>">
        <?php if ($statusFilter !== ''): ?>
            <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <?php endif; ?>
        <button type="submit" class="btn btn-ghost">Search</button>
        <?php if ($search !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('admin/jobs.php' . ($statusFilter !== '' ? '?status=' . rawurlencode($statusFilter) : ''))) ?>">Clear</a>
        <?php endif; ?>
    </form>
    <form method="get" action="">
        <?php if ($search !== ''): ?>
            <input type="hidden" name="q" value="<?= e($search) ?>">
        <?php endif; ?>
        <label for="status">Status</label>
        <select name="status" id="status" onchange="this.form.submit()">
            <option value="">All</option>
            <?php foreach (['pending', 'assigned', 'in_progress', 'completed', 'cancelled'] as $s): ?>
                <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(label_status($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>
<div class="card" style="overflow-x:auto;">
    <?php if (!$jobs): ?>
        <p class="empty">No jobs yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Customer</th>
                    <th>Service</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Technician</th>
                    <th>Source</th>
                    <th>Created</th>
                    <th>Completed</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jobs as $j): ?>
                    <tr>
                        <td><?= (int) $j['id'] ?></td>
                        <td><?= e($j['customer_name']) ?></td>
                        <td><?= e(format_job_service_label($j)) ?></td>
                        <td><span class="<?= e(priority_pill_class($j['priority'])) ?>"><?= e(label_job_priority($j['priority'])) ?></span></td>
                        <td><span class="<?= e(status_pill_class($j['status'])) ?>"><?= e(label_status($j['status'])) ?></span></td>
                        <td><?= e($j['tech_name'] ?? '—') ?></td>
                        <td><?= $j['portal_customer'] ? e($j['portal_customer']) : 'Admin' ?></td>
                        <td><?= e(format_datetime($j['created_at'])) ?></td>
                        <td><?= !empty($j['completed_at']) ? e(format_datetime($j['completed_at'])) : '—' ?></td>
                        <td>
                            <?php if ($j['status'] === 'completed'): ?>
                                <a href="<?= e(url('admin/job_form.php?id=' . (int) $j['id'])) ?>">View</a>
                            <?php else: ?>
                                <a href="<?= e(url('admin/job_form.php?id=' . (int) $j['id'])) ?>">Edit</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
