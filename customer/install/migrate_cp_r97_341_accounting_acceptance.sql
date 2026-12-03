-- GAS-CP-R97-341: accounting documents sent to the customer for acceptance by e-mail (statement of account, proforma invoice, invoice, credit note).
-- acd_docs keeps the document exactly as it was sent (pdf), its state, the decision and the follow-up of Accounting; acd_log is its history.
CREATE TABLE IF NOT EXISTS acd_docs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(10) NOT NULL,
  ref_id INT NULL,
  doc_no VARCHAR(80) NOT NULL,
  title VARCHAR(200) NOT NULL,
  customer_id INT NULL, customer_name VARCHAR(200) NULL, vessel VARCHAR(200) NULL, project_id INT NULL,
  amount DECIMAL(14,2) NULL, currency CHAR(3) NOT NULL DEFAULT 'EUR',
  as_of DATE NULL, params TEXT NULL,
  pdf MEDIUMBLOB NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'awaiting',
  created_by INT NULL, created_name VARCHAR(160) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME NULL, decided_name VARCHAR(160) NULL, decided_role VARCHAR(80) NULL, decided_email VARCHAR(190) NULL, decided_ip VARCHAR(45) NULL, remark TEXT NULL,
  fu_next DATE NULL, fu_note VARCHAR(500) NULL, fu_by VARCHAR(160) NULL, fu_at DATETIME NULL,
  KEY ix_acd_status (status, id), KEY ix_acd_ref (kind, ref_id), KEY ix_acd_cust (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS acd_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doc_id INT NOT NULL,
  event VARCHAR(16) NOT NULL,
  note VARCHAR(500) NULL,
  user_id INT NULL, user_name VARCHAR(160) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_acdl_doc (doc_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
