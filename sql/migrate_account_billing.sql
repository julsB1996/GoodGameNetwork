-- Customer account numbers and monthly billing
USE isp_job_order;

ALTER TABLE users
  ADD COLUMN account_number CHAR(9) NULL UNIQUE,
  ADD COLUMN monthly_due_amount DECIMAL(10, 2) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS customer_bills (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  bill_month CHAR(7) NOT NULL COMMENT 'YYYY-MM',
  amount DECIMAL(10, 2) NOT NULL,
  due_date DATE NOT NULL,
  status ENUM('unpaid', 'paid') NOT NULL DEFAULT 'unpaid',
  paid_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_customer_bill_month (customer_id, bill_month),
  CONSTRAINT fk_bills_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_bills_status (status)
) ENGINE=InnoDB;
