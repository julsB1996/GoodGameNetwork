<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
ensure_profile_schema($pdo);

$counts = $pdo->query(
    "SELECT
        SUM(status = 'pending') AS pending,
        SUM(status IN ('assigned','in_progress')) AS active,
        SUM(status = 'completed') AS completed,
        SUM(status = 'cancelled') AS cancelled
     FROM jobs"
)->fetch();

$reportMonth = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $reportMonth)) {
    $reportMonth = date('Y-m');
}
$reportStart = $reportMonth . '-01 00:00:00';
$reportEnd = date('Y-m-d H:i:s', strtotime($reportStart . ' +1 month'));

$reportStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS created,
        SUM(status = 'completed' AND completed_at >= ? AND completed_at < ?) AS completed,
        SUM(status = 'cancelled' AND updated_at >= ? AND updated_at < ?) AS cancelled,
        SUM(customer_id IS NOT NULL) AS customer_requests
     FROM jobs
     WHERE created_at >= ? AND created_at < ?"
);
$reportStmt->execute([$reportStart, $reportEnd, $reportStart, $reportEnd, $reportStart, $reportEnd]);
$report = $reportStmt->fetch() ?: [];

$statusStmt = $pdo->prepare(
    "SELECT status, COUNT(*) AS cnt
     FROM jobs
     WHERE created_at >= ? AND created_at < ?
     GROUP BY status
     ORDER BY cnt DESC"
);
$statusStmt->execute([$reportStart, $reportEnd]);
$reportByStatus = $statusStmt->fetchAll();

$techStmt = $pdo->prepare(
    "SELECT u.full_name,
            COUNT(*) AS assigned,
            SUM(j.status = 'completed') AS completed
     FROM jobs j
     INNER JOIN users u ON u.id = j.assigned_to
     WHERE j.created_at >= ? AND j.created_at < ?
     GROUP BY u.id, u.full_name
     ORDER BY assigned DESC"
);
$techStmt->execute([$reportStart, $reportEnd]);
$reportByTech = $techStmt->fetchAll();

$reportLabel = date('F Y', strtotime($reportStart));

$workingNow = admin_technicians_working_now($pdo);
$assignedWaiting = admin_technicians_assigned_waiting($pdo);

$flash = flash_get('ok');
$pageTitle = 'Admin dashboard';
$navSection = 'admin';
$active = 'dash';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Dashboard</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>

<div class="stats">
    <div class="stat">
        <div class="num"><?= (int) ($counts['pending'] ?? 0) ?></div>
        <div class="label">Pending</div>
    </div>
    <div class="stat">
        <div class="num"><?= (int) ($counts['active'] ?? 0) ?></div>
        <div class="label">Active</div>
    </div>
    <div class="stat">
        <div class="num"><?= (int) ($counts['completed'] ?? 0) ?></div>
        <div class="label">Completed</div>
    </div>
    <div class="stat stat-cancelled">
        <div class="num"><?= (int) ($counts['cancelled'] ?? 0) ?></div>
        <div class="label">Cancelled</div>
    </div>
</div>

<div class="card">
    <h2>Monthly report — <?= e($reportLabel) ?></h2>
    <form method="get" action="" class="report-month-form">
        <div class="form-group">
            <label for="month">Month</label>
            <input type="month" id="month" name="month" value="<?= e($reportMonth) ?>" required>
        </div>
        <button type="submit" class="btn btn-primary">View report</button>
    </form>
    <div class="report-stats">
        <div class="report-stat">
            <div class="num"><?= (int) ($report['created'] ?? 0) ?></div>
            <div class="label">Jobs created</div>
        </div>
        <div class="report-stat">
            <div class="num"><?= (int) ($report['completed'] ?? 0) ?></div>
            <div class="label">Completed</div>
        </div>
        <div class="report-stat">
            <div class="num"><?= (int) ($report['cancelled'] ?? 0) ?></div>
            <div class="label">Cancelled</div>
        </div>
        <div class="report-stat">
            <div class="num"><?= (int) ($report['customer_requests'] ?? 0) ?></div>
            <div class="label">Customer requests</div>
        </div>
    </div>
    <div class="grid-2">
        <div>
            <h3 style="font-size:1rem;margin:0 0 0.5rem;"></h3>
            <?php if (!$reportByStatus): ?>

            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportByStatus as $row): ?>
                            <tr>
                                <td><span class="<?= e(status_pill_class($row['status'])) ?>"><?= e(label_status($row['status'])) ?></span></td>
                                <td><?= (int) $row['cnt'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <div>
            <h3 style="font-size:1rem;margin:0 0 0.5rem;"></h3>
            <?php if (!$reportByTech): ?>

            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Technician</th>
                            <th>Assigned</th>
                            <th>Completed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportByTech as $row): ?>
                            <tr>
                                <td><?= e($row['full_name']) ?></td>
                                <td><?= (int) $row['assigned'] ?></td>
                                <td><?= (int) $row['completed'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card live-tech-panel">
    <div class="live-tech-panel-head">
        <h2>Technicians working now</h2>
        <span class="live-badge"><span class="live-dot" aria-hidden="true"></span> Live · refreshes every 45s</span>
    </div>
    <?php if (!$workingNow && !$assignedWaiting): ?>
        <p class="empty">No technicians are on active work orders right now.</p>
    <?php else: ?>
        <?php if ($workingNow): ?>
            <h3 class="live-tech-subhead">In progress</h3>
            <table>
                <thead>
                    <tr>
                        <th>Technician</th>
                        <th>Job</th>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Last update</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($workingNow as $row): ?>
                        <tr>
                            <td><?= e($row['tech_name']) ?></td>
                            <td>#<?= (int) $row['job_id'] ?></td>
                            <td><?= e($row['customer_name']) ?></td>
                            <td><?= e(format_job_service_label($row)) ?></td>
                            <td><?= e(format_datetime($row['updated_at'] ?? '')) ?></td>
                            <td><a href="<?= e(url('admin/job_form.php?id=' . (int) $row['job_id'])) ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php if ($assignedWaiting): ?>
            <h3 class="live-tech-subhead">Assigned · not started</h3>
            <table>
                <thead>
                    <tr>
                        <th>Technician</th>
                        <th>Job</th>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Scheduled</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignedWaiting as $row): ?>
                        <tr>
                            <td><?= e($row['tech_name']) ?></td>
                            <td>#<?= (int) $row['job_id'] ?></td>
                            <td><?= e($row['customer_name']) ?></td>
                            <td><?= e(format_job_service_label($row)) ?></td>
                            <td><?= e(format_datetime($row['scheduled_at'] ?? null)) ?></td>
                            <td><a href="<?= e(url('admin/job_form.php?id=' . (int) $row['job_id'])) ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script>
setTimeout(function () { window.location.reload(); }, 45000);
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
