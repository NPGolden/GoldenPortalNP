-- GAS-CP-R97-446: offers and parts — another code and description shown to the customer on an inventory line; parts of an approved offer sent to Procurement (requisition linked to the offer, with what is asked: RFQ or PO)
ALTER TABLE offer_lines
  ADD COLUMN IF NOT EXISTS alias_on TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS alias_code VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS alias_desc VARCHAR(400) NULL,
  ADD COLUMN IF NOT EXISTS pr_line_id INT UNSIGNED NULL;
ALTER TABLE pr_requests
  ADD COLUMN IF NOT EXISTS offer_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS wanted VARCHAR(4) NULL;
ALTER TABLE pr_requests ADD INDEX IF NOT EXISTS ix_pr_requests_offer (offer_id);
