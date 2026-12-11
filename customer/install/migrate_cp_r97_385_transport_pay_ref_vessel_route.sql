-- GAS-CP-R97-385 — Transport: payment at collection, number of the supplier's offer / order, vessel as collection point or destination, route with several stops
ALTER TABLE drv_jobs
  ADD COLUMN IF NOT EXISTS pay_mode ENUM('none','paid','driver') NOT NULL DEFAULT 'none',
  ADD COLUMN IF NOT EXISTS pay_amount DECIMAL(10,2) NULL,
  ADD COLUMN IF NOT EXISTS ref_no VARCHAR(60) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS from_kind ENUM('other','warehouse','vessel') NOT NULL DEFAULT 'other',
  ADD COLUMN IF NOT EXISTS from_vessel_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS to_vessel_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS chain_id INT UNSIGNED NULL;
ALTER TABLE drv_jobs ADD INDEX IF NOT EXISTS ix_drv_chain (chain_id);
