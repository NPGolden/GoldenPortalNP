-- GAS-CP-R97-407 — CRM, part 5: register of copies and erasures of personal data (holds no personal data: the number of the contact, who, when, how many rows)
CREATE TABLE IF NOT EXISTS crm_gdpr_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contact_id INT UNSIGNED NOT NULL,
  kind VARCHAR(8) NOT NULL,
  ref VARCHAR(200) NULL,
  counts TEXT NULL,
  by_id INT UNSIGNED NOT NULL DEFAULT 0,
  by_name VARCHAR(120) NOT NULL DEFAULT '',
  at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_crm_gd_contact (contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
