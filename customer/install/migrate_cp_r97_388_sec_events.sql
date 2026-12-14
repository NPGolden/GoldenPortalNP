-- GAS-CP-R97-388 — Cyber-attack monitoring: hostile requests counted per address, kind and ten minutes
CREATE TABLE IF NOT EXISTS sec_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bucket DATETIME NOT NULL,
  ip VARCHAR(45) NOT NULL,
  kind VARCHAR(12) NOT NULL,
  n INT UNSIGNED NOT NULL DEFAULT 1,
  user_id INT UNSIGNED NULL,
  page VARCHAR(60) NOT NULL DEFAULT '',
  sample VARCHAR(160) NULL,
  ua VARCHAR(120) NULL,
  first_at DATETIME NOT NULL,
  last_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY ux_sec_ev (bucket, ip, kind),
  KEY ix_sec_ev_last (last_at),
  KEY ix_sec_ev_ip (ip, last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
