<?php

declare(strict_types=1);

function schema_table_exists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function schema_column_exists(PDO $pdo, string $table, string $column): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function schema_users_role_supports_customer(PDO $pdo): bool
{
    $stmt = $pdo->query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'"
    );
    $type = (string) ($stmt->fetchColumn() ?: '');
    return stripos($type, 'customer') !== false;
}

function schema_jobs_priority_is_residential_commercial(PDO $pdo): bool
{
    $stmt = $pdo->query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jobs' AND COLUMN_NAME = 'priority'"
    );
    $type = (string) ($stmt->fetchColumn() ?: '');
    return stripos($type, 'residential') !== false;
}

/**
 * Applies missing customer-related schema (safe to run multiple times).
 *
 * @return array{ok: bool, applied: list<string>, errors: list<string>}
 */
function ensure_customer_schema(PDO $pdo): array
{
    $applied = [];
    $errors = [];

    try {
        if (!schema_column_exists($pdo, 'users', 'phone')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN phone VARCHAR(40) NULL AFTER full_name');
            $applied[] = 'users.phone';
        }
        if (!schema_column_exists($pdo, 'users', 'address')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN address VARCHAR(255) NULL AFTER phone');
            $applied[] = 'users.address';
        }
        if (!schema_users_role_supports_customer($pdo)) {
            $pdo->exec(
                "ALTER TABLE users MODIFY role ENUM('admin', 'technician', 'customer') NOT NULL DEFAULT 'technician'"
            );
            $applied[] = 'users.role (customer)';
        }
        if (!schema_column_exists($pdo, 'jobs', 'customer_id')) {
            $pdo->exec('ALTER TABLE jobs ADD COLUMN customer_id INT UNSIGNED NULL AFTER created_by');
            $applied[] = 'jobs.customer_id';
        }
        if (!schema_table_exists($pdo, 'customer_invitations')) {
            $pdo->exec(
                'CREATE TABLE customer_invitations (
                  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                  code VARCHAR(32) NOT NULL UNIQUE,
                  email VARCHAR(120) NULL,
                  created_by INT UNSIGNED NOT NULL,
                  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                  expires_at DATETIME NULL,
                  used_at DATETIME NULL,
                  used_by INT UNSIGNED NULL,
                  CONSTRAINT fk_ci_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
                  CONSTRAINT fk_ci_used_by FOREIGN KEY (used_by) REFERENCES users(id) ON DELETE SET NULL,
                  INDEX idx_ci_expires_at (expires_at),
                  INDEX idx_ci_used_at (used_at)
                ) ENGINE=InnoDB'
            );
            $applied[] = 'customer_invitations table';
        }
        if (!schema_column_exists($pdo, 'jobs', 'order_type')) {
            $pdo->exec(
                "ALTER TABLE jobs ADD COLUMN order_type ENUM('repair','installation') NOT NULL DEFAULT 'repair' AFTER service_type"
            );
            $applied[] = 'jobs.order_type';
        }
        if (!schema_column_exists($pdo, 'jobs', 'service_plan')) {
            $pdo->exec('ALTER TABLE jobs ADD COLUMN service_plan INT UNSIGNED NULL AFTER order_type');
            $applied[] = 'jobs.service_plan';
        }
        if (schema_column_exists($pdo, 'jobs', 'priority') && !schema_jobs_priority_is_residential_commercial($pdo)) {
            $pdo->exec("ALTER TABLE jobs MODIFY priority VARCHAR(20) NOT NULL DEFAULT 'residential'");
            $pdo->exec("UPDATE jobs SET priority = 'residential' WHERE priority IN ('low', 'normal')");
            $pdo->exec("UPDATE jobs SET priority = 'commercial' WHERE priority IN ('high', 'urgent')");
            $pdo->exec(
                "ALTER TABLE jobs MODIFY priority ENUM('residential', 'commercial') NOT NULL DEFAULT 'residential'"
            );
            $applied[] = 'jobs.priority (residential/commercial)';
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }

    $billing = ensure_billing_schema($pdo);
    $applied = array_merge($applied, $billing['applied']);
    if (!$billing['ok']) {
        $errors = array_merge($errors, $billing['errors']);
    }

    return [
        'ok' => $errors === [],
        'applied' => $applied,
        'errors' => $errors,
    ];
}

/**
 * @return array{ok: bool, applied: list<string>, errors: list<string>}
 */
function ensure_profile_schema(PDO $pdo): array
{
    $applied = [];
    $errors = [];

    try {
        if (!schema_column_exists($pdo, 'users', 'email')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN email VARCHAR(120) NULL AFTER full_name');
            $applied[] = 'users.email';
        }
        if (!schema_column_exists($pdo, 'users', 'profile_photo')) {
            $afterCol = schema_column_exists($pdo, 'users', 'address') ? 'address' : 'full_name';
            $pdo->exec("ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL AFTER {$afterCol}");
            $applied[] = 'users.profile_photo';
        }
        if (!schema_table_exists($pdo, 'app_settings')) {
            $pdo->exec(
                'CREATE TABLE app_settings (
                  setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
                  setting_value VARCHAR(255) NOT NULL,
                  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB'
            );
            $applied[] = 'app_settings table';
        }
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }

    return [
        'ok' => $errors === [],
        'applied' => $applied,
        'errors' => $errors,
    ];
}

/**
 * @return array{ok: bool, applied: list<string>, errors: list<string>}
 */
function ensure_inventory_schema(PDO $pdo): array
{
    $applied = [];
    $errors = [];

    $steps = [
        'jobs.materials_used' => function () use ($pdo) {
            if (!schema_column_exists($pdo, 'jobs', 'materials_used')) {
                $pdo->exec('ALTER TABLE jobs ADD COLUMN materials_used TEXT NULL');
            }
        },
        'jobs.cancellation_note' => function () use ($pdo) {
            if (!schema_column_exists($pdo, 'jobs', 'cancellation_note')) {
                $pdo->exec('ALTER TABLE jobs ADD COLUMN cancellation_note TEXT NULL');
            }
        },
        'jobs.cancelled_by' => function () use ($pdo) {
            if (!schema_column_exists($pdo, 'jobs', 'cancelled_by')) {
                $pdo->exec('ALTER TABLE jobs ADD COLUMN cancelled_by INT UNSIGNED NULL');
            }
        },
        'jobs.cancelled_at' => function () use ($pdo) {
            if (!schema_column_exists($pdo, 'jobs', 'cancelled_at')) {
                $pdo->exec('ALTER TABLE jobs ADD COLUMN cancelled_at DATETIME NULL');
            }
        },
        'inventory_items' => function () use ($pdo) {
            if (!schema_table_exists($pdo, 'inventory_items')) {
                $pdo->exec(
                    'CREATE TABLE inventory_items (
                      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                      name VARCHAR(120) NOT NULL,
                      unit VARCHAR(20) NOT NULL DEFAULT \'meters\',
                      quantity_in_stock DECIMAL(12, 2) NOT NULL DEFAULT 0,
                      active TINYINT(1) NOT NULL DEFAULT 1,
                      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                      UNIQUE KEY uk_inventory_name (name)
                    ) ENGINE=InnoDB'
                );
            }
        },
        'technician_inventory' => function () use ($pdo) {
            if (!schema_table_exists($pdo, 'technician_inventory')) {
                $pdo->exec(
                    'CREATE TABLE technician_inventory (
                      technician_id INT UNSIGNED NOT NULL,
                      inventory_item_id INT UNSIGNED NOT NULL,
                      quantity DECIMAL(12, 2) NOT NULL DEFAULT 0,
                      PRIMARY KEY (technician_id, inventory_item_id),
                      CONSTRAINT fk_ti_tech FOREIGN KEY (technician_id) REFERENCES users(id) ON DELETE CASCADE,
                      CONSTRAINT fk_ti_item FOREIGN KEY (inventory_item_id) REFERENCES inventory_items(id) ON DELETE CASCADE
                    ) ENGINE=InnoDB'
                );
            }
        },
        'job_material_usage' => function () use ($pdo) {
            if (!schema_table_exists($pdo, 'job_material_usage')) {
                $pdo->exec(
                    'CREATE TABLE job_material_usage (
                      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                      job_id INT UNSIGNED NOT NULL,
                      inventory_item_id INT UNSIGNED NOT NULL,
                      quantity_used DECIMAL(12, 2) NOT NULL,
                      recorded_by INT UNSIGNED NOT NULL,
                      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                      CONSTRAINT fk_jmu_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
                      CONSTRAINT fk_jmu_item FOREIGN KEY (inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT,
                      CONSTRAINT fk_jmu_user FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
                      INDEX idx_jmu_job (job_id)
                    ) ENGINE=InnoDB'
                );
            }
        },
    ];

    foreach ($steps as $label => $step) {
        try {
            $step();
            $applied[] = $label;
        } catch (Throwable $e) {
            $errors[] = $label . ': ' . $e->getMessage();
        }
    }

    return [
        'ok' => $errors === [],
        'applied' => $applied,
        'errors' => $errors,
    ];
}

/**
 * @return array{ok: bool, applied: list<string>, errors: list<string>}
 */
function ensure_billing_schema(PDO $pdo): array
{
    $applied = [];
    $errors = [];

    $steps = [
        'users.account_number' => function () use ($pdo) {
            if (!schema_column_exists($pdo, 'users', 'account_number')) {
                $pdo->exec('ALTER TABLE users ADD COLUMN account_number CHAR(9) NULL UNIQUE');
            }
        },
        'users.monthly_due_amount' => function () use ($pdo) {
            if (!schema_column_exists($pdo, 'users', 'monthly_due_amount')) {
                $pdo->exec('ALTER TABLE users ADD COLUMN monthly_due_amount DECIMAL(10, 2) NULL DEFAULT NULL');
            }
        },
        'users.service_plan' => function () use ($pdo) {
            if (!schema_column_exists($pdo, 'users', 'service_plan')) {
                $pdo->exec('ALTER TABLE users ADD COLUMN service_plan INT UNSIGNED NULL AFTER monthly_due_amount');
            }
        },
        'customer_bills' => function () use ($pdo) {
            if (!schema_table_exists($pdo, 'customer_bills')) {
                $pdo->exec(
                    'CREATE TABLE customer_bills (
                      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                      customer_id INT UNSIGNED NOT NULL,
                      bill_month CHAR(7) NOT NULL,
                      amount DECIMAL(10, 2) NOT NULL,
                      due_date DATE NOT NULL,
                      status ENUM(\'unpaid\', \'pending_verification\', \'paid\') NOT NULL DEFAULT \'unpaid\',
                      payment_method VARCHAR(20) NULL DEFAULT \'gcash\',
                      payment_proof VARCHAR(255) NULL,
                      payment_submitted_at DATETIME NULL,
                      paid_at DATETIME NULL,
                      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                      UNIQUE KEY uk_customer_bill_month (customer_id, bill_month),
                      CONSTRAINT fk_bills_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE,
                      INDEX idx_bills_status (status)
                    ) ENGINE=InnoDB'
                );
            }
        },
        'customer_bills.payment_fields' => function () use ($pdo) {
            if (!schema_table_exists($pdo, 'customer_bills')) {
                return;
            }
            if (!schema_column_exists($pdo, 'customer_bills', 'payment_method')) {
                $pdo->exec(
                    "ALTER TABLE customer_bills ADD COLUMN payment_method VARCHAR(20) NULL DEFAULT 'gcash' AFTER status"
                );
            }
            if (!schema_column_exists($pdo, 'customer_bills', 'payment_proof')) {
                $pdo->exec('ALTER TABLE customer_bills ADD COLUMN payment_proof VARCHAR(255) NULL AFTER payment_method');
            }
            if (!schema_column_exists($pdo, 'customer_bills', 'payment_submitted_at')) {
                $pdo->exec('ALTER TABLE customer_bills ADD COLUMN payment_submitted_at DATETIME NULL AFTER payment_proof');
            }
            $stmt = $pdo->query(
                "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_bills' AND COLUMN_NAME = 'status'"
            );
            $type = (string) ($stmt->fetchColumn() ?: '');
            if ($type !== '' && stripos($type, 'pending_verification') === false) {
                $pdo->exec(
                    "ALTER TABLE customer_bills MODIFY status ENUM('unpaid', 'pending_verification', 'paid') NOT NULL DEFAULT 'unpaid'"
                );
            }
        },
    ];

    foreach ($steps as $label => $step) {
        try {
            $step();
            $applied[] = $label;
        } catch (Throwable $e) {
            $errors[] = $label . ': ' . $e->getMessage();
        }
    }

    if ($errors === [] && schema_column_exists($pdo, 'users', 'account_number')) {
        try {
            $n = backfill_customer_account_numbers($pdo);
            if ($n > 0) {
                $applied[] = 'backfill account numbers (' . $n . ')';
            }
        } catch (Throwable $e) {
            $errors[] = 'backfill: ' . $e->getMessage();
        }
    }

    return [
        'ok' => $errors === [],
        'applied' => $applied,
        'errors' => $errors,
    ];
}
