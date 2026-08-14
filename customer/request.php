<?php



declare(strict_types=1);



require dirname(__DIR__) . '/includes/bootstrap.php';

require_role('customer');



$pdo = db();

ensure_customer_schema($pdo);

$u = current_user();

$profile = load_customer_profile($u['id']);

if (!$profile) {

    http_response_code(403);

    echo 'Customer account not found.';

    exit;

}



$errors = [];



if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_verify();



    $address = trim((string) ($_POST['address'] ?? ''));

    $phone = trim((string) ($_POST['phone'] ?? ''));

    $description = trim((string) ($_POST['description'] ?? ''));

    $preferredDate = trim((string) ($_POST['preferred_date'] ?? ''));



    if ($address === '' || $phone === '') {

        $errors[] = 'Address and phone are required.';

    }

    if ($preferredDate === '') {

        $errors[] = 'Select your preferred date and time.';

    } else {

        $scheduledAt = parse_datetime_local($preferredDate);

        if ($scheduledAt === null) {

            $errors[] = 'Enter a valid preferred date and time.';

        } elseif (substr($preferredDate, 0, 10) < date('Y-m-d')) {

            $errors[] = 'Preferred date cannot be in the past.';

        }

    }

    if ($description === '') {

        $errors[] = 'Please describe the problem for your repair request.';

    }



    if (!$errors) {

        $stmt = $pdo->prepare(

            'INSERT INTO jobs (customer_name, address, phone, service_type, order_type, service_plan, description, priority, status, scheduled_at, created_by, customer_id)

             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'

        );

        $stmt->execute([

            $profile['full_name'],

            $address,

            $phone,

            'Repair',

            'repair',

            null,

            $description,

            'residential',

            'pending',

            $scheduledAt,

            $u['id'],

            $u['id'],

        ]);

        flash_set('ok', 'Repair request submitted. We will assign a technician soon.');

        header('Location: ' . url('customer/dashboard.php'));

        exit;

    }

} else {

    $_POST['address'] = $profile['address'] ?? '';

    $_POST['phone'] = $profile['phone'] ?? '';

}



$pageTitle = 'Request repair';

$navSection = 'customer';

$active = 'request';

require dirname(__DIR__) . '/includes/header.php';

?>

<h1>Request repair</h1>

<p class="page-intro">For new fiber installation, visit our <a href="<?= e(url('index.php')) ?>">plans page</a> and contact us by phone or Facebook. This form is for repair requests on active accounts only.</p>

<?php foreach ($errors as $err): ?>

    <div class="alert alert-error"><?= e($err) ?></div>

<?php endforeach; ?>

<div class="card">

    <form method="post" action="">

        <?= csrf_field() ?>

        <div class="form-group">

            <label for="phone">Contact phone</label>

            <input type="text" id="phone" name="phone" required value="<?= e($_POST['phone'] ?? '') ?>">

        </div>

        <div class="form-group">

            <label for="address">Service address</label>

            <input type="text" id="address" name="address" required value="<?= e($_POST['address'] ?? '') ?>">

        </div>

        <div class="form-group">

            <label for="preferred_date">Preferred repair date & time</label>

            <input type="datetime-local" id="preferred_date" name="preferred_date" required

                   min="<?= e(date('Y-m-d\TH:i')) ?>"

                   value="<?= e($_POST['preferred_date'] ?? '') ?>">

            <p class="form-hint">Pick a date from the calendar and set your preferred time.</p>

        </div>

        <div class="form-group">

            <label for="description">Describe the problem</label>

            <textarea id="description" name="description" rows="6" required

                      placeholder="e.g. No internet since yesterday, red LOS light on modem…"><?= e($_POST['description'] ?? '') ?></textarea>

        </div>

        <div class="form-actions">

            <button type="submit" class="btn btn-primary">Submit repair request</button>

            <a class="btn btn-ghost" href="<?= e(url('customer/dashboard.php')) ?>">Cancel</a>

        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>

