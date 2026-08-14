<?php

function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $config = require dirname(__DIR__) . '/config/config.php';
    $base = rtrim((string) ($config['base_url'] ?? ''), '/');
    return $base;
}

function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    $b = base_url();
    if ($b === '') {
        return '/' . $path;
    }
    return $b . ($path !== '' ? '/' . $path : '');
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_set(string $key, string $message): void
{
    $_SESSION['_flash'][$key] = $message;
}

function flash_get(string $key): ?string
{
    if (!isset($_SESSION['_flash'][$key])) {
        return null;
    }
    $m = (string) $_SESSION['_flash'][$key];
    unset($_SESSION['_flash'][$key]);
    return $m;
}

function status_pill_class(string $status): string
{
    return 'pill pill-' . preg_replace('/[^a-z_]/', '', strtolower(str_replace(' ', '_', $status)));
}

function priority_pill_class(string $p): string
{
    return match ($p) {
        'commercial' => 'pill pill-commercial',
        'residential' => 'pill pill-residential',
        default => 'pill pill-' . preg_replace('/[^a-z_]/', '', strtolower($p)),
    };
}

function job_priority_options(): array
{
    return ['residential', 'commercial'];
}

function label_job_priority(string $priority): string
{
    return match ($priority) {
        'commercial' => 'Commercial (Priority)',
        'residential' => 'Residential',
        default => ucfirst(str_replace('_', ' ', $priority)),
    };
}

function valid_job_priority(?string $priority): bool
{
    return in_array($priority, job_priority_options(), true);
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = (string) ($_POST['_csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        echo 'Invalid or expired form. Go back and try again.';
        exit;
    }
}

function format_datetime(?string $dt, bool $dateOnly = false): string
{
    if ($dt === null || $dt === '') {
        return '—';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return $dt;
    }
    return $dateOnly ? date('Y-m-d', $ts) : date('Y-m-d H:i', $ts);
}

function parse_datetime_local(?string $value): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    if (!$dt) {
        return null;
    }
    return $dt->format('Y-m-d H:i:s');
}

function label_status(string $status): string
{
    return str_replace('_', ' ', $status);
}

/** Safe read of a job row field when DB columns may be missing on older installs. */
function job_field(array $job, string $key, mixed $default = null): mixed
{
    return array_key_exists($key, $job) ? $job[$key] : $default;
}

function technician_completed_visibility_hours(): int
{
    return 24;
}

function technician_job_visibility_sql(string $tableAlias = ''): string
{
    $hours = technician_completed_visibility_hours();
    $t = $tableAlias !== '' ? $tableAlias . '.' : '';
    return "(
        {$t}status != 'completed'
        OR {$t}completed_at IS NULL
        OR {$t}completed_at >= DATE_SUB(NOW(), INTERVAL {$hours} HOUR)
    )";
}

function technician_can_view_job(array $job): bool
{
    if (($job['status'] ?? '') !== 'completed') {
        return true;
    }
    $completedAt = (string) ($job['completed_at'] ?? '');
    if ($completedAt === '') {
        return true;
    }
    $ts = strtotime($completedAt);
    if ($ts === false) {
        return false;
    }
    return $ts >= time() - (technician_completed_visibility_hours() * 3600);
}

/**
 * @return list<array<string, mixed>>
 */
function admin_technicians_working_now(PDO $pdo): array
{
    return $pdo->query(
        "SELECT u.id AS tech_id, u.full_name AS tech_name,
                j.id AS job_id, j.customer_name, j.service_type, j.order_type, j.service_plan,
                j.status, j.updated_at
         FROM jobs j
         INNER JOIN users u ON u.id = j.assigned_to AND u.role = 'technician' AND u.active = 1
         WHERE j.status = 'in_progress'
         ORDER BY j.updated_at DESC, u.full_name ASC"
    )->fetchAll();
}

/**
 * @return list<array<string, mixed>>
 */
function admin_technicians_assigned_waiting(PDO $pdo): array
{
    return $pdo->query(
        "SELECT u.id AS tech_id, u.full_name AS tech_name,
                j.id AS job_id, j.customer_name, j.service_type, j.order_type, j.service_plan,
                j.status, j.scheduled_at, j.created_at
         FROM jobs j
         INNER JOIN users u ON u.id = j.assigned_to AND u.role = 'technician' AND u.active = 1
         WHERE j.status = 'assigned'
         ORDER BY j.created_at DESC, u.full_name ASC"
    )->fetchAll();
}

function generate_invite_code(int $bytes = 8): string
{
    // Short, human-typed invitation code (hex).
    return strtoupper(bin2hex(random_bytes($bytes)));
}

/** @return array<int, float> Mbps => monthly price (PHP) */
function service_plan_catalog(): array
{
    return [
        50 => 1299.00,
        100 => 1599.00,
        150 => 1899.00,
        200 => 2299.00,
        250 => 2699.00,
        300 => 3199.00,
        350 => 3699.00,
        400 => 4199.00,
        450 => 4699.00,
        500 => 5299.00,
    ];
}

/** @return list<int> */
function service_plan_options(): array
{
    return array_keys(service_plan_catalog());
}

function service_plan_price(?int $mbps): ?float
{
    if ($mbps === null) {
        return null;
    }
    $catalog = service_plan_catalog();
    return isset($catalog[$mbps]) ? (float) $catalog[$mbps] : null;
}

function valid_service_plan(?int $mbps): bool
{
    return $mbps !== null && service_plan_price($mbps) !== null;
}

function format_service_plan(?int $mbps): string
{
    return $mbps ? $mbps . ' Mbps' : '';
}

function format_service_plan_with_price(?int $mbps): string
{
    if (!$mbps) {
        return '';
    }
    $price = service_plan_price($mbps);
    if ($price === null) {
        return format_service_plan($mbps);
    }
    return format_service_plan($mbps) . ' — ' . format_money($price) . '/month';
}

function derive_job_service_type(string $orderType, ?int $servicePlan = null): string
{
    if ($orderType === 'installation') {
        if ($servicePlan !== null && valid_service_plan($servicePlan)) {
            return 'Installation — ' . format_service_plan($servicePlan);
        }
        return 'Installation';
    }
    return 'Repair';
}

function default_admin_user_id(PDO $pdo): ?int
{
    $id = $pdo->query(
        "SELECT id FROM users WHERE role = 'admin' AND active = 1 ORDER BY id ASC LIMIT 1"
    )->fetchColumn();
    return $id !== false ? (int) $id : null;
}

function format_job_service_label(array $job): string
{
    $orderType = (string) job_field($job, 'order_type', '');
    $plan = job_field($job, 'service_plan');
    if ($orderType === 'installation' && $plan) {
        return 'Installation — ' . format_service_plan((int) $plan);
    }
    if ($orderType === 'installation') {
        return 'Installation';
    }
    return (string) ($job['service_type'] ?? 'Repair');
}

function send_email(string $to, string $subject, string $body): bool
{
    // Uses PHP's mail() by default. Configure your server/XAMPP mail transport if needed.
    $config = require dirname(__DIR__) . '/config/config.php';
    $mail = $config['mail'] ?? [];
    $from = (string) ($mail['from'] ?? 'no-reply@example.com');
    $fromName = (string) ($mail['from_name'] ?? 'ISP Job Order');

    $headers = [];
    $headers[] = 'From: ' . $fromName . ' <' . $from . '>';
    if (!empty($from)) {
        $headers[] = 'Reply-To: ' . $from;
    }
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    $headersStr = implode("\r\n", $headers);

    return @mail($to, $subject, $body, $headersStr);
}
