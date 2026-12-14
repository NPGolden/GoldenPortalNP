-- GAS-CP-R97-392 — Remote work by the hour, list of telework for ERGANI, home position of a person for In / Out
INSERT IGNORE INTO hr_leave_types (code, name, name_el, name_it, kind, counts, needs_reason, builtin, sort_order, is_active, unit, hr_only, needs_doc, paid, consumes_annual) VALUES ('RWH', 'Remote work (hours)', 'Τηλεργασία (ώρες)', 'Lavoro da remoto (ore)', 'remote', 0, 0, 1, 96, 1, 'hour', 0, 0, 1, 0);
CREATE TABLE IF NOT EXISTS io_home (
  user_id INT UNSIGNED NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  entry_id INT UNSIGNED NULL,
  set_by INT UNSIGNED NULL,
  set_name VARCHAR(120) NULL,
  set_at DATETIME NOT NULL,
  PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS erg_telework (
  user_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  declared_at DATETIME NOT NULL,
  declared_by INT UNSIGNED NULL,
  declared_name VARCHAR(120) NULL,
  PRIMARY KEY (user_id, day),
  KEY ix_erg_tw_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
