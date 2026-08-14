-- Customer subscribed internet plan (Mbps)
USE isp_job_order;

ALTER TABLE users
  ADD COLUMN service_plan INT UNSIGNED NULL AFTER monthly_due_amount;
