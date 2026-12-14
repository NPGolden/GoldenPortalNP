-- GAS-CP-R97-405 — CRM, part 3: satisfaction questionnaires answered by a personal link (only the SHA-256 of the link is kept);
-- the questions are kept in a table and changed on the page; every answer is stored with the text of its question as it was asked
CREATE TABLE IF NOT EXISTS crm_surveys (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash CHAR(64) NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'general',
  fsr_id INT UNSIGNED NULL,
  project_id INT UNSIGNED NULL,
  company_id INT UNSIGNED NULL,
  vessel_id INT UNSIGNED NULL,
  contact_id INT UNSIGNED NULL,
  to_name VARCHAR(120) NOT NULL,
  to_email VARCHAR(190) NOT NULL,
  lang CHAR(2) NOT NULL DEFAULT 'en',
  subject VARCHAR(200) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  mailed_at DATETIME NULL,
  mailed_how VARCHAR(10) NULL,
  expires_at DATETIME NOT NULL,
  answered_at DATETIME NULL,
  score DECIMAL(4,2) NULL,
  nps TINYINT UNSIGNED NULL,
  low TINYINT(1) NOT NULL DEFAULT 0,
  comment TEXT NULL,
  contact_me TINYINT(1) NOT NULL DEFAULT 0,
  ip VARCHAR(45) NULL,
  reviewed_at DATETIME NULL,
  reviewed_by INT UNSIGNED NULL,
  review_note VARCHAR(600) NULL,
  complaint_id INT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_crm_sv_token (token_hash),
  KEY ix_crm_sv_company (company_id),
  KEY ix_crm_sv_email (to_email),
  KEY ix_crm_sv_answered (answered_at),
  KEY ix_crm_sv_fsr (fsr_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_survey_questions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  qtype VARCHAR(10) NOT NULL DEFAULT 'rate5',
  scope VARCHAR(10) NOT NULL DEFAULT 'all',
  text_en VARCHAR(300) NOT NULL,
  text_el VARCHAR(300) NULL,
  text_it VARCHAR(300) NULL,
  sort SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  alert TINYINT(1) NOT NULL DEFAULT 1,
  updated_by INT UNSIGNED NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_crm_svq_sort (active, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_survey_answers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  survey_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  qtype VARCHAR(10) NOT NULL,
  label VARCHAR(300) NOT NULL,
  val_num TINYINT UNSIGNED NULL,
  val_text TEXT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_crm_sva (survey_id, question_id),
  KEY ix_crm_sva_q (question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
