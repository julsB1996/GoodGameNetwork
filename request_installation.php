<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect_after_login();
}

$pdo = db();
ensure_customer_schema($pdo);

$plans = service_plan_catalog();
$selectedPlan = isset($_GET['plan']) ? (int) $_GET['plan'] : 0;
if (!valid_service_plan($selectedPlan)) {
    $selectedPlan = 0;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $servicePlan = (int) ($_POST['service_plan'] ?? 0);
    $priority = (string) ($_POST['priority'] ?? 'residential');
    $preferredDate = trim((string) ($_POST['preferred_date'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));

    if ($fullName === '' || $phone === '' || $address === '') {
        $errors[] = 'Full name, phone, and service address are required.';
    }
    if (!valid_service_plan($servicePlan)) {
        $errors[] = 'Select the internet plan you want.';
    }
    if (!valid_job_priority($priority)) {
        $priority = 'residential';
    }

    $scheduledAt = null;
    if ($preferredDate === '') {
        $errors[] = 'Select your preferred installation date and time.';
    } else {
        $scheduledAt = parse_datetime_local($preferredDate);
        if ($scheduledAt === null) {
            $errors[] = 'Enter a valid preferred date and time.';
        } elseif (substr($preferredDate, 0, 10) < date('Y-m-d')) {
            $errors[] = 'Preferred date cannot be in the past.';
        }
    }

    $adminId = default_admin_user_id($pdo);
    if ($adminId === null) {
        $errors[] = 'Installation requests are unavailable right now. Please call us instead.';
    }

    if (!$errors) {
        $descriptionParts = ['Online installation request.'];
        if ($email !== '') {
            $descriptionParts[] = 'Email: ' . $email;
        }
        if ($notes !== '') {
            $descriptionParts[] = 'Notes: ' . $notes;
        }
        $description = implode("\n", $descriptionParts);

        $stmt = $pdo->prepare(
            'INSERT INTO jobs (
                customer_name, address, phone, service_type, order_type, service_plan,
                description, priority, status, scheduled_at, created_by, customer_id
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $fullName,
            $address,
            $phone,
            derive_job_service_type('installation', $servicePlan),
            'installation',
            $servicePlan,
            $description,
            $priority,
            'pending',
            $scheduledAt,
            $adminId,
            null,
        ]);

        flash_set('ok', 'Installation request submitted. We will contact you to confirm your schedule.');
        header('Location: ' . url('index.php'));
        exit;
    }

    $selectedPlan = $servicePlan;
} else {
    $_POST['service_plan'] = $selectedPlan > 0 ? (string) $selectedPlan : '';
    $_POST['priority'] = 'residential';
}

$pageTitle = 'Request installation';
$navSection = 'guest';
$isLandingPage = true;
require __DIR__ . '/includes/header.php';
?>
<div class="landing-page">
    <section class="page-hero-compact">
        <p class="landing-eyebrow">Get connected</p>
        <h1>Request installation</h1>
        <p class="page-intro">Fill in your details and chosen plan. Our team will review your request and contact you to schedule installation.</p>
    </section>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <div class="card form-card-wide">
            <form method="post" action="">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" required value="<?= e($_POST['full_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="phone">Contact phone</label>
                    <input type="text" id="phone" name="phone" required value="<?= e($_POST['phone'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="email">Email (optional)</label>
                    <input type="email" id="email" name="email" value="<?= e($_POST['email'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="address">Service address</label>
                    <input type="text" id="address" name="address" required placeholder="House no., street, barangay, city"
                           value="<?= e($_POST['address'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="service_plan">Internet plan</label>
                    <select id="service_plan" name="service_plan" required>
                        <option value="">— Select plan —</option>
                        <?php foreach ($plans as $mbps => $price): ?>
                            <option value="<?= (int) $mbps ?>" <?= (string) ($_POST['service_plan'] ?? '') === (string) $mbps ? 'selected' : '' ?>>
                                <?= e(format_service_plan_with_price((int) $mbps)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="priority">Priority</label>
                    <select id="priority" name="priority">
                        <?php foreach (job_priority_options() as $p): ?>
                            <option value="<?= e($p) ?>" <?= ($_POST['priority'] ?? 'residential') === $p ? 'selected' : '' ?>>
                                <?= e(label_job_priority($p)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="preferred_date">Preferred installation date & time</label>
                    <input type="datetime-local" id="preferred_date" name="preferred_date" required
                           min="<?= e(date('Y-m-d\TH:i')) ?>"
                           value="<?= e($_POST['preferred_date'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="notes">Additional notes (optional)</label>
                    <textarea id="notes" name="notes" rows="4"
                              placeholder="Landmark, gate code, best time to call, etc."><?= e($_POST['notes'] ?? '') ?></textarea>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary btn-lg">Submit installation request</button>
                    <a class="btn btn-ghost" href="<?= e(url('index.php')) ?>">Back to plans</a>
                </div>
            </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
