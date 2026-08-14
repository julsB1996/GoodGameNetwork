<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('technician');

$pdo = db();
ensure_inventory_schema($pdo);
$uid = current_user()['id'];
$visibility = technician_job_visibility_sql();
$hours = technician_completed_visibility_hours();

$statusFilter = $_GET['status'] ?? '';
$sql = "SELECT * FROM jobs WHERE assigned_to = ? AND {$visibility}";
$params = [$uid];
if ($statusFilter !== '' && in_array($statusFilter, ['assigned', 'in_progress', 'completed', 'cancelled'], true)) {
    $sql .= ' AND status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$jobs = $stmt->fetchAll();

$pageTitle = 'My jobs';
$navSection = 'tech';
$active = 'jobs';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>My jobs</h1>
<p class="page-intro">Completed jobs are shown for <?= (int) $hours ?> hours, then removed from your list. Admin retains all records in job history.</p>
<div class="toolbar">
    <form method="get" action="">
        <label for="status">Status</label>
        <select name="status" id="status" onchange="this.form.submit()">
            <option value="">All</option>
            <?php foreach (['assigned', 'in_progress', 'completed', 'cancelled'] as $s): ?>
                <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $s)) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>
<div class="card" style="overflow-x:auto;">
    <?php if (!$jobs): ?>
        <p class="empty"><?= $statusFilter === 'completed'
            ? 'No completed jobs in the last ' . (int) $hours . ' hours.'
            : 'No jobs assigned.' ?></p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Customer</th>
                    <th>Address</th>
                    <th>Service</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Scheduled</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jobs as $j): ?>
                    <tr>
                        <td><?= (int) $j['id'] ?></td>
                        <td><?= e($j['customer_name']) ?></td>
                        <td><?= e($j['address']) ?></td>
                        <td><?= e(format_job_service_label($j)) ?></td>
                        <td><span class="<?= e(priority_pill_class($j['priority'])) ?>"><?= e(label_job_priority($j['priority'])) ?></span></td>
                        <td><span class="<?= e(status_pill_class($j['status'])) ?>"><?= e(str_replace('_', ' ', $j['status'])) ?></span></td>
                        <td><?= e(format_datetime($j['scheduled_at'] ? (string) $j['scheduled_at'] : null)) ?></td>
                        <td><a href="<?= e(url('tech/job.php?id=' . (int) $j['id'])) ?>">Details</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
