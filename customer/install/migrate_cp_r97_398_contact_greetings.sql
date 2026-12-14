-- GAS-CP-R97-398 — Wishes to contacts (name day, birthday): relationship owner, «no greetings», how to address the person, and the record of what was sent
ALTER TABLE contacts ADD COLUMN IF NOT EXISTS owner_id INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS no_greet TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS greet_name VARCHAR(60) NULL, ADD COLUMN IF NOT EXISTS greet_lang VARCHAR(5) NULL, ADD COLUMN IF NOT EXISTS greet_tone VARCHAR(10) NULL;
CREATE TABLE IF NOT EXISTS ct_greetings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contact_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  yr SMALLINT UNSIGNED NOT NULL,
  lang VARCHAR(5) NULL,
  tone VARCHAR(10) NULL,
  subject VARCHAR(200) NULL,
  mailbox VARCHAR(190) NULL,
  from_user_id INT UNSIGNED NULL,
  from_name VARCHAR(120) NULL,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120) NULL,
  sent_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ct_greet (contact_id, kind, yr),
  KEY ix_ct_greet_sent (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
