<?php



declare(strict_types=1);



require dirname(__DIR__) . '/includes/bootstrap.php';

require_role('customer');



$pdo = db();

ensure_customer_schema($pdo);

ensure_profile_schema($pdo);

$uid = (int) current_user()['id'];

$errors = [];



if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_payment') {

    csrf_verify();

    $billId = (int) ($_POST['bill_id'] ?? 0);

    $result = submit_gcash_payment_proof($pdo, $uid, $billId, $_FILES['payment_proof'] ?? []);

    if ($result['ok']) {

        flash_set('ok', 'GCash payment proof submitted. We will verify your payment soon.');

        header('Location: ' . url('customer/dashboard.php'));

        exit;

    }

    $errors[] = $result['error'] ?? 'Could not submit payment proof.';

}



$profile = $pdo->prepare(

    "SELECT account_number, monthly_due_amount, service_plan FROM users WHERE id = ? AND role = 'customer'"

);

$profile->execute([$uid]);

$profile = $profile->fetch() ?: [];

if (empty($profile['account_number'])) {

    $profile['account_number'] = assign_account_number($pdo, $uid);

}

sync_customer_plan_from_installation($pdo, $uid);

$subscription = customer_subscription_plan($pdo, $uid);

$paymentAlerts = customer_payment_alerts($pdo, $uid);



$currentBill = customer_current_bill($pdo, $uid);

$paymentHistory = customer_payment_history($pdo, $uid);

$gcashNumber = gcash_number($pdo);



$stmt = $pdo->prepare(

    'SELECT j.id, j.service_type, j.order_type, j.service_plan, j.status, j.priority, j.created_at, j.scheduled_at,

            u.full_name AS tech_name

     FROM jobs j

     LEFT JOIN users u ON u.id = j.assigned_to AND u.role = \'technician\'

     WHERE j.customer_id = ? AND j.order_type = \'repair\'

     ORDER BY j.created_at DESC'

);

$stmt->execute([$uid]);

$tickets = $stmt->fetchAll();



$flash = flash_get('ok');

$pageTitle = 'My dashboard';

$navSection = 'customer';

$active = 'dash';

require dirname(__DIR__) . '/includes/header.php';

?>

<h1>My dashboard</h1>

<?php if ($flash): ?>

    <div class="alert alert-success"><?= e($flash) ?></div>

<?php endif; ?>

<?php foreach ($paymentAlerts as $alert): ?>

    <div class="alert alert-<?= e($alert['type'] === 'danger' ? 'error' : 'warning') ?>"><?= e($alert['message']) ?></div>

<?php endforeach; ?>

<?php foreach ($errors as $err): ?>

    <div class="alert alert-error"><?= e($err) ?></div>

<?php endforeach; ?>



<div class="grid-2" style="margin-bottom:1.25rem;">

    <div class="card">

        <h2>My account</h2>

        <p class="account-number-display"><strong>Account number:</strong> <code><?= e($profile['account_number'] ?? '—') ?></code></p>

        <?php if ($subscription): ?>

            <p><strong>Your internet plan:</strong> <?= e(format_service_plan($subscription['mbps'])) ?></p>



        <?php else: ?>

            <p class="muted-inline">Your chosen internet plan will appear here automatically once you have an official customer account and installation is completed.</p>

        <?php endif; ?>

        <p><strong>Disconnection policy:</strong> Please pay within 3 days after your due date.</p>

        <p><strong>Customer policy:</strong> Minimum 1 year subscription before disconnect or plan change to avoid penalties.</p>

    </div>

    <div class="card">

        <h2>Monthly due</h2>

        <p><strong>Payment method:</strong> <?= e(payment_method_label()) ?> only</p>

        <?php if ($gcashNumber !== ''): ?>

            <p><strong>Send GCash to:</strong> <code><?= e($gcashNumber) ?></code></p>

            <p class="form-hint">Use your account number <code><?= e($profile['account_number'] ?? '') ?></code> as reference when paying.</p>

        <?php else: ?>

            <p class="muted-inline">09356566221</p>

        <?php endif; ?>



        <?php if ($currentBill): ?>

            <hr class="card-divider">

            <p><strong>This month:</strong> <?= e(date('F Y', strtotime($currentBill['bill_month'] . '-01'))) ?></p>

            <p>Amount: <?= e(format_money((float) $currentBill['amount'])) ?></p>

            <p>Due date: <?= e(format_datetime($currentBill['due_date'], true)) ?></p>

            <p>Status:

                <span class="badge <?= e(bill_status_badge_class($currentBill['status'])) ?>">

                    <?= e(bill_status_label($currentBill['status'])) ?>

                </span>

            </p>

            <?php if ($currentBill['status'] === 'unpaid'): ?>

                <form method="post" action="" enctype="multipart/form-data" class="payment-proof-form">

                    <?= csrf_field() ?>

                    <input type="hidden" name="action" value="submit_payment">

                    <input type="hidden" name="bill_id" value="<?= (int) $currentBill['id'] ?>">

                    <div class="form-group">

                        <label for="payment_proof">GCash payment screenshot (required)</label>

                        <input type="file" id="payment_proof" name="payment_proof" accept="image/jpeg,image/png,image/webp" required>

                        <p class="form-hint">Upload a screenshot of your successful GCash transfer.</p>

                    </div>

                    <button type="submit" class="btn btn-primary">Submit payment proof</button>

                </form>

            <?php elseif ($currentBill['status'] === 'pending_verification'): ?>

                <?php $proofUrl = payment_proof_url($currentBill['payment_proof'] ?? null); ?>

                <p class="form-hint">Submitted <?= e(format_datetime($currentBill['payment_submitted_at'] ?? '')) ?>. Waiting for admin verification.</p>

                <?php if ($proofUrl): ?>

                    <p><a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener">View submitted screenshot</a></p>

                <?php endif; ?>

            <?php endif; ?>

        <?php elseif (!empty($profile['monthly_due_amount']) && (float) $profile['monthly_due_amount'] > 0): ?>

            <p class="empty">No bill generated yet for this month.</p>

        <?php else: ?>

            <p class="muted-inline">No monthly billing on your account.</p>

        <?php endif; ?>

    </div>

</div>



<section class="dashboard-section">

    <h2>Payment history</h2>

    <div class="card" style="overflow-x:auto;">

        <?php if (!$paymentHistory): ?>

            <p class="empty">No payment records yet.</p>

        <?php else: ?>

            <table>

                <thead>

                    <tr>

                        <th>Billing period</th>

                        <th>Amount</th>

                        <th>Due date</th>

                        <th>Status</th>

                        <th>Paid on</th>

                        <th></th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($paymentHistory as $bill): ?>

                        <tr>

                            <td><?= e(date('F Y', strtotime($bill['bill_month'] . '-01'))) ?></td>

                            <td><?= e(format_money((float) $bill['amount'])) ?></td>

                            <td><?= e(format_datetime($bill['due_date'], true)) ?></td>

                            <td>

                                <span class="badge <?= e(bill_status_badge_class($bill['status'])) ?>">

                                    <?= e(bill_status_label($bill['status'])) ?>

                                </span>

                            </td>

                            <td><?= !empty($bill['paid_at']) ? e(format_datetime($bill['paid_at'])) : '—' ?></td>

                            <td>

                                <?php

                                $isCurrentBill = $currentBill && (int) $bill['id'] === (int) $currentBill['id'];

                                ?>

                                <?php if ($bill['status'] === 'unpaid' && !$isCurrentBill): ?>

                                    <form method="post" action="" enctype="multipart/form-data" class="payment-proof-form payment-proof-form--inline">

                                        <?= csrf_field() ?>

                                        <input type="hidden" name="action" value="submit_payment">

                                        <input type="hidden" name="bill_id" value="<?= (int) $bill['id'] ?>">

                                        <input type="file" id="payment_proof_hist_<?= (int) $bill['id'] ?>" name="payment_proof" accept="image/jpeg,image/png,image/webp" required title="GCash screenshot">

                                        <button type="submit" class="btn btn-ghost btn-sm">Submit proof</button>

                                    </form>

                                <?php elseif ($bill['status'] === 'pending_verification'): ?>

                                    <?php $proofUrl = payment_proof_url($bill['payment_proof'] ?? null); ?>

                                    <?php if ($proofUrl): ?>

                                        <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener">View proof</a>

                                    <?php else: ?>

                                        <span class="muted-inline">Submitted</span>

                                    <?php endif; ?>

                                <?php elseif ($bill['status'] === 'unpaid' && $isCurrentBill): ?>

                                    <span class="muted-inline">Pay above</span>

                                <?php else: ?>

                                    <span class="muted-inline">—</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </div>

</section>



<section class="dashboard-section">

    <div class="toolbar dashboard-section-toolbar">

        <h2>Repair ticket history</h2>



    </div>

    <div class="card" style="overflow-x:auto;">

        <?php if (!$tickets): ?>

            <p class="empty">You have not submitted any repair requests yet.</p>

        <?php else: ?>

            <table>

                <thead>

                    <tr>

                        <th>Ticket</th>

                        <th>Service</th>

                        <th>Preferred date</th>

                        <th>Status</th>

                        <th>Assigned technician</th>

                        <th>Submitted</th>

                        <th></th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($tickets as $t): ?>

                        <tr>

                            <td>#<?= (int) $t['id'] ?></td>

                            <td><?= e(format_job_service_label($t)) ?></td>

                            <td><?= e(format_datetime($t['scheduled_at'] ?? null)) ?></td>

                            <td><span class="<?= e(status_pill_class($t['status'])) ?>"><?= e(label_status($t['status'])) ?></span></td>

                            <td>

                                <?php if ($t['tech_name']): ?>

                                    <?= e($t['tech_name']) ?>

                                <?php elseif (in_array($t['status'], ['pending'], true)): ?>

                                    <span class="muted-inline">Waiting for assignment</span>

                                <?php else: ?>

                                    <span class="muted-inline">Not assigned yet</span>

                                <?php endif; ?>

                            </td>

                            <td><?= e(format_datetime($t['created_at'])) ?></td>

                            <td><a href="<?= e(url('customer/ticket.php?id=' . (int) $t['id'])) ?>">View</a></td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </div>

</section>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

