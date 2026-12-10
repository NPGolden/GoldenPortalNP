-- GAS-CP-R97-379 — ERGANI console: queue of digital work card events, log of calls, people and branch numbers
CREATE TABLE IF NOT EXISTS erg_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entry_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  kind TINYINT NOT NULL DEFAULT 0,
  ref_day DATE NOT NULL,
  at_local DATETIME NOT NULL,
  tz_min SMALLINT NOT NULL DEFAULT 0,
  branch VARCHAR(6) NOT NULL DEFAULT '0',
  status VARCHAR(8) NOT NULL DEFAULT 'wait',
  reason VARCHAR(3) NULL,
  late TINYINT NOT NULL DEFAULT 0,
  tries SMALLINT NOT NULL DEFAULT 0,
  next_try DATETIME NULL,
  env VARCHAR(5) NULL,
  protocol VARCHAR(60) NULL,
  erg_id VARCHAR(40) NULL,
  submitted_at DATETIME NULL,
  err VARCHAR(300) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY ux_erg_entry (entry_id),
  KEY ix_erg_status (status, next_try),
  KEY ix_erg_day (ref_day, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erg_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  kind VARCHAR(16) NOT NULL,
  env VARCHAR(5) NULL,
  http SMALLINT NOT NULL DEFAULT 0,
  ms INT NOT NULL DEFAULT 0,
  ok TINYINT NOT NULL DEFAULT 0,
  event_id INT UNSIGNED NULL,
  by_user INT UNSIGNED NULL,
  msg VARCHAR(300) NULL,
  KEY ix_ergl_at (at),
  KEY ix_ergl_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erg_people (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  send TINYINT NOT NULL DEFAULT 0,
  last_name VARCHAR(80) NULL,
  first_name VARCHAR(80) NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE io_sites ADD COLUMN IF NOT EXISTS erg_branch VARCHAR(6) NULL;
