<?php

declare(strict_types=1);

function format_quantity(float $qty): string
{
    return rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
}

function inventory_items_active(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, name, unit, quantity_in_stock FROM inventory_items WHERE active = 1 ORDER BY name'
    )->fetchAll();
}

function inventory_is_ready(PDO $pdo): bool
{
    return schema_table_exists($pdo, 'inventory_items')
        && schema_table_exists($pdo, 'technician_inventory')
        && schema_table_exists($pdo, 'job_material_usage');
}

function technician_stock(PDO $pdo, int $technicianId): array
{
    if (!inventory_is_ready($pdo)) {
        return [];
    }
    $stmt = $pdo->prepare(
        'SELECT i.id, i.name, i.unit, COALESCE(t.quantity, 0) AS quantity
         FROM inventory_items i
         LEFT JOIN technician_inventory t
           ON t.inventory_item_id = i.id AND t.technician_id = ?
         WHERE i.active = 1
         ORDER BY i.name'
    );
    $stmt->execute([$technicianId]);
    return $stmt->fetchAll();
}

function job_material_usage_rows(PDO $pdo, int $jobId): array
{
    if (!inventory_is_ready($pdo)) {
        return [];
    }
    $stmt = $pdo->prepare(
        'SELECT jmu.quantity_used, i.name, i.unit
         FROM job_material_usage jmu
         INNER JOIN inventory_items i ON i.id = jmu.inventory_item_id
         WHERE jmu.job_id = ?
         ORDER BY i.name'
    );
    $stmt->execute([$jobId]);
    return $stmt->fetchAll();
}

/**
 * @param array<int, array{item_id: int, qty: float}> $lines
 * @return array{ok: bool, errors: list<string>, summary: string}
 */
function apply_job_materials(PDO $pdo, int $jobId, int $technicianId, array $lines): array
{
    $errors = [];
    $normalized = [];
    foreach ($lines as $line) {
        $itemId = (int) ($line['item_id'] ?? 0);
        $qty = (float) ($line['qty'] ?? 0);
        if ($itemId <= 0 || $qty <= 0) {
            continue;
        }
        if (!isset($normalized[$itemId])) {
            $normalized[$itemId] = 0.0;
        }
        $normalized[$itemId] += $qty;
    }

    if ($normalized === []) {
        return ['ok' => false, 'errors' => ['Add at least one material with quantity used.'], 'summary' => ''];
    }

    $stockStmt = $pdo->prepare(
        'SELECT quantity FROM technician_inventory WHERE technician_id = ? AND inventory_item_id = ?'
    );
    $itemStmt = $pdo->prepare('SELECT name, unit FROM inventory_items WHERE id = ? AND active = 1');

    $summaryParts = [];
    foreach ($normalized as $itemId => $qty) {
        $itemStmt->execute([$itemId]);
        $item = $itemStmt->fetch();
        if (!$item) {
            $errors[] = 'Invalid material selected.';
            continue;
        }
        $stockStmt->execute([$technicianId, $itemId]);
        $have = (float) ($stockStmt->fetchColumn() ?: 0);
        if ($qty > $have) {
            $errors[] = 'Not enough ' . $item['name'] . ' on hand (have ' . format_quantity($have) . ' ' . $item['unit'] . ').';
        } else {
            $summaryParts[] = format_quantity($qty) . ' ' . $item['unit'] . ' ' . $item['name'];
        }
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'summary' => ''];
    }

    try {
        $pdo->beginTransaction();

        $old = $pdo->prepare('SELECT inventory_item_id, quantity_used FROM job_material_usage WHERE job_id = ?');
        $old->execute([$jobId]);
        $restore = $pdo->prepare(
            'INSERT INTO technician_inventory (technician_id, inventory_item_id, quantity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)'
        );
        foreach ($old->fetchAll() as $row) {
            $restore->execute([$technicianId, (int) $row['inventory_item_id'], (float) $row['quantity_used']]);
        }

        $pdo->prepare('DELETE FROM job_material_usage WHERE job_id = ?')->execute([$jobId]);

        $deduct = $pdo->prepare(
            'UPDATE technician_inventory SET quantity = quantity - ? WHERE technician_id = ? AND inventory_item_id = ?'
        );
        $insert = $pdo->prepare(
            'INSERT INTO job_material_usage (job_id, inventory_item_id, quantity_used, recorded_by) VALUES (?, ?, ?, ?)'
        );

        foreach ($normalized as $itemId => $qty) {
            $deduct->execute([$qty, $technicianId, $itemId]);
            $insert->execute([$jobId, $itemId, $qty, $technicianId]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'errors' => ['Could not update materials: ' . $e->getMessage()], 'summary' => ''];
    }

    return ['ok' => true, 'errors' => [], 'summary' => implode('; ', $summaryParts)];
}

function assign_stock_to_technician(PDO $pdo, int $technicianId, int $itemId, float $qty): array
{
    if ($qty <= 0) {
        return ['ok' => false, 'error' => 'Quantity must be greater than zero.'];
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT quantity_in_stock, name FROM inventory_items WHERE id = ? AND active = 1 FOR UPDATE');
        $stmt->execute([$itemId]);
        $item = $stmt->fetch();
        if (!$item) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Item not found.'];
        }
        if ((float) $item['quantity_in_stock'] < $qty) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Not enough company stock for ' . $item['name'] . '.'];
        }

        $pdo->prepare('UPDATE inventory_items SET quantity_in_stock = quantity_in_stock - ? WHERE id = ?')
            ->execute([$qty, $itemId]);

        $pdo->prepare(
            'INSERT INTO technician_inventory (technician_id, inventory_item_id, quantity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)'
        )->execute([$technicianId, $itemId, $qty]);

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
