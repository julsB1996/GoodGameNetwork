<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('technician');

$pdo = db();
ensure_customer_schema($pdo);
$uid = (int) current_user()['id'];
$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(404);
    echo 'Invalid job.';
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM jobs WHERE id = ? AND assigned_to = ?');
$stmt->execute([$id, $uid]);
$job = $stmt->fetch();
if (!$job) {
    http_response_code(404);
    echo 'Job not found or not assigned to you.';
    exit;
}

if (!technician_can_view_job($job)) {
    flash_set('ok', 'This completed job is no longer available on your dashboard.');
    header('Location: ' . url('tech/jobs.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $openStatus = (string) ($job['status'] ?? '');
    if (in_array($openStatus, ['assigned', 'pending'], true)) {
        $mark = $pdo->prepare(
            "UPDATE jobs SET status = 'in_progress'
             WHERE id = ? AND assigned_to = ? AND status IN ('assigned', 'pending')"
        );
        $mark->execute([$id, $uid]);
        if ($mark->rowCount() > 0) {
            $job['status'] = 'in_progress';
        }
    }
}

$inventoryReady = false;
$stock = [];
$existingUsage = [];
$usageDisplay = [];
$hasCancelColumns = false;

try {
    $hasCancelColumns = schema_column_exists($pdo, 'jobs', 'cancellation_note');
    $inventoryReady = inventory_is_ready($pdo);
    if ($inventoryReady) {
        $stock = technician_stock($pdo, $uid);
        $usageStmt = $pdo->prepare(
            'SELECT inventory_item_id, quantity_used FROM job_material_usage WHERE job_id = ?'
        );
        $usageStmt->execute([$id]);
        $existingUsage = $usageStmt->fetchAll();
        $usageDisplay = job_material_usage_rows($pdo, $id);
    }
} catch (Throwable $e) {
    $inventoryReady = false;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $newStatus = (string) ($_POST['status'] ?? '');
    $cancellation_note = trim((string) ($_POST['cancellation_note'] ?? ''));
    $materials_notes = trim((string) ($_POST['materials_notes'] ?? ''));

    $lines = [];
    $itemIds = $_POST['material_item_id'] ?? [];
    $qtys = $_POST['material_qty'] ?? [];
    if (is_array($itemIds) && is_array($qtys)) {
        foreach ($itemIds as $i => $itemId) {
            $itemId = (int) $itemId;
            $qty = (float) ($qtys[$i] ?? 0);
            if ($itemId > 0 && $qty > 0) {
                $lines[] = ['item_id' => $itemId, 'qty' => $qty];
            }
        }
    }

    if ($newStatus === '') {
        $newStatus = 'in_progress';
    }

    if (!in_array($newStatus, ['assigned', 'in_progress', 'completed', 'cancelled'], true)) {
        $errors[] = 'Invalid status.';
    } elseif ($newStatus === 'cancelled') {
        if ($cancellation_note === '') {
            $errors[] = 'A cancellation note is required when cancelling a job.';
        } elseif (!$hasCancelColumns) {
            $errors[] = 'Cancellation is not available until admin opens Admin → Inventory once (updates database).';
        } else {
            $up = $pdo->prepare(
                'UPDATE jobs SET status = ?, cancellation_note = ?, cancelled_by = ?, cancelled_at = NOW(),
                 completed_at = NULL WHERE id = ? AND assigned_to = ?'
            );
            $up->execute([$newStatus, $cancellation_note, $uid, $id, $uid]);
            flash_set('ok', 'Job cancelled.');
            header('Location: ' . url('tech/job.php?id=' . $id));
            exit;
        }
    } else {
        $materialsSummary = '';

        if ($inventoryReady && $lines !== []) {
            $result = apply_job_materials($pdo, $id, $uid, $lines);
            if (!$result['ok']) {
                $errors = array_merge($errors, $result['errors']);
            } else {
                $materialsSummary = $result['summary'];
            }
        } elseif ($materials_notes !== '') {
            $materialsSummary = $materials_notes;
        }

        if (!$errors) {
            $text = $materialsSummary;
            if ($materials_notes !== '' && $materialsSummary !== '') {
                $text .= "\n\nNotes: " . $materials_notes;
            } elseif ($materials_notes !== '' && $materialsSummary === '') {
                $text = $materials_notes;
            }

            $completed_at = job_field($job, 'completed_at');
            if ($newStatus === 'completed') {
                $completed_at = date('Y-m-d H:i:s');
            } elseif ($newStatus !== 'completed') {
                $completed_at = null;
            }

            if ($hasCancelColumns) {
                $up = $pdo->prepare(
                    'UPDATE jobs SET status = ?, completed_at = ?, materials_used = ?,
                     cancellation_note = NULL, cancelled_by = NULL, cancelled_at = NULL
                     WHERE id = ? AND assigned_to = ?'
                );
            } else {
                $up = $pdo->prepare(
                    'UPDATE jobs SET status = ?, completed_at = ?, materials_used = ?
                     WHERE id = ? AND assigned_to = ?'
                );
            }
            $up->execute([
                $newStatus,
                $completed_at,
                $text === '' ? null : $text,
                $id,
                $uid,
            ]);
            if ($newStatus === 'completed') {
                activate_customer_subscription_from_job($pdo, $id);
            }
            flash_set('ok', 'Job updated.');
            header('Location: ' . url('tech/job.php?id=' . $id));
            exit;
        }
    }
}

$flash = flash_get('ok');
$formCancelNote = isset($_POST['cancellation_note'])
    ? (string) $_POST['cancellation_note']
    : (string) (job_field($job, 'cancellation_note') ?? '');
$formMaterialsNotes = isset($_POST['materials_notes']) ? (string) $_POST['materials_notes'] : '';

$pageTitle = 'Job #' . $id;
$navSection = 'tech';
$active = 'jobs';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Job #<?= (int) $job['id'] ?></h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="card">
    <p><strong>Customer:</strong> <?= e($job['customer_name']) ?></p>
    <p><strong>Address:</strong> <?= e($job['address']) ?></p>
    <p><strong>Phone:</strong> <a href="tel:<?= e(preg_replace('/\s+/', '', (string) $job['phone'])) ?>"><?= e($job['phone']) ?></a></p>
    <p><strong>Service:</strong> <?= e(format_job_service_label($job)) ?></p>
    <?php if ((string) job_field($job, 'order_type') === 'installation' && job_field($job, 'service_plan')): ?>
        <p><strong>Plan speed:</strong> <?= e(format_service_plan((int) job_field($job, 'service_plan'))) ?></p>
    <?php endif; ?>
    <p><strong>Priority:</strong> <span class="<?= e(priority_pill_class($job['priority'])) ?>"><?= e(label_job_priority($job['priority'])) ?></span></p>
    <p><strong>Current status:</strong> <span class="<?= e(status_pill_class($job['status'])) ?>"><?= e(label_status($job['status'])) ?></span></p>
    <?php if (job_field($job, 'scheduled_at')): ?>
        <p><strong>Scheduled:</strong> <?= e(format_datetime((string) job_field($job, 'scheduled_at'))) ?></p>
    <?php endif; ?>
    <?php if (job_field($job, 'description')): ?>
        <p><strong>Notes:</strong></p>
        <p><?= nl2br(e((string) job_field($job, 'description'))) ?></p>
    <?php endif; ?>
    <?php if ($job['status'] === 'cancelled' && job_field($job, 'cancellation_note')): ?>
        <p><strong>Cancellation note:</strong></p>
        <p><?= nl2br(e((string) job_field($job, 'cancellation_note'))) ?></p>
    <?php endif; ?>
    <?php if ($usageDisplay): ?>
        <p><strong>Materials used (inventory):</strong></p>
        <ul class="plain-list">
            <?php foreach ($usageDisplay as $u): ?>
                <li><?= e(format_quantity((float) $u['quantity_used']) . ' ' . $u['unit'] . ' — ' . $u['name']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php elseif (job_field($job, 'materials_used')): ?>
        <p><strong>Materials used:</strong></p>
        <p><?= nl2br(e((string) job_field($job, 'materials_used'))) ?></p>
    <?php endif; ?>
</div>

<?php if ($job['status'] !== 'completed' && $job['status'] !== 'cancelled'): ?>

<?php if ($inventoryReady): ?>
<div class="card">
    <h2>Your inventory on hand</h2>
    <?php
    $hasStock = false;
    foreach ($stock as $s) {
        if ((float) $s['quantity'] > 0) {
            $hasStock = true;
            break;
        }
    }
    ?>
    <?php if (!$hasStock): ?>
        <p class="empty">No materials assigned yet. Ask admin to assign stock under Admin → Inventory.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Material</th><th>On hand</th></tr></thead>
            <tbody>
                <?php foreach ($stock as $s): ?>
                    <?php if ((float) $s['quantity'] > 0): ?>
                    <tr>
                        <td><?= e($s['name']) ?></td>
                        <td><?= e(format_quantity((float) $s['quantity']) . ' ' . $s['unit']) ?></td>
                    </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <h2>Work order</h2>
    <form method="post" action="" id="job-update-form">
        <?= csrf_field() ?>

        <?php if ($inventoryReady): ?>
        <div class="form-group">
            <label>Materials used (deducts from your stock)</label>
            <div id="material-lines">
                <?php
                $prefill = $existingUsage !== [] ? $existingUsage : [['inventory_item_id' => '', 'quantity_used' => '']];
                foreach ($prefill as $row):
                ?>
                <div class="material-line">
                    <select name="material_item_id[]" class="material-item-select">
                        <option value="">— Select material —</option>
                        <?php foreach ($stock as $s): ?>
                            <option value="<?= (int) $s['id'] ?>" <?= (int) ($row['inventory_item_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>>
                               <?= e($s['name']) ?> (<?= e(format_quantity((float) $s['quantity'])) ?> <?= e($s['unit']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="material_qty[]" class="material-qty-input" min="0" step="0.01" placeholder="Qty" value="<?= e((string) ($row['quantity_used'] ?? '')) ?>">
                    <button type="button" class="btn btn-ghost btn-sm material-remove" aria-label="Remove">Remove</button>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" id="add-material-line">+ Add material</button>
        </div>
        <div class="form-group">
            <label for="materials_notes">Extra notes (optional)</label>
            <textarea id="materials_notes" name="materials_notes" rows="3"><?= e($formMaterialsNotes) ?></textarea>
        </div>
        <?php else: ?>
        <div class="form-group">
            <label for="materials_notes">Materials / work notes</label>
            <textarea id="materials_notes" name="materials_notes" rows="4"><?= e($formMaterialsNotes) ?></textarea>
        </div>
        <?php endif; ?>

        <div class="form-actions">
            <button type="submit" name="status" value="in_progress" class="btn btn-ghost">Save materials &amp; notes</button>
            <a class="btn btn-ghost" href="<?= e(url('tech/jobs.php')) ?>">Back to list</a>
        </div>

        <div class="job-finish-actions">
            <h3>Finish work order</h3>
            <p class="form-hint">When the job is done, choose one action below.</p>
            <div class="job-action-buttons">
                <button type="submit" name="status" value="completed" class="btn btn-success btn-finish">Complete job</button>
                <?php if ($hasCancelColumns): ?>
                <button type="submit" name="status" value="cancelled" class="btn btn-danger btn-finish" id="cancel-job-btn">Cancel job</button>
                <?php endif; ?>
            </div>
            <?php if ($hasCancelColumns): ?>
            <div class="form-group job-cancel-note">
                <label for="cancellation_note">Cancellation note</label>
                <textarea id="cancellation_note" name="cancellation_note" rows="3" placeholder="Required only if you cancel this job"><?= e($formCancelNote) ?></textarea>
            </div>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php else: ?>
    <p><a class="btn btn-ghost" href="<?= e(url('tech/jobs.php')) ?>">Back to list</a></p>
<?php endif; ?>

<script src="<?= e(url('assets/js/job-materials.js')) ?>" defer></script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
