-- GAS-CP-R97-370 — Lots of an inventory item (a drum / reel of cable): stock per lot and warehouse, lots of every movement
ALTER TABLE inv_items ADD COLUMN IF NOT EXISTS lot_tracked TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS inv_lots (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  lot_no VARCHAR(40) NOT NULL,
  supplier_ref VARCHAR(80) NULL,
  note VARCHAR(255) NULL,
  qty_initial DECIMAL(14,3) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by INT UNSIGNED NULL,
  created_name VARCHAR(120) NULL,
  UNIQUE KEY uq_inv_lot (item_id, lot_no),
  KEY ix_inv_lot_ref (supplier_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS inv_lot_stock (
  lot_id INT UNSIGNED NOT NULL,
  warehouse_id INT UNSIGNED NOT NULL,
  qty DECIMAL(14,3) NOT NULL DEFAULT 0,
  location VARCHAR(60) NULL,
  PRIMARY KEY (lot_id, warehouse_id),
  KEY ix_inv_lot_stock_wh (warehouse_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS inv_lot_moves (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  move_id INT UNSIGNED NOT NULL DEFAULT 0,
  lot_id INT UNSIGNED NOT NULL,
  warehouse_id INT UNSIGNED NOT NULL,
  qty DECIMAL(14,3) NOT NULL,
  note VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_inv_lot_moves_move (move_id),
  KEY ix_inv_lot_moves_lot (lot_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
