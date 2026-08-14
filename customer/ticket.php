<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('customer');

$pdo = db();
ensure_customer_schema($pdo);
$uid = current_user()['id'];
$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(404);
    echo 'Invalid ticket.';
    exit;
}

$stmt = $pdo->prepare(
    'SELECT j.*, u.full_name AS tech_name, u.username AS tech_username
     FROM jobs j
     LEFT JOIN users u ON u.id = j.assigned_to AND u.role = \'technician\'
     WHERE j.id = ? AND j.customer_id = ?'
);
$stmt->execute([$id, $uid]);
$job = $stmt->fetch();

if (!$job) {
    http_response_code(404);
    echo 'Ticket not found.';
    exit;
}

$pageTitle = 'Ticket #' . $id;
$navSection = 'customer';
$active = 'dash';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Ticket #<?= (int) $job['id'] ?></h1>
<div class="card">
    <p><strong>Service:</strong> <?= e(format_job_service_label($job)) ?></p>
    <?php if ((string) job_field($job, 'order_type') === 'installation' && job_field($job, 'service_plan')): ?>
        <p><strong>Plan speed:</strong> <?= e(format_service_plan((int) job_field($job, 'service_plan'))) ?></p>
    <?php endif; ?>
    <p><strong>Status:</strong> <span class="<?= e(status_pill_class($job['status'])) ?>"><?= e(label_status($job['status'])) ?></span></p>
    <p><strong>Priority:</strong> <span class="<?= e(priority_pill_class($job['priority'])) ?>"><?= e(label_job_priority($job['priority'])) ?></span></p>
    <p><strong>Submitted:</strong> <?= e(format_datetime($job['created_at'])) ?></p>
    <?php if ($job['scheduled_at']): ?>
        <p><strong><?= (string) job_field($job, 'order_type') === 'installation' ? 'Preferred installation:' : 'Preferred repair visit:' ?></strong> <?= e(format_datetime($job['scheduled_at'])) ?></p>
    <?php endif; ?>
    <p><strong>Service address:</strong> <?= e($job['address']) ?></p>
    <p><strong>Contact phone:</strong> <?= e($job['phone']) ?></p>
    <?php if ($job['description']): ?>
        <p><strong><?= (string) job_field($job, 'order_type') === 'installation' ? 'Notes:' : 'Problem reported:' ?></strong></p>
        <p><?= nl2br(e($job['description'])) ?></p>
    <?php endif; ?>
</div>
<div class="card card-highlight">
    <h2>Assigned technician</h2>
    <?php if ($job['tech_name']): ?>
        <p class="tech-assigned-name"><?= e($job['tech_name']) ?></p>
        <p class="muted-inline">Your ticket has been assigned. The technician will update status as work progresses.</p>
        <?php if ($job['status'] === 'completed'): ?>
            <p><strong>Completed:</strong> <?= e(format_datetime($job['completed_at'])) ?></p>
        <?php endif; ?>
    <?php elseif ($job['status'] === 'cancelled'): ?>
        <p class="empty">This ticket was cancelled.</p>
        <?php if (!empty($job['cancellation_note'])): ?>
            <p><strong>Reason:</strong> <?= nl2br(e($job['cancellation_note'])) ?></p>
        <?php endif; ?>
    <?php else: ?>
        <p class="empty">No technician assigned yet. An administrator will assign someone when your request is reviewed.</p>
    <?php endif; ?>
</div>
<p><a class="btn btn-ghost" href="<?= e(url('customer/dashboard.php')) ?>">Back to my tickets</a></p>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
