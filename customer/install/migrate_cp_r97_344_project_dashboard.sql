-- GAS-CP-R97-344: project dashboard — the forecast delivery date set by the project manager, and his notes on foreseen delays.
CREATE TABLE IF NOT EXISTS pj_forecast (
  project_id INT UNSIGNED NOT NULL PRIMARY KEY,
  forecast_date DATE NULL, note VARCHAR(300) NULL,
  set_by INT UNSIGNED NULL, set_name VARCHAR(160) NULL, set_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pj_delays (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL, subproject_id INT UNSIGNED NULL,
  days SMALLINT NULL, body VARCHAR(400) NOT NULL, status ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_by INT UNSIGNED NULL, created_name VARCHAR(160) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_by INT UNSIGNED NULL, closed_at DATETIME NULL,
  KEY ix_pjd_project (project_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
