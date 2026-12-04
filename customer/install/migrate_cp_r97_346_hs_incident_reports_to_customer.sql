-- GAS-CP-R97-346: health and safety incidents reported to the customer by e-mail and acknowledged through the personal link.
-- hsr_docs keeps the report exactly as it was sent (pdf), its state, the answer of the customer and the follow-up; hsr_log is its history.
CREATE TABLE IF NOT EXISTS hsr_docs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  src VARCHAR(8) NOT NULL,
  src_id INT NOT NULL,
  src_code VARCHAR(40) NULL,
  stage VARCHAR(8) NOT NULL DEFAULT 'notice',
  doc_no VARCHAR(80) NOT NULL,
  title VARCHAR(200) NOT NULL,
  hs_kind VARCHAR(24) NULL,
  occurred_on DATE NULL,
  customer_id INT NULL, customer_name VARCHAR(200) NULL, vessel_id INT NULL, vessel VARCHAR(200) NULL, project_id INT NULL,
  lang CHAR(2) NOT NULL DEFAULT 'en',
  pdf MEDIUMBLOB NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'awaiting',
  created_by INT NULL, created_name VARCHAR(160) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME NULL, decided_name VARCHAR(160) NULL, decided_role VARCHAR(80) NULL, decided_email VARCHAR(190) NULL, decided_ip VARCHAR(45) NULL, remark TEXT NULL,
  fu_next DATE NULL, fu_note VARCHAR(500) NULL, fu_by VARCHAR(160) NULL, fu_at DATETIME NULL,
  KEY ix_hsr_status (status, id), KEY ix_hsr_src (src, src_id), KEY ix_hsr_cust (customer_id), KEY ix_hsr_prj (project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hsr_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doc_id INT NOT NULL,
  event VARCHAR(16) NOT NULL,
  note VARCHAR(500) NULL,
  user_id INT NULL, user_name VARCHAR(160) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_hsrl_doc (doc_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
