-- GAS-CP-R97-334: Suppliers – Notes — confidential notes of Purchasing per supplier (site sign-ins, discount agreements, special terms).
-- The notes are stored encrypted (notes_enc); the log keeps who changed what kind of thing and when, never the text.
CREATE TABLE IF NOT EXISTS sup_notes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NULL,
  name VARCHAR(200) NOT NULL,
  vat_no VARCHAR(40) NULL,
  address VARCHAR(200) NULL,
  postal_code VARCHAR(20) NULL,
  company_id INT NULL,
  notes_enc MEDIUMTEXT NULL,
  has_notes TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT NULL, created_name VARCHAR(160) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by INT NULL, updated_name VARCHAR(160) NULL, updated_at DATETIME NULL,
  UNIQUE KEY uq_supn_code (code), KEY ix_supn_name (name), KEY ix_supn_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS sup_notes_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  note_id INT NULL,
  kind VARCHAR(12) NOT NULL,
  info VARCHAR(200) NULL,
  user_id INT NULL, user_name VARCHAR(160) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_supnl_note (note_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
