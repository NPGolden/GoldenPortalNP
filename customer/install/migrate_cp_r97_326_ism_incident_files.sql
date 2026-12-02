-- GAS-CP-R97-326 — ISO 27001 incidents: files attached to a message of the conversation of an incident.
CREATE TABLE IF NOT EXISTS ism_inc_files (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id INT UNSIGNED NOT NULL,
  msg_id INT UNSIGNED NOT NULL,
  stored_name VARCHAR(80) NOT NULL,
  original_name VARCHAR(190) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NULL,
  uploaded_by INT UNSIGNED NULL,
  uploaded_name VARCHAR(120) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_rec (record_id, msg_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
