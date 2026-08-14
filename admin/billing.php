<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
ensure_customer_schema($pdo);
ensure_profile_schema($pdo);

$paySearch = trim((string) ($_GET['pay_q'] ?? ''));
$payDateFrom = trim((string) ($_GET['pay_from'] ?? ''));
$payDateTo = trim((string) ($_GET['pay_to'] ?? ''));

function billing_redirect_url(string $paySearch, string $payDateFrom, string $payDateTo): string
{
    $params = array_filter([
        'pay_q' => $paySearch,
        'pay_from' => $payDateFrom,
        'pay_to' => $payDateTo,
    ], static fn(string $v): bool => $v !== '');

    $qs = http_build_query($params);
    return url('admin/billing.php' . ($qs !== '' ? '?' . $qs : ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');
    $billId = (int) ($_POST['bill_id'] ?? 0);
    $paySearch = trim((string) ($_POST['pay_q'] ?? $paySearch));
    $payDateFrom = trim((string) ($_POST['pay_from'] ?? $payDateFrom));
    $payDateTo = trim((string) ($_POST['pay_to'] ?? $payDateTo));

    if ($action === 'approve' && $billId > 0 && approve_bill_payment($pdo, $billId)) {
        flash_set('ok', 'Payment approved and bill marked as paid.');
    } elseif ($action === 'reject' && $billId > 0 && reject_bill_payment($pdo, $billId)) {
        flash_set('ok', 'Payment proof rejected. Customer can submit again.');
    } else {
        flash_set('ok', 'Could not update payment.');
    }
    header('Location: ' . billing_redirect_url($paySearch, $payDateFrom, $payDateTo));
    exit;
}

$pending = pending_payment_bills($pdo);
$paymentHistory = admin_payment_history($pdo, [
    'q' => $paySearch,
    'date_from' => $payDateFrom,
    'date_to' => $payDateTo,
]);

$flash = flash_get('ok');
$pageTitle = 'Payments';
$navSection = 'admin';
$active = 'billing';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Payments</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>

<div class="card" style="overflow-x:auto; margin-bottom: 1.25rem;">
    <h2>GCash verification</h2>

    <?php if (!$pending): ?>
        <p class="empty">No payments waiting for verification.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Account #</th>
                    <th>Bill month</th>
                    <th>Amount</th>
                    <th>Submitted</th>
                    <th>Proof</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pending as $bill): ?>
                    <?php $proofUrl = payment_proof_url($bill['payment_proof'] ?? null); ?>
                    <tr>
                        <td><?= e($bill['customer_name']) ?></td>
                        <td><code><?= e($bill['account_number'] ?? '—') ?></code></td>
                        <td><?= e(date('F Y', strtotime($bill['bill_month'] . '-01'))) ?></td>
                        <td><?= e(format_money((float) $bill['amount'])) ?></td>
                        <td><?= e(format_datetime($bill['payment_submitted_at'] ?? '')) ?></td>
                        <td>
                            <?php if ($proofUrl): ?>
                                <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener">View screenshot</a>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($proofUrl): ?>
                                <img src="<?= e($proofUrl) ?>" alt="Payment proof" class="payment-proof-thumb">
                            <?php endif; ?>
                            <form method="post" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="approve">
                                <input type="hidden" name="bill_id" value="<?= (int) $bill['id'] ?>">
                                <?php if ($paySearch !== ''): ?><input type="hidden" name="pay_q" value="<?= e($paySearch) ?>"><?php endif; ?>
                                <?php if ($payDateFrom !== ''): ?><input type="hidden" name="pay_from" value="<?= e($payDateFrom) ?>"><?php endif; ?>
                                <?php if ($payDateTo !== ''): ?><input type="hidden" name="pay_to" value="<?= e($payDateTo) ?>"><?php endif; ?>
                                <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                            </form>
                            <form method="post" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="bill_id" value="<?= (int) $bill['id'] ?>">
                                <?php if ($paySearch !== ''): ?><input type="hidden" name="pay_q" value="<?= e($paySearch) ?>"><?php endif; ?>
                                <?php if ($payDateFrom !== ''): ?><input type="hidden" name="pay_from" value="<?= e($payDateFrom) ?>"><?php endif; ?>
                                <?php if ($payDateTo !== ''): ?><input type="hidden" name="pay_to" value="<?= e($payDateTo) ?>"><?php endif; ?>
                                <button type="submit" class="btn btn-ghost btn-sm">Reject</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="card" style="overflow-x:auto;">
    <h2>Payment history</h2>
    <form method="get" action="" class="payment-history-filters">
        <div class="form-group">
            <label for="pay_q">Customer</label>
            <input
                type="search"
                name="pay_q"
                id="pay_q"
                placeholder="Name, account #, username, or phone…"
                value="<?= e($paySearch) ?>"
                autocomplete="off"
            >
        </div>
        <div class="form-group">
            <label for="pay_from">Payment date from</label>
            <input type="date" name="pay_from" id="pay_from" value="<?= e($payDateFrom) ?>">
        </div>
        <div class="form-group">
            <label for="pay_to">Payment date to</label>
            <input type="date" name="pay_to" id="pay_to" value="<?= e($payDateTo) ?>">
        </div>
        <button type="submit" class="btn btn-primary">Search</button>
        <?php if ($paySearch !== '' || $payDateFrom !== '' || $payDateTo !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('admin/billing.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (!$paymentHistory): ?>
        <p class="empty"><?= ($paySearch !== '' || $payDateFrom !== '' || $payDateTo !== '')
            ? 'No payment records match your search.'
            : 'No payment records yet.' ?></p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Account #</th>
                    <th>Billing period</th>
                    <th>Amount</th>
                    <th>Due date</th>
                    <th>Status</th>
                    <th>Proof submitted</th>
                    <th>Payment date</th>
                    <th>Proof</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($paymentHistory as $bill): ?>
                    <?php $proofUrl = payment_proof_url($bill['payment_proof'] ?? null); ?>
                    <tr>
                        <td><?= e($bill['customer_name']) ?></td>
                        <td><code><?= e($bill['account_number'] ?? '—') ?></code></td>
                        <td><?= e(date('F Y', strtotime($bill['bill_month'] . '-01'))) ?></td>
                        <td><?= e(format_money((float) $bill['amount'])) ?></td>
                        <td><?= e(format_datetime($bill['due_date'], true)) ?></td>
                        <td>
                            <span class="badge <?= e(bill_status_badge_class($bill['status'])) ?>">
                                <?= e(bill_status_label($bill['status'])) ?>
                            </span>
                        </td>
                        <td><?= !empty($bill['payment_submitted_at']) ? e(format_datetime($bill['payment_submitted_at'])) : '—' ?></td>
                        <td><?= !empty($bill['paid_at']) ? e(format_datetime($bill['paid_at'])) : '—' ?></td>
                        <td>
                            <?php if ($proofUrl): ?>
                                <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener">View</a>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
