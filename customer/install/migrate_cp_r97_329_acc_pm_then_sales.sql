-- GAS-CP-R97-329 — hours of service reports and timesheets: the PM decides what is charged, then the report passes to Sales.
-- A draft accounting report has a stage: 'pm' (charge / not charge / covered by offer) → 'sales' (rates, discounts, issue to accounting).
ALTER TABLE acc_reports ADD COLUMN IF NOT EXISTS stage VARCHAR(8) NOT NULL DEFAULT 'pm' AFTER status;
ALTER TABLE acc_reports ADD COLUMN IF NOT EXISTS pm_done_at DATETIME NULL AFTER stage;
ALTER TABLE acc_reports ADD COLUMN IF NOT EXISTS pm_done_by INT UNSIGNED NULL AFTER pm_done_at;
ALTER TABLE acc_reports ADD COLUMN IF NOT EXISTS pm_done_name VARCHAR(120) NULL AFTER pm_done_by;
ALTER TABLE acc_reports ADD COLUMN IF NOT EXISTS stage_note VARCHAR(1000) NULL AFTER pm_done_name;
-- Reports already in preparation when this release arrives stay with the people who were preparing them (Sales step), so that no work in hand is stopped.
UPDATE acc_reports SET stage = 'sales' WHERE status IN ('draft','returned') AND stage = 'pm' AND pm_done_at IS NULL AND created_at < '2026-12-02 19:00:00';
