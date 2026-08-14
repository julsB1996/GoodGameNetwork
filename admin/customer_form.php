<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
ensure_customer_schema($pdo);
$errors = [];

function load_customer(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT id, username, full_name, phone, address, account_number, monthly_due_amount, service_plan
         FROM users WHERE id = ? AND role = 'customer'"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$editUser = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $postEditId = (int) ($_POST['user_id'] ?? 0);
    if ($postEditId > 0) {
        $editUser = load_customer($pdo, $postEditId);
        if (!$editUser) {
            http_response_code(404);
            echo 'Customer not found.';
            exit;
        }
    }
} else {
    $getId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($getId > 0) {
        $editUser = load_customer($pdo, $getId);
        if (!$editUser) {
            http_response_code(404);
            echo 'Customer not found.';
            exit;
        }
    }
}

$isEdit = $editUser !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    $username = trim((string) ($_POST['username'] ?? ''));
    $full_name = trim((string) ($_POST['full_name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));
    $monthlyDueRaw = trim((string) ($_POST['monthly_due_amount'] ?? ''));
    $monthlyDue = $monthlyDueRaw === '' ? null : (float) $monthlyDueRaw;
    $servicePlan = (int) ($_POST['service_plan'] ?? 0);
    $servicePlan = valid_service_plan($servicePlan) ? $servicePlan : null;
    if ($servicePlan !== null) {
        $monthlyDue = service_plan_price($servicePlan);
    }
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');

    if ($username === '' || $full_name === '' || $phone === '' || $address === '') {
        $errors[] = 'Username, name, phone, and address are required.';
    }
    if ($monthlyDue !== null && $monthlyDue < 0) {
        $errors[] = 'Monthly due cannot be negative.';
    }

    if ($isEdit) {
        if ($password !== '' || $password2 !== '') {
            if (strlen($password) < 8) {
                $errors[] = 'New password must be at least 8 characters.';
            }
            if ($password !== $password2) {
                $errors[] = 'Passwords do not match.';
            }
        }
    } else {
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $password2) {
            $errors[] = 'Passwords do not match.';
        }
    }

    $excludeId = $isEdit ? (int) $editUser['id'] : 0;
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
        $stmt->execute([$username, $excludeId]);
        if ($stmt->fetch()) {
            $errors[] = 'That username is already taken.';
        }
    }

    if (!$errors) {
        if (!$isEdit) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, password_hash, role, full_name, phone, address, monthly_due_amount, service_plan)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$username, $hash, 'customer', $full_name, $phone, $address, $monthlyDue, $servicePlan]);
            $newId = (int) $pdo->lastInsertId();
            assign_account_number($pdo, $newId);
            if ($servicePlan === null) {
                sync_customer_plan_from_installation($pdo, $newId);
            }
            if ($monthlyDue !== null && $monthlyDue > 0) {
                ensure_customer_monthly_bill($pdo, $newId);
            }
            flash_set('ok', 'Customer account created.');
        } else {
            $id = (int) $editUser['id'];
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'UPDATE users SET username = ?, full_name = ?, phone = ?, address = ?, password_hash = ?, monthly_due_amount = ?, service_plan = ?
                     WHERE id = ? AND role = ?'
                );
                $stmt->execute([$username, $full_name, $phone, $address, $hash, $monthlyDue, $servicePlan, $id, 'customer']);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users SET username = ?, full_name = ?, phone = ?, address = ?, monthly_due_amount = ?, service_plan = ?
                     WHERE id = ? AND role = ?'
                );
                $stmt->execute([$username, $full_name, $phone, $address, $monthlyDue, $servicePlan, $id, 'customer']);
            }
            if ($servicePlan === null) {
                sync_customer_plan_from_installation($pdo, $id);
            }
            if ($monthlyDue !== null && $monthlyDue > 0) {
                ensure_customer_monthly_bill($pdo, $id);
            }
            flash_set('ok', 'Customer updated.');
        }
        header('Location: ' . url('admin/customers.php'));
        exit;
    }
} elseif ($editUser && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_POST = array_merge($_POST, $editUser);
}

$pageTitle = $isEdit ? 'Edit customer' : 'Add customer';
$navSection = 'admin';
$active = 'customers';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1><?= e($pageTitle) ?></h1>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>
<div class="card">
    <form method="post" action="">
        <?= csrf_field() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="user_id" value="<?= (int) $editUser['id'] ?>">
            <?php if (!empty($editUser['account_number'])): ?>
                <div class="form-group">
                    <label>Account number</label>
                    <input type="text" readonly value="<?= e($editUser['account_number']) ?>" style="opacity:0.95;cursor:default;">
                    <p class="form-hint">9-digit account number assigned automatically.</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required value="<?= e($_POST['username'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" required value="<?= e($_POST['full_name'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="phone">Phone</label>
            <input type="text" id="phone" name="phone" required value="<?= e($_POST['phone'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="address">Default service address</label>
            <input type="text" id="address" name="address" required value="<?= e($_POST['address'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="service_plan">Internet plan</label>
            <select id="service_plan" name="service_plan">
                <option value="">— Select plan —</option>
                <?php foreach (service_plan_catalog() as $mbps => $price): ?>
                    <option value="<?= (int) $mbps ?>" <?= (string) ($_POST['service_plan'] ?? '') === (string) $mbps ? 'selected' : '' ?>>
                        <?= e(format_service_plan_with_price((int) $mbps)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="form-hint">Set the plan chosen during installation. Monthly due is filled automatically.</p>
        </div>
        <div class="form-group">
            <label for="monthly_due_amount">Monthly due (₱)</label>
            <input type="number" id="monthly_due_amount" name="monthly_due_amount" min="0" step="0.01"
                   placeholder="Auto-filled from plan"
                   value="<?= e($_POST['monthly_due_amount'] ?? '') ?>">
            <p class="form-hint">Leave blank to use plan price or sync from completed installation job.</p>
        </div>
        <?php if ($isEdit): ?>
            <div class="form-group">
                <label for="password">New password (optional)</label>
                <input type="password" id="password" name="password" minlength="8" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label for="password2">Confirm new password</label>
                <input type="password" id="password2" name="password2" minlength="8" autocomplete="new-password">
            </div>
        <?php else: ?>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label for="password2">Confirm password</label>
                <input type="password" id="password2" name="password2" required minlength="8" autocomplete="new-password">
            </div>
        <?php endif; ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save' : 'Create account' ?></button>
            <a class="btn btn-ghost" href="<?= e(url('admin/customers.php')) ?>">Cancel</a>
        </div>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
