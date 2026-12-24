-- GAS-CP-R97-453 - vessel: private or commercial use; answer and certificate of registry received with the confirmation of the identification.
-- Can be run again.
ALTER TABLE vessels
  ADD COLUMN IF NOT EXISTS use_type VARCHAR(12) NULL;
ALTER TABLE vid_docs
  ADD COLUMN IF NOT EXISTS use_type VARCHAR(12) NULL,
  ADD COLUMN IF NOT EXISTS ans_use VARCHAR(12) NULL,
  ADD COLUMN IF NOT EXISTS reg_doc_id INT UNSIGNED NULL;
