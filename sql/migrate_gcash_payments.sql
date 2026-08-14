-- GCash payment proof for customer bills
USE isp_job_order;

ALTER TABLE customer_bills
  MODIFY status ENUM('unpaid', 'pending_verification', 'paid') NOT NULL DEFAULT 'unpaid',
  ADD COLUMN payment_method VARCHAR(20) NULL DEFAULT 'gcash' AFTER status,
  ADD COLUMN payment_proof VARCHAR(255) NULL AFTER payment_method,
  ADD COLUMN payment_submitted_at DATETIME NULL AFTER payment_proof;
