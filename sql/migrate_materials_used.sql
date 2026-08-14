-- Run once if you already created the database before materials_used existed:
USE isp_job_order;
ALTER TABLE jobs ADD COLUMN materials_used TEXT NULL AFTER description;
