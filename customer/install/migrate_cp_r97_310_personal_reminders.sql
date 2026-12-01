-- GAS-CP-R97-310 — personal reminders: each member of staff keeps his own, up to 16 a day, each with a time and a short text (key r9al)
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS rem_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(160) NOT NULL,
  due_ts INT UNSIGNED NOT NULL,                 -- when it rings (Unix time)
  day CHAR(10) NOT NULL,                        -- the day it counts for (Europe/Athens), for the limit per day
  state ENUM('open','done') NOT NULL DEFAULT 'open',
  pushed_ts INT UNSIGNED NULL,                  -- the notification of this ring was written (cleared by a snooze)
  snoozes TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  done_at DATETIME NULL,
  INDEX ix_rem_user (user_id, state, due_ts),
  INDEX ix_rem_due (state, pushed_ts, due_ts),
  INDEX ix_rem_day (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
