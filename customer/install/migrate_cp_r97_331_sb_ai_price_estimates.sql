-- GAS-CP-R97-331 — Budget pricing requests: price estimates by the assistant (web research) for the part lines.
-- An estimate is a proposal beside the line; procurement decides whether to use it. One row per part line (the latest estimate).
CREATE TABLE IF NOT EXISTS sb_part_est (
  part_id INT UNSIGNED NOT NULL PRIMARY KEY,
  budget_id INT UNSIGNED NOT NULL,
  unit_price DECIMAL(14,4) NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'EUR',
  lead_weeks DECIMAL(5,1) NULL,
  seller VARCHAR(120) NULL,
  url VARCHAR(500) NULL,
  basis VARCHAR(10) NOT NULL DEFAULT 'estimate',
  confidence TINYINT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(300) NULL,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_budget (budget_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- The assistant is switched on per page (Settings › Assistant): add the pricing form where a list of pages is already set.
UPDATE cp_settings SET v = CONCAT(v, ',system_budget_proc') WHERE k = 'ai_pages' AND v <> '' AND v NOT LIKE '%system_budget_proc%';
