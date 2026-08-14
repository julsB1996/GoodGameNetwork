<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('technician');

$pdo = db();
ensure_inventory_schema($pdo);
ensure_profile_schema($pdo);
$uid = current_user()['id'];

$visibility = technician_job_visibility_sql();
$hours = technician_completed_visibility_hours();

$stmt = $pdo->prepare(
    "SELECT
        SUM(status IN ('assigned','in_progress')) AS active,
        SUM(status = 'completed' AND completed_at >= DATE_SUB(NOW(), INTERVAL {$hours} HOUR)) AS done
     FROM jobs WHERE assigned_to = ? AND {$visibility}"
);
$stmt->execute([$uid]);
$counts = $stmt->fetch();

$recent = $pdo->prepare(
    "SELECT id, customer_name, service_type, order_type, service_plan, status, priority, created_at, completed_at
     FROM jobs
     WHERE assigned_to = ? AND {$visibility}
     ORDER BY created_at DESC
     LIMIT 8"
);
$recent->execute([$uid]);
$rows = $recent->fetchAll();

$flash = flash_get('ok');
$pageTitle = 'My dashboard';
$navSection = 'tech';
$active = 'dash';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Dashboard</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>

<div class="stats">
    <div class="stat">
        <div class="num"><?= (int) ($counts['active'] ?? 0) ?></div>
        <div class="label">Active jobs</div>
    </div>
    <div class="stat">
        <div class="num"><?= (int) ($counts['done'] ?? 0) ?></div>
        <div class="label">Completed (24h)</div>
    </div>
</div>
<div class="card">
    <h2>Recent assigned jobs</h2>
    <p class="form-hint">Completed jobs disappear from your list after <?= (int) $hours ?> hours. Admin keeps full job history.</p>
    <?php if (!$rows): ?>
        <p class="empty">No jobs assigned to you yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Customer</th>
                    <th>Service</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= (int) $r['id'] ?></td>
                        <td><?= e($r['customer_name']) ?></td>
                        <td><?= e(format_job_service_label($r)) ?></td>
                        <td><span class="<?= e(status_pill_class($r['status'])) ?>"><?= e(label_status($r['status'])) ?></span></td>
                        <td><a href="<?= e(url('tech/job.php?id=' . (int) $r['id'])) ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
