-- GAS-CP-R97-393 — Home position for remote work: the employee acknowledges the notice before HR stores it
CREATE TABLE IF NOT EXISTS io_home_ack (
  user_id INT UNSIGNED NOT NULL,
  entry_id INT UNSIGNED NULL,
  asked_by INT UNSIGNED NULL,
  asked_name VARCHAR(120) NULL,
  asked_at DATETIME NOT NULL,
  ack_at DATETIME NULL,
  ack_ip VARCHAR(45) NULL,
  ack_source VARCHAR(12) NULL,
  PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
