-- Job priority: Residential vs Commercial (Priority)
USE isp_job_order;

ALTER TABLE jobs MODIFY priority VARCHAR(20) NOT NULL DEFAULT 'residential';
UPDATE jobs SET priority = 'residential' WHERE priority IN ('low', 'normal');
UPDATE jobs SET priority = 'commercial' WHERE priority IN ('high', 'urgent');
ALTER TABLE jobs MODIFY priority ENUM('residential', 'commercial') NOT NULL DEFAULT 'residential';
