-- GAS-CP-R97-359 — Transport: coordinates of the addresses of the stops, looked up once and kept
CREATE TABLE IF NOT EXISTS drv_geo (
  h CHAR(32) NOT NULL PRIMARY KEY,
  q VARCHAR(255) NOT NULL,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  ok TINYINT NOT NULL DEFAULT 0,
  at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
