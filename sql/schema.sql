-- ISP Job Ordering System — run in phpMyAdmin or: mysql -u root < schema.sql
CREATE DATABASE IF NOT EXISTS isp_job_order CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE isp_job_order;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'technician', 'customer') NOT NULL DEFAULT 'technician',
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NULL,
  phone VARCHAR(40) NULL,
  address VARCHAR(255) NULL,
  profile_photo VARCHAR(255) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_name VARCHAR(120) NOT NULL,
  address VARCHAR(255) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  service_type VARCHAR(80) NOT NULL,
  description TEXT,
  materials_used TEXT NULL COMMENT 'Parts/supplies used; entered by technician',
  cancellation_note TEXT NULL,
  cancelled_by INT UNSIGNED NULL,
  cancelled_at DATETIME NULL,
  priority ENUM('residential', 'commercial') NOT NULL DEFAULT 'residential',
  status ENUM('pending', 'assigned', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  assigned_to INT UNSIGNED NULL,
  scheduled_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_by INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL COMMENT 'Customer account that owns this ticket',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_jobs_assigned FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_jobs_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_jobs_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_jobs_status (status),
  INDEX idx_jobs_assigned (assigned_to),
  INDEX idx_jobs_customer (customer_id)
) ENGINE=InnoDB;

CREATE TABLE customer_invitations (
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
) ENGINE=InnoDB;

CREATE TABLE inventory_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  unit VARCHAR(20) NOT NULL DEFAULT 'meters',
  quantity_in_stock DECIMAL(12, 2) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_inventory_name (name)
) ENGINE=InnoDB;

CREATE TABLE technician_inventory (
  technician_id INT UNSIGNED NOT NULL,
  inventory_item_id INT UNSIGNED NOT NULL,
  quantity DECIMAL(12, 2) NOT NULL DEFAULT 0,
  PRIMARY KEY (technician_id, inventory_item_id),
  CONSTRAINT fk_ti_tech FOREIGN KEY (technician_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ti_item FOREIGN KEY (inventory_item_id) REFERENCES inventory_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE job_material_usage (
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

CREATE TABLE app_settings (
  setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Default logins (change after first login):
-- admin / admin123 , tech1 / tech123 , customer1 / tech123
INSERT INTO users (username, password_hash, role, full_name, phone, address) VALUES
('admin', '$2y$10$AmHlsTgcvdCOp.s3f6eeSO8b200Cmi12u4y0r6X67RYyo/wxy1nRi', 'admin', 'System Administrator', NULL, NULL),
('tech1', '$2y$10$XqAm8dugmHHL0wYnhxMTsOd3aT0EI/hWXhMAC7brXB2JpNwQgJGpu', 'technician', 'John Technician', NULL, NULL),
('customer1', '$2y$10$XqAm8dugmHHL0wYnhxMTsOd3aT0EI/hWXhMAC7brXB2JpNwQgJGpu', 'customer', 'Maria Customer', '09171234567', '123 Main St, Sample City');
