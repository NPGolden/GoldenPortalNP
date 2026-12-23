-- GAS-CP-R97-448: requisition line — a price typed by Procurement on an inventory line stays, instead of being replaced by the pricing rule
ALTER TABLE pr_lines ADD COLUMN IF NOT EXISTS price_fixed TINYINT(1) NOT NULL DEFAULT 0;
