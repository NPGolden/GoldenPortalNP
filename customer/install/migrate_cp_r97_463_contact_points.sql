-- GAS-CP-R97-463 - contacts: more than one e-mail address, mobile and land phone per contact.
-- The first of each stays on the contact itself (contacts.email / mobile / phone); the others are kept here.
-- Can be run again.
CREATE TABLE IF NOT EXISTS contact_points (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  contact_id INT UNSIGNED NOT NULL,
  kind VARCHAR(8) NOT NULL,
  value VARCHAR(190) NOT NULL,
  label VARCHAR(40) NULL,
  use_nl TINYINT(1) NOT NULL DEFAULT 0,
  use_wish TINYINT(1) NOT NULL DEFAULT 0,
  sort_no SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_ctp_contact (contact_id),
  KEY ix_ctp_value (kind, value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
