-- Inventory, technician stock, job usage, job cancellation notes
USE isp_job_order;

-- Run each ALTER separately if some columns already exist.
ALTER TABLE jobs ADD COLUMN cancellation_note TEXT NULL AFTER materials_used;
ALTER TABLE jobs ADD COLUMN cancelled_by INT UNSIGNED NULL AFTER cancellation_note;
ALTER TABLE jobs ADD COLUMN cancelled_at DATETIME NULL AFTER cancelled_by;

CREATE TABLE IF NOT EXISTS inventory_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  unit VARCHAR(20) NOT NULL DEFAULT 'meters',
  quantity_in_stock DECIMAL(12, 2) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_inventory_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS technician_inventory (
  technician_id INT UNSIGNED NOT NULL,
  inventory_item_id INT UNSIGNED NOT NULL,
  quantity DECIMAL(12, 2) NOT NULL DEFAULT 0,
  PRIMARY KEY (technician_id, inventory_item_id),
  CONSTRAINT fk_ti_tech FOREIGN KEY (technician_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ti_item FOREIGN KEY (inventory_item_id) REFERENCES inventory_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS job_material_usage (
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
) ENGINE=InnoDB;

INSERT INTO inventory_items (name, unit, quantity_in_stock) VALUES
('Fiber Optic Cable', 'meters', 500),
('RJ45 Connector', 'pcs', 200)
ON DUPLICATE KEY UPDATE name = VALUES(name);
