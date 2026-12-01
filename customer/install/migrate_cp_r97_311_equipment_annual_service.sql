-- GAS-CP-R97-311 — equipment: service agreements (annual service), their visits and the free-of-charge manhours (key r9am)
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS eq_svc_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  equipment_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  interval_months TINYINT UNSIGNED NOT NULL DEFAULT 12,
  start_date DATE NOT NULL,                       -- start of the agreement: the contract year runs from this day
  end_date DATE NULL,                             -- agreed until (empty: until cancelled)
  offer_id INT UNSIGNED NULL,                     -- the offer of the portal, when the number is found
  offer_ref VARCHAR(80) NULL,                     -- offer number as written
  price DECIMAL(12,2) NULL,                       -- price of one service
  currency CHAR(3) NOT NULL DEFAULT 'EUR',
  free_hours DECIMAL(6,1) NOT NULL DEFAULT 0,     -- free-of-charge manhours per contract year
  status ENUM('offered','active','paused','ended','declined') NOT NULL DEFAULT 'offered',
  pm_user_id INT UNSIGNED NULL,
  sales_user_id INT UNSIGNED NULL,
  scope TEXT NULL,
  notes TEXT NULL,
  told_end DATE NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX ix_esp_eq (equipment_id), INDEX ix_esp_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS eq_svc_visits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  equipment_id INT UNSIGNED NOT NULL,
  due_date DATE NOT NULL,
  planned_date DATE NULL,
  engineer_id INT UNSIGNED NULL,
  done_date DATE NULL,
  status ENUM('due','planned','done','skipped') NOT NULL DEFAULT 'due',
  offer_ref VARCHAR(80) NULL,                     -- the offer of this service, when it differs from the agreement
  amount DECIMAL(12,2) NULL,                      -- value of this service
  report_no VARCHAR(60) NULL,                     -- service report
  note VARCHAR(500) NULL,
  told_soon TINYINT(1) NOT NULL DEFAULT 0,
  told_late TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX ix_esv_plan (plan_id, status), INDEX ix_esv_due (status, due_date), INDEX ix_esv_eq (equipment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS eq_svc_hours (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  equipment_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  hours DECIMAL(5,1) NOT NULL,
  note VARCHAR(300) NULL,
  report_no VARCHAR(60) NULL,
  user_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX ix_esh_plan (plan_id, work_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
