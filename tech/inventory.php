<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('technician');

$pdo = db();
ensure_inventory_schema($pdo); // creates tables if missing
$uid = current_user()['id'];
$stock = technician_stock($pdo, $uid);

$pageTitle = 'My materials';
$navSection = 'tech';
$active = 'inventory';
require dirname(__DIR__) . '/includes/header.php';
?>
<h1>Materials I carry</h1>
<p class="page-intro"></p>
<div class="card" style="overflow-x:auto;">
    <?php if (!$stock): ?>
        <p class="empty">No materials assigned yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Material</th>
                    <th>Unit</th>
                    <th>On hand</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stock as $s): ?>
                    <tr>
                        <td><?= e($s['name']) ?></td>
                        <td><?= e($s['unit']) ?></td>
                        <td><?= e(format_quantity((float) $s['quantity'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
