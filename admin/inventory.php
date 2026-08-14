<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$pdo = db();
$schemaInv = ensure_inventory_schema($pdo);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_item') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $unit = trim((string) ($_POST['unit'] ?? 'meters'));
        $qty = (float) ($_POST['quantity_in_stock'] ?? 0);
        if ($name === '') {
            $errors[] = 'Material name is required.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO inventory_items (name, unit, quantity_in_stock) VALUES (?, ?, ?)'
                );
                $stmt->execute([$name, $unit !== '' ? $unit : 'meters', max(0, $qty)]);
                flash_set('ok', 'Material added.');
                header('Location: ' . url('admin/inventory.php'));
                exit;
            } catch (Throwable $e) {
                $errors[] = 'Could not add material (name may already exist).';
            }
        }
    }

    if ($action === 'add_stock') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $qty = (float) ($_POST['add_qty'] ?? 0);
        if ($itemId <= 0 || $qty <= 0) {
            $errors[] = 'Select an item and enter quantity to add.';
        } else {
            $pdo->prepare('UPDATE inventory_items SET quantity_in_stock = quantity_in_stock + ? WHERE id = ?')
                ->execute([$qty, $itemId]);
            flash_set('ok', 'Company stock updated.');
            header('Location: ' . url('admin/inventory.php'));
            exit;
        }
    }

    if ($action === 'assign') {
        $techId = (int) ($_POST['technician_id'] ?? 0);
        $itemId = (int) ($_POST['assign_item_id'] ?? 0);
        $qty = (float) ($_POST['assign_qty'] ?? 0);
        if ($techId <= 0 || $itemId <= 0 || $qty <= 0) {
            $errors[] = 'Select technician, material, and quantity to assign.';
        } else {
            $result = assign_stock_to_technician($pdo, $techId, $itemId, $qty);
            if ($result['ok']) {
                flash_set('ok', 'Stock assigned to technician.');
                header('Location: ' . url('admin/inventory.php'));
                exit;
            }
            $errors[] = $result['error'] ?? 'Assignment failed.';
        }
    }
}

$items = $pdo->query(
    'SELECT id, name, unit, quantity_in_stock, active FROM inventory_items ORDER BY name'
)->fetchAll();
$techs = $pdo->query(
    "SELECT id, full_name FROM users WHERE role = 'technician' AND active = 1 ORDER BY full_name"
)->fetchAll();

$techStock = technician_stock_matrix($pdo);
$stockByTech = [];
foreach ($techStock as $row) {
    $tid = (int) $row['tech_id'];
    if (!isset($stockByTech[$tid])) {
        $stockByTech[$tid] = [
            'name' => $row['tech_name'],
            'items' => [],
        ];
    }
    if ((float) $row['quantity'] > 0) {
        $stockByTech[$tid]['items'][] = $row;
    }
}

$flash = flash_get('ok');
$pageTitle = 'Inventory';
$navSection = 'admin';
$active = 'inventory';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Company inventory</h1>
<?php if (!empty($schemaInv['applied'])): ?>

<?php endif; ?>
<?php if (!$schemaInv['ok'] && !empty($schemaInv['errors'])): ?>
    <div class="alert alert-error"><?= e(implode('; ', $schemaInv['errors'])) ?></div>
<?php endif; ?>
<?php if ($flash): ?>
    <div class="alert alert-success"><?= e($flash) ?></div>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="grid-2">
    <div class="card">
        <h2>Add material type</h2>
        <form method="post" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_item">
            <div class="form-group">
                <label for="name">Name</label>
                <input type="text" id="name" name="name" required placeholder="e.g. Fiber Optic Cable">
            </div>
            <div class="form-group">
                <label for="unit">Unit</label>
                <input type="text" id="unit" name="unit" value="meters" placeholder="meters, pcs, box">
            </div>
            <div class="form-group">
                <label for="quantity_in_stock">Initial company stock</label>
                <input type="number" id="quantity_in_stock" name="quantity_in_stock" min="0" step="0.01" value="0">
            </div>
            <button type="submit" class="btn btn-primary">Add material</button>
        </form>
    </div>

    <div class="card">
        <h2>Assign to technician</h2>
        <p class="page-intro"></p>
        <form method="post" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign">
            <div class="form-group">
                <label for="technician_id">Technician</label>
                <select id="technician_id" name="technician_id" required>
                    <option value="">— Select —</option>
                    <?php foreach ($techs as $t): ?>
                        <option value="<?= (int) $t['id'] ?>"><?= e($t['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="assign_item_id">Material</label>
                <select id="assign_item_id" name="assign_item_id" required>
                    <option value="">— Select —</option>
                    <?php foreach ($items as $it): ?>
                        <?php if ((int) $it['active']): ?>
                        <option value="<?= (int) $it['id'] ?>">
                            <?= e($it['name']) ?> (company: <?= e(format_quantity((float) $it['quantity_in_stock'])) ?> <?= e($it['unit']) ?>)
                        </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="assign_qty">Quantity to assign</label>
                <input type="number" id="assign_qty" name="assign_qty" min="0.01" step="0.01" required>
            </div>
            <button type="submit" class="btn btn-primary">Assign stock</button>
        </form>
    </div>
</div>

<div class="card" style="overflow-x:auto;">
    <h2>Company Stock list</h2>
    <table>
        <thead>
            <tr>
                <th>Material</th>
                <th>Unit</th>
                <th>Company stock</th>
                <th>Add stock</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><?= e($it['name']) ?></td>
                    <td><?= e($it['unit']) ?></td>
                    <td><?= e(format_quantity((float) $it['quantity_in_stock'])) ?></td>
                    <td>
                        <form method="post" action="" class="inline-stock-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="add_stock">
                            <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                            <input type="number" name="add_qty" min="0.01" step="0.01" placeholder="Qty" required style="max-width:100px;">
                            <button type="submit" class="btn btn-ghost btn-sm">Add</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="overflow-x:auto;">
    <h2>Technician remaining materials</h2>

    <?php if (!$stockByTech): ?>
        <p class="empty">No technician stock data yet. Assign materials above.</p>
    <?php else: ?>
        <?php foreach ($stockByTech as $techData): ?>
            <h3 style="margin-top:1rem;"><?= e($techData['name']) ?></h3>
            <?php if (!$techData['items']): ?>
                <p class="muted-inline">No materials in stock.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Material</th>
                            <th>Remaining</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($techData['items'] as $item): ?>
                            <tr>
                                <td><?= e($item['item_name']) ?></td>
                                <td><?= e(format_quantity((float) $item['quantity'])) ?> <?= e($item['unit']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
