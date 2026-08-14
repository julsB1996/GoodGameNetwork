<?php

declare(strict_types=1);

function generate_account_number(PDO $pdo): string
{
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $num = str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare('SELECT id FROM users WHERE account_number = ? LIMIT 1');
        $stmt->execute([$num]);
        if (!$stmt->fetch()) {
            return $num;
        }
    }
    throw new RuntimeException('Could not generate a unique account number.');
}

function assign_account_number(PDO $pdo, int $customerId): string
{
    $stmt = $pdo->prepare("SELECT account_number FROM users WHERE id = ? AND role = 'customer'");
    $stmt->execute([$customerId]);
    $existing = $stmt->fetchColumn();
    if ($existing) {
        return (string) $existing;
    }
    $num = generate_account_number($pdo);
    $up = $pdo->prepare("UPDATE users SET account_number = ? WHERE id = ? AND role = 'customer'");
    $up->execute([$num, $customerId]);
    return $num;
}

function backfill_customer_account_numbers(PDO $pdo): int
{
    $rows = $pdo->query(
        "SELECT id FROM users WHERE role = 'customer' AND (account_number IS NULL OR account_number = '')"
    )->fetchAll();
    $count = 0;
    foreach ($rows as $row) {
        assign_account_number($pdo, (int) $row['id']);
        $count++;
    }
    return $count;
}

function format_money(float $amount): string
{
    return '₱' . number_format($amount, 2);
}

function ensure_customer_monthly_bill(PDO $pdo, int $customerId, ?string $forMonth = null): void
{
    $forMonth = $forMonth ?? date('Y-m');
    $stmt = $pdo->prepare(
        "SELECT monthly_due_amount FROM users WHERE id = ? AND role = 'customer' AND active = 1"
    );
    $stmt->execute([$customerId]);
    $amount = $stmt->fetchColumn();
    if ($amount === false || $amount === null || (float) $amount <= 0) {
        return;
    }
    $amount = (float) $amount;
    $dueDate = date('Y-m-t', strtotime($forMonth . '-01'));

    $ins = $pdo->prepare(
        'INSERT IGNORE INTO customer_bills (customer_id, bill_month, amount, due_date, status)
         VALUES (?, ?, ?, ?, ?)'
    );
    $ins->execute([$customerId, $forMonth, $amount, $dueDate, 'unpaid']);
}

function customer_current_bill(PDO $pdo, int $customerId): ?array
{
    ensure_customer_monthly_bill($pdo, $customerId);
    $stmt = $pdo->prepare(
        'SELECT * FROM customer_bills WHERE customer_id = ? AND bill_month = ? LIMIT 1'
    );
    $stmt->execute([$customerId, date('Y-m')]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function customer_unpaid_bills(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare(
        "SELECT * FROM customer_bills
         WHERE customer_id = ? AND status IN ('unpaid', 'pending_verification')
         ORDER BY bill_month DESC"
    );
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}

function customer_payment_history(PDO $pdo, int $customerId): array
{
    ensure_customer_monthly_bill($pdo, $customerId);
    $stmt = $pdo->prepare(
        'SELECT * FROM customer_bills WHERE customer_id = ? ORDER BY bill_month DESC'
    );
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}

function payment_method_label(): string
{
    return 'GCash';
}

function gcash_number(PDO $pdo): string
{
    return trim((string) app_setting_get($pdo, 'gcash_number', ''));
}

function bill_status_label(string $status): string
{
    return match ($status) {
        'pending_verification' => 'Pending verification',
        'paid' => 'Paid',
        default => 'Unpaid',
    };
}

function bill_status_badge_class(string $status): string
{
    return match ($status) {
        'paid' => 'status-completed',
        'pending_verification' => 'status-assigned',
        default => 'status-pending',
    };
}

function payment_proof_url(?string $relativePath): ?string
{
    return profile_photo_url($relativePath);
}

/**
 * @return array{ok: bool, error: ?string}
 */
function submit_gcash_payment_proof(PDO $pdo, int $customerId, int $billId, array $file): array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM customer_bills WHERE id = ? AND customer_id = ? LIMIT 1'
    );
    $stmt->execute([$billId, $customerId]);
    $bill = $stmt->fetch();
    if (!$bill) {
        return ['ok' => false, 'error' => 'Bill not found.'];
    }
    if ($bill['status'] === 'paid') {
        return ['ok' => false, 'error' => 'This bill is already paid.'];
    }
    if ($bill['status'] === 'pending_verification') {
        return ['ok' => false, 'error' => 'Payment proof is already submitted and awaiting verification.'];
    }

    $destDir = uploads_base_dir() . '/payments/' . $customerId;
    $basename = 'bill_' . $billId . '_' . time();
    $upload = save_image_upload($file, $destDir, $basename);
    if (!$upload['ok']) {
        return ['ok' => false, 'error' => $upload['error'] ?? 'Could not upload payment proof.'];
    }

    $up = $pdo->prepare(
        "UPDATE customer_bills
         SET status = 'pending_verification', payment_method = 'gcash', payment_proof = ?, payment_submitted_at = NOW()
         WHERE id = ? AND customer_id = ? AND status = 'unpaid'"
    );
    $up->execute([$upload['path'], $billId, $customerId]);

    if ($up->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Could not submit payment proof. Please try again.'];
    }

    return ['ok' => true, 'error' => null];
}

function pending_payment_bills(PDO $pdo): array
{
    return $pdo->query(
        "SELECT b.*, u.full_name AS customer_name, u.account_number, u.username
         FROM customer_bills b
         INNER JOIN users u ON u.id = b.customer_id
         WHERE b.status = 'pending_verification'
         ORDER BY b.payment_submitted_at DESC"
    )->fetchAll();
}

/**
 * @param array{q?: string, date_from?: string, date_to?: string} $filters
 */
function admin_payment_history(PDO $pdo, array $filters = [], int $limit = 150): array
{
    $q = trim((string) ($filters['q'] ?? ''));
    $dateFrom = trim((string) ($filters['date_from'] ?? ''));
    $dateTo = trim((string) ($filters['date_to'] ?? ''));

    if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $dateFrom = '';
    }
    if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $dateTo = '';
    }

    $sql = "SELECT b.*, u.full_name AS customer_name, u.account_number, u.username
            FROM customer_bills b
            INNER JOIN users u ON u.id = b.customer_id AND u.role = 'customer'
            WHERE 1=1";
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $sql .= ' AND (u.full_name LIKE ? OR u.account_number LIKE ? OR u.username LIKE ? OR u.phone LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }

    if ($dateFrom !== '' || $dateTo !== '') {
        $sql .= ' AND (b.paid_at IS NOT NULL OR b.payment_submitted_at IS NOT NULL)';
        if ($dateFrom !== '') {
            $sql .= ' AND DATE(COALESCE(b.paid_at, b.payment_submitted_at)) >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $sql .= ' AND DATE(COALESCE(b.paid_at, b.payment_submitted_at)) <= ?';
            $params[] = $dateTo;
        }
    }

    $sql .= ' ORDER BY COALESCE(b.paid_at, b.payment_submitted_at, b.created_at) DESC LIMIT ' . (int) $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function approve_bill_payment(PDO $pdo, int $billId): bool
{
    $stmt = $pdo->prepare(
        "UPDATE customer_bills SET status = 'paid', paid_at = NOW() WHERE id = ? AND status = 'pending_verification'"
    );
    $stmt->execute([$billId]);
    return $stmt->rowCount() > 0;
}

function reject_bill_payment(PDO $pdo, int $billId): bool
{
    $stmt = $pdo->prepare(
        "UPDATE customer_bills
         SET status = 'unpaid', payment_proof = NULL, payment_submitted_at = NULL
         WHERE id = ? AND status = 'pending_verification'"
    );
    $stmt->execute([$billId]);
    return $stmt->rowCount() > 0;
}

function apply_service_plan_to_customer(PDO $pdo, int $customerId, int $mbps): void
{
    if (!valid_service_plan($mbps)) {
        return;
    }
    $price = service_plan_price($mbps);
    if ($price === null) {
        return;
    }
    $stmt = $pdo->prepare(
        "UPDATE users SET service_plan = ?, monthly_due_amount = ? WHERE id = ? AND role = 'customer'"
    );
    $stmt->execute([$mbps, $price, $customerId]);
    ensure_customer_monthly_bill($pdo, $customerId);
}

/**
 * Copies the customer's subscribed plan from a completed installation job.
 */
function sync_customer_plan_from_installation(PDO $pdo, int $customerId): bool
{
    $userStmt = $pdo->prepare("SELECT phone FROM users WHERE id = ? AND role = 'customer'");
    $userStmt->execute([$customerId]);
    $phone = trim((string) ($userStmt->fetchColumn() ?: ''));

    $plan = null;

    $linked = $pdo->prepare(
        "SELECT id, service_plan FROM jobs
         WHERE customer_id = ? AND order_type = 'installation' AND service_plan IS NOT NULL
         ORDER BY CASE WHEN status = 'completed' THEN 0 ELSE 1 END, created_at DESC
         LIMIT 1"
    );
    $linked->execute([$customerId]);
    $linkedJob = $linked->fetch();
    if ($linkedJob) {
        $plan = (int) $linkedJob['service_plan'];
    }

    if ($plan === null && $phone !== '') {
        $byPhone = $pdo->prepare(
            "SELECT id, service_plan FROM jobs
             WHERE order_type = 'installation' AND service_plan IS NOT NULL AND status = 'completed'
               AND phone = ?
             ORDER BY completed_at DESC, created_at DESC
             LIMIT 1"
        );
        $byPhone->execute([$phone]);
        $phoneJob = $byPhone->fetch();
        if ($phoneJob) {
            $plan = (int) $phoneJob['service_plan'];
            $pdo->prepare('UPDATE jobs SET customer_id = ? WHERE id = ? AND customer_id IS NULL')
                ->execute([$customerId, (int) $phoneJob['id']]);
        }
    }

    if ($plan === null || !valid_service_plan($plan)) {
        return false;
    }

    apply_service_plan_to_customer($pdo, $customerId, $plan);
    return true;
}

function activate_customer_subscription_from_job(PDO $pdo, int $jobId): void
{
    $stmt = $pdo->prepare('SELECT * FROM jobs WHERE id = ? LIMIT 1');
    $stmt->execute([$jobId]);
    $job = $stmt->fetch();
    if (!$job) {
        return;
    }
    if (($job['order_type'] ?? '') !== 'installation' || empty($job['service_plan'])) {
        return;
    }
    if (($job['status'] ?? '') !== 'completed') {
        return;
    }

    $plan = (int) $job['service_plan'];
    $customerId = !empty($job['customer_id']) ? (int) $job['customer_id'] : 0;

    if ($customerId <= 0) {
        $phone = trim((string) ($job['phone'] ?? ''));
        if ($phone !== '') {
            $find = $pdo->prepare(
                "SELECT id FROM users WHERE role = 'customer' AND phone = ? AND active = 1 LIMIT 1"
            );
            $find->execute([$phone]);
            $customerId = (int) ($find->fetchColumn() ?: 0);
            if ($customerId > 0) {
                $pdo->prepare('UPDATE jobs SET customer_id = ? WHERE id = ?')->execute([$customerId, $jobId]);
            }
        }
    }

    if ($customerId > 0) {
        apply_service_plan_to_customer($pdo, $customerId, $plan);
    }
}

function customer_subscription_plan(PDO $pdo, int $customerId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT service_plan, monthly_due_amount FROM users WHERE id = ? AND role = 'customer'"
    );
    $stmt->execute([$customerId]);
    $row = $stmt->fetch();
    if (!$row || empty($row['service_plan'])) {
        return null;
    }
    $mbps = (int) $row['service_plan'];
    return [
        'mbps' => $mbps,
        'label' => format_service_plan_with_price($mbps),
        'price' => service_plan_price($mbps) ?? (float) ($row['monthly_due_amount'] ?? 0),
    ];
}

/**
 * @return list<array{type: string, message: string}>
 */
function customer_payment_alerts(PDO $pdo, int $customerId, int $daysBefore = 7): array
{
    $alerts = [];
    $bills = customer_unpaid_bills($pdo, $customerId);
    $today = strtotime(date('Y-m-d'));

    foreach ($bills as $bill) {
        if (($bill['status'] ?? '') === 'paid') {
            continue;
        }
        $dueTs = strtotime((string) $bill['due_date']);
        if ($dueTs === false) {
            continue;
        }
        $daysLeft = (int) floor(($dueTs - $today) / 86400);
        $amount = format_money((float) $bill['amount']);
        $dueLabel = format_datetime($bill['due_date'], true);
        $monthLabel = date('F Y', strtotime($bill['bill_month'] . '-01'));

        if ($daysLeft < 0) {
            $alerts[] = [
                'type' => 'danger',
                'message' => "Overdue: Your {$monthLabel} payment of {$amount} was due on {$dueLabel}. Pay via GCash now to avoid disconnection.",
            ];
        } elseif ($daysLeft <= $daysBefore) {
            $dayWord = $daysLeft === 0 ? 'today' : ($daysLeft === 1 ? 'tomorrow' : "in {$daysLeft} days");
            $alerts[] = [
                'type' => 'warning',
                'message' => "Payment due {$dayWord}: Your {$monthLabel} subscription ({$amount}) must be paid by {$dueLabel} to avoid disconnection.",
            ];
        }
    }

    return $alerts;
}

function technician_stock_matrix(PDO $pdo): array
{
    if (!inventory_is_ready($pdo)) {
        return [];
    }
    return $pdo->query(
        'SELECT u.id AS tech_id, u.full_name AS tech_name, i.name AS item_name, i.unit,
                COALESCE(t.quantity, 0) AS quantity
         FROM users u
         CROSS JOIN inventory_items i
         LEFT JOIN technician_inventory t
           ON t.technician_id = u.id AND t.inventory_item_id = i.id
         WHERE u.role = \'technician\' AND u.active = 1 AND i.active = 1
         ORDER BY u.full_name, i.name'
    )->fetchAll();
}
