-- GAS-CP-R97-404 — CRM, part 2: register of competitors; the competitor a lost offer or opportunity went to
CREATE TABLE IF NOT EXISTS crm_competitors (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(160) NOT NULL,
  country VARCHAR(80) NULL,
  website VARCHAR(190) NULL,
  strengths TEXT NULL,
  weaknesses TEXT NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY ux_crm_cmp_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE offers ADD COLUMN competitor_id INT UNSIGNED NULL;
ALTER TABLE crm_opps ADD COLUMN competitor_id INT UNSIGNED NULL;
