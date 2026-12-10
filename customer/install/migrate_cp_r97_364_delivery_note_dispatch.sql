-- GAS-CP-R97-364 — Delivery notes: ready in the warehouse / shipped, vehicle plate; existing notes count as shipped
ALTER TABLE inv_delivery_notes ADD COLUMN IF NOT EXISTS ship ENUM('ready','shipped') NOT NULL DEFAULT 'shipped';
ALTER TABLE inv_delivery_notes ADD COLUMN IF NOT EXISTS vehicle_plate VARCHAR(40) NULL;
ALTER TABLE inv_delivery_notes ADD COLUMN IF NOT EXISTS shipped_at DATETIME NULL;
ALTER TABLE inv_delivery_notes ADD COLUMN IF NOT EXISTS shipped_name VARCHAR(120) NULL;
ALTER TABLE inv_delivery_notes ADD INDEX IF NOT EXISTS ix_dn_ship (ship, status);
