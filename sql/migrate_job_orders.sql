-- Customer repair vs installation orders with service plan
USE isp_job_order;

ALTER TABLE jobs
  ADD COLUMN order_type ENUM('repair', 'installation') NOT NULL DEFAULT 'repair' AFTER service_type,
  ADD COLUMN service_plan INT UNSIGNED NULL AFTER order_type;
