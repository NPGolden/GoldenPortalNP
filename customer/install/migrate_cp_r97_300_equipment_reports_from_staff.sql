-- GAS-CP-R97-300 — My equipment: a person reports equipment he holds that is not registered in his name; IT (and the warehouse for tools) answer (key r9ah)
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS hr_eq_reports (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  person_id    INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  category     VARCHAR(20)  NOT NULL DEFAULT 'other',
  description  VARCHAR(200) NOT NULL,
  serial_no    VARCHAR(80)  NULL,
  asset_tag    VARCHAR(40)  NULL,
  since_on     DATE         NULL,
  note         VARCHAR(500) NULL,
  via          VARCHAR(8)   NOT NULL DEFAULT 'portal',   -- portal · app
  status       VARCHAR(10)  NOT NULL DEFAULT 'open',     -- open · done (registered) · rejected
  answer       VARCHAR(500) NULL,
  closed_by    INT UNSIGNED NULL,
  closed_name  VARCHAR(120) NULL,
  closed_at    DATETIME     NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_eqr_status (status, created_at),
  INDEX idx_eqr_person (person_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
