<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
ensure_profile_schema($pdo);

$errors = [];
$logoUrl = company_logo_url();
$gcashNumber = gcash_number($pdo);
$contactPhone = company_contact_phone($pdo);
$facebookUrl = company_facebook_url($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? 'logo');

    if ($action === 'contact') {
        $phone = trim((string) ($_POST['contact_phone'] ?? ''));
        $fb = trim((string) ($_POST['facebook_url'] ?? ''));
        if ($phone === '') {
            $errors[] = 'Contact phone number is required.';
        } elseif ($fb === '' || !filter_var($fb, FILTER_VALIDATE_URL)) {
            $errors[] = 'Enter a valid Facebook page URL.';
        } else {
            app_setting_set($pdo, 'contact_phone', $phone);
            app_setting_set($pdo, 'facebook_url', $fb);
            flash_set('ok', 'Public contact details updated.');
            header('Location: ' . url('admin/settings.php'));
            exit;
        }
    }

    if ($action === 'gcash') {
        $number = trim((string) ($_POST['gcash_number'] ?? ''));
        if ($number === '') {
            $errors[] = 'GCash number is required.';
        } else {
            app_setting_set($pdo, 'gcash_number', $number);
            flash_set('ok', 'GCash number updated.');
            header('Location: ' . url('admin/settings.php'));
            exit;
        }
    }

    if ($action === 'logo') {
        $result = save_image_upload(
            $_FILES['company_logo'] ?? [],
            uploads_base_dir() . '/branding',
            'company-logo'
        );
        if (!$result['ok']) {
            $errors[] = $result['error'] ?? 'Could not upload logo.';
        } else {
            app_setting_set($pdo, 'company_logo', (string) $result['path']);
            flash_set('ok', 'Company logo updated.');
            header('Location: ' . url('admin/settings.php'));
            exit;
        }
    }
}

$flash = flash_get('ok');
$logoUrl = company_logo_url();
$gcashNumber = gcash_number($pdo);
$contactPhone = company_contact_phone($pdo);
$facebookUrl = company_facebook_url($pdo);
$pageTitle = 'Company settings';
$navSection = 'admin';
$active = 'settings';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Company settings</h1>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="card">
    <h2>Company logo</h2>
            <p class="page-intro">Upload a wide banner-style logo (recommended about 820×120px). On the home page it displays as a small strip, 28px tall.</p>
    <?php if ($logoUrl): ?>
        <div class="logo-preview-wrap">
            <img src="<?= e($logoUrl) ?>" alt="Current company logo" class="company-logo-preview">
        </div>
    <?php else: ?>
        <p class="empty">No logo uploaded yet.</p>
    <?php endif; ?>
    <form method="post" action="" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logo">
        <div class="form-group">
            <label for="company_logo">Upload logo (JPG, PNG, WebP, max 2 MB)</label>
            <input type="file" id="company_logo" name="company_logo" accept="image/jpeg,image/png,image/webp" required>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save logo</button>
            <a class="btn btn-ghost" href="<?= e(url('admin/dashboard.php')) ?>">Back to dashboard</a>
        </div>
    </form>
</div>

<div class="card">
    <h2>Public contact (landing page)</h2>
    <p class="page-intro">Shown on the home page for new installation requests via call or Facebook.</p>
    <form method="post" action="">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="contact">
        <div class="form-group">
            <label for="contact_phone">Contact / hotline number</label>
            <input type="text" id="contact_phone" name="contact_phone" required
                   placeholder="e.g. 09171234567"
                   value="<?= e($_POST['contact_phone'] ?? $contactPhone) ?>">
        </div>
        <div class="form-group">
            <label for="facebook_url">Official Facebook page URL</label>
            <input type="url" id="facebook_url" name="facebook_url" required
                   placeholder="https://www.facebook.com/YourPage"
                   value="<?= e($_POST['facebook_url'] ?? $facebookUrl) ?>">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save contact details</button>
            <a class="btn btn-ghost" href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener">Preview landing page</a>
        </div>
    </form>
</div>

<div class="card">
    <h2>GCash payments</h2>
    <p class="page-intro">Customers pay monthly bills via GCash only. Enter the number they should send payment to.</p>
    <form method="post" action="">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="gcash">
        <div class="form-group">
            <label for="gcash_number">GCash mobile number</label>
            <input type="text" id="gcash_number" name="gcash_number" required
                   placeholder="e.g. 09171234567"
                   value="<?= e($_POST['gcash_number'] ?? $gcashNumber) ?>">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save GCash number</button>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
