-- GAS-CP-R97-431: papers of the vessel itself (certificate of registry, class certificate, statutory certificates …) uploaded on Vessel › Documents — not tied to a project
CREATE TABLE IF NOT EXISTS vessel_docs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  vessel_id INT UNSIGNED NOT NULL,
  kind VARCHAR(24) NOT NULL DEFAULT 'other',
  title VARCHAR(190) NOT NULL,
  doc_no VARCHAR(80) NULL,
  issued_on DATE NULL,
  expires_on DATE NULL,
  visibility VARCHAR(10) NOT NULL DEFAULT 'internal',
  note VARCHAR(255) NULL,
  stored_name VARCHAR(80) NOT NULL,
  original_name VARCHAR(190) NOT NULL,
  mime_type VARCHAR(100) NULL,
  size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NULL,
  uploaded_by INT UNSIGNED NULL,
  uploaded_name VARCHAR(120) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_vessel_docs_vessel (vessel_id, kind),
  KEY ix_vessel_docs_expires (expires_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
