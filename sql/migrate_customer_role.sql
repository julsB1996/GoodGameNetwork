-- Run in phpMyAdmin (database isp_job_order) if you already imported schema.sql earlier.
USE isp_job_order;

ALTER TABLE users
  MODIFY role ENUM('admin', 'technician', 'customer') NOT NULL DEFAULT 'technician',
  ADD COLUMN phone VARCHAR(40) NULL AFTER full_name,
  ADD COLUMN address VARCHAR(255) NULL AFTER phone;

ALTER TABLE jobs
  ADD COLUMN customer_id INT UNSIGNED NULL AFTER created_by,
  ADD CONSTRAINT fk_jobs_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE SET NULL,
  ADD INDEX idx_jobs_customer (customer_id);

-- Demo customer: customer1 / tech123 (same hash as tech1 demo account)
INSERT INTO users (username, password_hash, role, full_name, phone, address) VALUES
('customer1', '$2y$10$XqAm8dugmHHL0wYnhxMTsOd3aT0EI/hWXhMAC7brXB2JpNwQgJGpu', 'customer', 'Maria Customer', '09171234567', '123 Main St, Sample City')
ON DUPLICATE KEY UPDATE role = 'customer', phone = VALUES(phone), address = VALUES(address);
