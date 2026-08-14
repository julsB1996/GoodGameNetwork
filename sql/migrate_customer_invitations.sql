-- Customer invitation codes
-- Run in phpMyAdmin (database isp_job_order).

USE isp_job_order;

CREATE TABLE IF NOT EXISTS customer_invitations (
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

