-- GAS-CP-R97-428: delivery note to a supplier — why the goods go: return, modification or repair (the last two come back)
ALTER TABLE inv_delivery_notes ADD COLUMN IF NOT EXISTS sup_purpose VARCHAR(10) NULL;
