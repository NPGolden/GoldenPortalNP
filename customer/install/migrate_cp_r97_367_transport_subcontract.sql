-- GAS-CP-R97-367 — Transport for a subcontract line of a production order
ALTER TABLE drv_jobs MODIFY COLUMN src ENUM('po','dn','sub','other') NOT NULL DEFAULT 'other';
ALTER TABLE drv_jobs ADD COLUMN IF NOT EXISTS ps_id INT UNSIGNED NULL;
ALTER TABLE drv_jobs ADD INDEX IF NOT EXISTS ix_drv_ps (ps_id);
