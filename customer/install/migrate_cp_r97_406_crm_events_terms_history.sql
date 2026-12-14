-- GAS-CP-R97-406 — CRM, part 4: events, agreed terms of a customer, history of people and of vessel management, suggestions put aside
CREATE TABLE IF NOT EXISTS crm_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(200) NOT NULL,
  kind VARCHAR(14) NOT NULL DEFAULT 'other',
  place VARCHAR(160) NULL,
  country VARCHAR(80) NULL,
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  owner_id INT UNSIGNED NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'planned',
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_crm_ev_dates (date_from, date_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE crm_acts ADD COLUMN event_id INT UNSIGNED NULL;
ALTER TABLE crm_acts ADD KEY ix_crm_act_event (event_id);

CREATE TABLE IF NOT EXISTS crm_terms (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'other',
  title VARCHAR(200) NOT NULL,
  value VARCHAR(120) NULL,
  details TEXT NULL,
  valid_from DATE NULL,
  valid_to DATE NULL,
  doc_ref VARCHAR(120) NULL,
  told_end DATE NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_crm_tm_company (company_id),
  KEY ix_crm_tm_to (valid_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_contact_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contact_id INT UNSIGNED NOT NULL,
  company_id INT UNSIGNED NULL,
  company_name VARCHAR(160) NOT NULL DEFAULT '',
  position VARCHAR(120) NOT NULL DEFAULT '',
  date_from DATE NULL,
  date_to DATE NULL,
  note VARCHAR(255) NULL,
  source VARCHAR(8) NOT NULL DEFAULT 'auto',
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_crm_ch_contact (contact_id),
  KEY ix_crm_ch_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_vessel_roles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  vessel_id INT UNSIGNED NOT NULL,
  company_id INT UNSIGNED NOT NULL,
  company_name VARCHAR(160) NOT NULL DEFAULT '',
  role VARCHAR(20) NOT NULL,
  date_from DATE NULL,
  date_to DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_crm_vr_vessel (vessel_id),
  KEY ix_crm_vr_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_idea_dismiss (
  kind VARCHAR(12) NOT NULL,
  ref_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  until DATE NOT NULL,
  PRIMARY KEY (kind, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
