-- GAS-CP-R97-422: received goods of a purchase order line that the project no longer needs — taken off «Received per project», they stay in the warehouse as stock
ALTER TABLE po_lines ADD COLUMN IF NOT EXISTS qty_released DECIMAL(12,3) NOT NULL DEFAULT 0;
