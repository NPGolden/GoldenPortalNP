-- GAS-CP-R97-451: identification of the vessel — confirmation by the customer / captain through the personal e-mail link, or by hand by the staff.
-- vid_docs keeps the identification exactly as it was sent (values and pdf), its state and the answer; vid_log is the history per vessel.
CREATE TABLE IF NOT EXISTS vid_docs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vessel_id INT NOT NULL,
  doc_no VARCHAR(80) NOT NULL,
  vessel VARCHAR(200) NOT NULL,
  imo VARCHAR(16) NULL, class_society VARCHAR(80) NULL, flag VARCHAR(80) NULL, year_built SMALLINT UNSIGNED NULL, yard VARCHAR(120) NULL,
  sig CHAR(40) NOT NULL,
  customer_id INT NULL, customer_name VARCHAR(200) NULL,
  lang CHAR(2) NOT NULL DEFAULT 'en',
  pdf MEDIUMBLOB NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'awaiting',
  created_by INT NULL, created_name VARCHAR(160) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME NULL, decided_name VARCHAR(160) NULL, decided_role VARCHAR(80) NULL, decided_email VARCHAR(190) NULL, decided_ip VARCHAR(45) NULL, remark TEXT NULL,
  KEY ix_vid_vessel (vessel_id, id), KEY ix_vid_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS vid_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vessel_id INT NOT NULL,
  doc_id INT NULL,
  event VARCHAR(16) NOT NULL,
  note VARCHAR(500) NULL,
  user_id INT NULL, user_name VARCHAR(160) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_vidl_vessel (vessel_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE vessels
  ADD COLUMN IF NOT EXISTS id_conf_how VARCHAR(8) NULL,
  ADD COLUMN IF NOT EXISTS id_conf_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS id_conf_by VARCHAR(250) NULL,
  ADD COLUMN IF NOT EXISTS id_conf_sig CHAR(40) NULL;
