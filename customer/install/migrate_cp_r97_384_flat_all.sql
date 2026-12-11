-- GAS-CP-R97-384 — System Budgets: the flat labour rate prices every labour row (also rate-card rows) unless the budget says otherwise.
-- Budgets already finished, converted or cancelled keep the earlier rule (rows without a rate card only), so their figures do not move.
ALTER TABLE sb_budgets ADD COLUMN IF NOT EXISTS flat_all TINYINT NULL DEFAULT NULL;
UPDATE sb_budgets SET flat_all = 0 WHERE flat_all IS NULL AND status IN ('finished', 'converted', 'cancelled');
UPDATE sb_budgets SET flat_all = 1 WHERE flat_all IS NULL;
ALTER TABLE sb_budgets MODIFY flat_all TINYINT NOT NULL DEFAULT 1;
