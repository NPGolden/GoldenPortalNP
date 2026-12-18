-- GAS-CP-R97-439: daily timesheet check — the working days for which a person of the checked disciplines had no submitted timesheet when the portal looked
CREATE TABLE IF NOT EXISTS ts_daily_miss (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  told_n SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  told_at DATETIME NULL,
  filled_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY ux_ts_daily_miss (user_id, day),
  KEY ix_ts_daily_miss_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
