-- GAS-CP-R97-325 — ISO 27001 incidents: send an incident to users or to departments; the people answer within the incident.
CREATE TABLE IF NOT EXISTS ism_inc_sends (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  discipline_id INT UNSIGNED NULL,
  sent_by INT UNSIGNED NULL,
  sent_name VARCHAR(120) NOT NULL DEFAULT '',
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  UNIQUE KEY uq_rec_user (record_id, user_id),
  KEY ix_user (user_id, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS ism_inc_msgs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120) NOT NULL DEFAULT '',
  kind VARCHAR(8) NOT NULL DEFAULT 'reply',
  to_text VARCHAR(600) NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_rec (record_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Further owners of a record (the first owner stays in owner_user_id): ids between commas, e.g. ",12,31,".
ALTER TABLE ism_records ADD COLUMN IF NOT EXISTS owners VARCHAR(255) NULL AFTER owner_name;
