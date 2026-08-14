-- User profiles + company branding. Run in phpMyAdmin (database isp_job_order).
USE isp_job_order;

ALTER TABLE users
  ADD COLUMN email VARCHAR(120) NULL AFTER full_name,
  ADD COLUMN profile_photo VARCHAR(255) NULL AFTER address;

CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
