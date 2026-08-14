<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
ensure_customer_schema($pdo);
ensure_inventory_schema($pdo);
$me = current_user();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$job = null;
if ($id > 0) {
    $stmt = $pdo->prepare(
        'SELECT j.*, cu.full_name AS portal_customer_name, cu.username AS portal_customer_username
         FROM jobs j
         LEFT JOIN users cu ON cu.id = j.customer_id
         WHERE j.id = ?'
    );
    $stmt->execute([$id]);
    $job = $stmt->fetch();
    if (!$job) {
        http_response_code(404);
        echo 'Job not found.';
        exit;
    }
    if (($job['status'] ?? '') === 'completed') {
        $jobLocked = true;
    }
}

$jobLocked = $jobLocked ?? false;

$adminStatusOptions = ['pending', 'assigned'];

$techs = $pdo->query(
    "SELECT id, full_name, username FROM users WHERE role = 'technician' AND active = 1 ORDER BY full_name"
)->fetchAll();

$customers = $pdo->query(
    "SELECT id, full_name, username, phone FROM users WHERE role = 'customer' AND active = 1 ORDER BY full_name"
)->fetchAll();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if ($id > 0 && $job && ($job['status'] ?? '') === 'completed') {
        flash_set('ok', 'Completed jobs cannot be edited.');
        header('Location: ' . url('admin/job_form.php?id=' . $id));
        exit;
    }
    $customer_name = trim((string) ($_POST['customer_name'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $priority = $_POST['priority'] ?? 'residential';
    $status = $_POST['status'] ?? 'pending';
    $assigned_to = $_POST['assigned_to'] ?? '';
    $scheduled_at = trim((string) ($_POST['scheduled_at'] ?? ''));
    $orderType = (string) ($_POST['order_type'] ?? 'repair');
    $servicePlan = (int) ($_POST['service_plan'] ?? 0);
    $customerIdRaw = $_POST['customer_id'] ?? '';
    $customerId = $customerIdRaw === '' ? null : (int) $customerIdRaw;

    if (!in_array($orderType, ['repair', 'installation'], true)) {
        $orderType = 'repair';
    }
    if ($orderType !== 'installation') {
        $servicePlan = 0;
    } elseif (!valid_service_plan($servicePlan)) {
        $errors[] = 'Select an internet plan for installation jobs.';
    }

    if ($customerId !== null) {
        $validCustomer = false;
        foreach ($customers as $c) {
            if ((int) $c['id'] === $customerId) {
                $validCustomer = true;
                break;
            }
        }
        if (!$validCustomer) {
            $customerId = null;
        }
    }

    $service_type = derive_job_service_type($orderType, $servicePlan ?: null);

    if (!in_array($priority, job_priority_options(), true)) {
        $priority = 'residential';
    }

    if ($id > 0 && $job && !in_array($job['status'] ?? '', $adminStatusOptions, true)) {
        $status = (string) $job['status'];
    } elseif (!in_array($status, $adminStatusOptions, true)) {
        $status = 'pending';
    }

    if ($customer_name === '' || $address === '' || $phone === '') {
        $errors[] = 'Customer name, address, and phone are required.';
    }

    $assignId = $assigned_to === '' ? null : (int) $assigned_to;
    if ($assignId !== null) {
        $ok = false;
        foreach ($techs as $t) {
            if ((int) $t['id'] === $assignId) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            $assignId = null;
        }
    }

    if ($status === 'pending' && $assignId !== null) {
        $status = 'assigned';
    }
    if ($status === 'assigned' && $assignId === null) {
        $errors[] = 'Assign a technician when status is Assigned.';
    }

    $sched = $scheduled_at === '' ? null : $scheduled_at;

    if (!$errors) {
        if ($id > 0) {
            $completed_at = $job['completed_at'];
            if (($job['status'] ?? '') === 'completed') {
                $completed_at = $job['completed_at'];
            } elseif ($status !== 'completed') {
                $completed_at = null;
            }
            $stmt = $pdo->prepare(
                'UPDATE jobs SET customer_name=?, address=?, phone=?, service_type=?, order_type=?, service_plan=?, description=?, priority=?, status=?, assigned_to=?, scheduled_at=?, completed_at=?, customer_id=?
                 WHERE id=?'
            );
            $stmt->execute([
                $customer_name,
                $address,
                $phone,
                $service_type,
                $orderType,
                $servicePlan ?: null,
                $description,
                $priority,
                $status,
                $assignId,
                $sched,
                $completed_at,
                $customerId,
                $id,
            ]);
            flash_set('ok', 'Job updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO jobs (customer_name, address, phone, service_type, order_type, service_plan, description, priority, status, assigned_to, scheduled_at, created_by, customer_id)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $st = $status;
            if ($assignId !== null && $st === 'pending') {
                $st = 'assigned';
            }
            $stmt->execute([
                $customer_name,
                $address,
                $phone,
                $service_type,
                $orderType,
                $servicePlan ?: null,
                $description,
                $priority,
                $st,
                $assignId,
                $sched === null ? null : $sched,
                $me['id'],
                $customerId,
            ]);
            flash_set('ok', 'Job created.');
        }
        header('Location: ' . url('admin/jobs.php'));
        exit;
    }
} else {
    if ($job) {
        $_POST = array_merge($_POST, $job);
        if ($job['scheduled_at']) {
            $_POST['scheduled_at'] = str_replace(' ', 'T', substr((string) $job['scheduled_at'], 0, 16));
        }
    }
}

$pageTitle = $id > 0 ? ($jobLocked ? 'View job' : 'Edit job') : 'Create job';
$navSection = 'admin';
$active = $id > 0 ? 'jobs' : 'job_create';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1><?= e($pageTitle) ?></h1>
<?php if ($id === 0): ?>
<?php elseif ($id > 0 && !empty($job['customer_id'])): ?>
    <p class="page-intro">Submitted by customer account: <strong><?= e($job['portal_customer_name'] ?? '') ?></strong> (<?= e($job['portal_customer_username'] ?? '') ?>)</p>
<?php endif; ?>
<?php if ($id > 0 && $job && ($job['status'] ?? '') === 'cancelled' && !empty($job['cancellation_note'])): ?>
    <div class="alert alert-error">Technician cancellation note: <?= nl2br(e($job['cancellation_note'])) ?></div>
<?php endif; ?>
<?php if ($jobLocked): ?>
    <div class="alert alert-success">This job is completed and cannot be edited.</div>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>
<?php if ($jobLocked && $job): ?>
<div class="card">
    <p><strong>Customer:</strong> <?= e($job['customer_name']) ?></p>
    <p><strong>Address:</strong> <?= e($job['address']) ?></p>
    <p><strong>Phone:</strong> <?= e($job['phone']) ?></p>
    <p><strong>Service:</strong> <?= e(format_job_service_label($job)) ?></p>
    <p><strong>Status:</strong> <span class="<?= e(status_pill_class($job['status'])) ?>"><?= e(label_status($job['status'])) ?></span></p>
    <p><strong>Completed:</strong> <?= e(format_datetime($job['completed_at'] ?? '')) ?></p>
    <?php $usageLines = job_material_usage_rows($pdo, $id); ?>
    <?php if ($usageLines): ?>
        <h3>Materials used</h3>
        <ul class="plain-list">
            <?php foreach ($usageLines as $ul): ?>
                <li><?= e(format_quantity((float) $ul['quantity_used']) . ' ' . $ul['unit'] . ' — ' . $ul['name']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if (!empty($job['materials_used'])): ?>
        <h3>Materials notes</h3>
        <p><?= nl2br(e($job['materials_used'])) ?></p>
    <?php endif; ?>
    <div class="form-actions">
        <a class="btn btn-ghost" href="<?= e(url('admin/jobs.php')) ?>">Back to jobs</a>
    </div>
</div>
<?php else: ?>
<div class="card">
    <form method="post" action="">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="customer_name">Customer name</label>
            <input type="text" id="customer_name" name="customer_name" required value="<?= e($_POST['customer_name'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="address">Service address</label>
            <input type="text" id="address" name="address" required value="<?= e($_POST['address'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="phone">Phone</label>
            <input type="text" id="phone" name="phone" required value="<?= e($_POST['phone'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="order_type">Job type</label>
            <select id="order_type" name="order_type">
                <option value="repair" <?= ($_POST['order_type'] ?? 'repair') === 'repair' ? 'selected' : '' ?>>Repair</option>
                <option value="installation" <?= ($_POST['order_type'] ?? '') === 'installation' ? 'selected' : '' ?>>Installation</option>
            </select>
        </div>
        <div class="form-group" id="admin-service-plan-group">
            <label for="service_plan">Internet plan</label>
            <select id="service_plan" name="service_plan">
                <option value="">— Select plan —</option>
                <?php foreach (service_plan_catalog() as $mbps => $price): ?>
                    <option value="<?= (int) $mbps ?>" <?= (string) ($_POST['service_plan'] ?? '') === (string) $mbps ? 'selected' : '' ?>>
                        <?= e(format_service_plan_with_price((int) $mbps)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="customer_id">Link to customer account (optional)</label>
            <select id="customer_id" name="customer_id">
                <option value="">— None —</option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (string) ($_POST['customer_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['full_name']) ?> (<?= e($c['username']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="description">Description / notes</label>
            <textarea id="description" name="description"><?= e($_POST['description'] ?? '') ?></textarea>
        </div>
        <?php if ($id > 0 && $job): ?>
        <?php $usageLines = job_material_usage_rows($pdo, $id); ?>
        <?php if ($usageLines): ?>
        <div class="form-group">
            <label>Materials used (inventory deducted)</label>
            <ul class="plain-list">
                <?php foreach ($usageLines as $ul): ?>
                    <li><?= e(format_quantity((float) $ul['quantity_used']) . ' ' . $ul['unit'] . ' — ' . $ul['name']) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label for="materials_used_view">Materials notes (technician)</label>
            <textarea id="materials_used_view" readonly rows="5" style="opacity:0.95;cursor:default;"><?= e($job['materials_used'] ?? '') ?></textarea>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label for="priority">Priority</label>
            <select id="priority" name="priority">
                <?php foreach (job_priority_options() as $p): ?>
                    <option value="<?= e($p) ?>" <?= ($_POST['priority'] ?? 'residential') === $p ? 'selected' : '' ?>><?= e(label_job_priority($p)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="status">Status</label>
            <?php
            $statusReadOnly = $id > 0 && $job && !in_array($job['status'] ?? '', $adminStatusOptions, true);
            ?>
            <?php if ($statusReadOnly): ?>
                <p class="muted-inline">
                    <span class="<?= e(status_pill_class($job['status'])) ?>"><?= e(label_status($job['status'])) ?></span>
                    — updated by the assigned technician
                </p>
                <input type="hidden" name="status" value="<?= e($job['status']) ?>">
            <?php else: ?>
                <select id="status" name="status">
                    <?php foreach ($adminStatusOptions as $s): ?>
                        <option value="<?= e($s) ?>" <?= ($_POST['status'] ?? 'pending') === $s ? 'selected' : '' ?>><?= e(label_status($s)) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>
        <div class="form-group">
            <label for="assigned_to">Assign technician</label>
            <select id="assigned_to" name="assigned_to">
                <option value="">— None —</option>
                <?php foreach ($techs as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= (string) ($_POST['assigned_to'] ?? '') === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['full_name']) ?> (<?= e($t['username']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="scheduled_at">Scheduled date/time (optional)</label>
            <input type="datetime-local" id="scheduled_at" name="scheduled_at" value="<?= e($_POST['scheduled_at'] ?? '') ?>">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $id ? 'Save' : 'Create job' ?></button>
            <a class="btn btn-ghost" href="<?= e(url('admin/jobs.php')) ?>"><?= $id ? 'Back to job history' : 'Job history' ?></a>
        </div>
    </form>
</div>
<script>
(function () {
  var orderType = document.getElementById('order_type');
  var planGroup = document.getElementById('admin-service-plan-group');
  var planSelect = document.getElementById('service_plan');
  if (!orderType || !planGroup) return;
  function sync() {
    var install = orderType.value === 'installation';
    planGroup.hidden = !install;
    if (planSelect) planSelect.required = install;
  }
  orderType.addEventListener('change', sync);
  sync();
})();
</script>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
