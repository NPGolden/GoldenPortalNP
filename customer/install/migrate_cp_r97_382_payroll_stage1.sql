-- GAS-CP-R97-382 — Payroll, stage 1: roles of the accountants, payroll record of the employee, periods with the locked sheet of changes
-- (specification GAS-CP-PAY-SPEC-001 R1). Nothing is calculated and nothing is sent to any State system in this stage.
CREATE TABLE IF NOT EXISTS pyr_periods (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ym CHAR(7) NOT NULL,                              -- month the period belongs to, YYYY-MM
  kind VARCHAR(8) NOT NULL DEFAULT 'month',         -- month | xmas | easter | leave | corr
  seq TINYINT UNSIGNED NOT NULL DEFAULT 1,          -- corrective runs of the same month: 1, 2, 3 …
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'open',       -- open | locked | checked | received
  people INT NOT NULL DEFAULT 0,
  open_points VARCHAR(300) NULL,                    -- counts of what was still open at the moment of the lock (JSON)
  sha256 CHAR(64) NULL,                             -- of the locked sheet
  note VARCHAR(300) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_by INT UNSIGNED NULL,
  locked_at DATETIME NULL,
  checked_by INT UNSIGNED NULL,
  checked_at DATETIME NULL,
  check_note VARCHAR(300) NULL,
  received_by INT UNSIGNED NULL,
  received_at DATETIME NULL,
  returned_by INT UNSIGNED NULL,
  returned_at DATETIME NULL,
  return_note VARCHAR(300) NULL,
  UNIQUE KEY ux_pyr_period (ym, kind, seq),
  KEY ix_pyr_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pyr_lines (
  period_id INT UNSIGNED NOT NULL,
  person_id INT UNSIGNED NOT NULL,
  data_enc MEDIUMTEXT NOT NULL,                     -- the line of the person, encrypted (libsodium secretbox)
  PRIMARY KEY (period_id, person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pyr_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  period_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  kind VARCHAR(12) NOT NULL,                        -- open | lock | check | return | receive | view | download | record | role | delete
  note VARCHAR(300) NULL,
  ip VARCHAR(45) NULL,
  KEY ix_pyrl_at (at),
  KEY ix_pyrl_period (period_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS pyr_roles (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  kind VARCHAR(4) NOT NULL DEFAULT 'int',           -- int = internal accountant (the external accountant is a staff role with the scope payx)
  set_by INT UNSIGNED NULL,
  set_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE hr_people ADD COLUMN IF NOT EXISTS pay_kind VARCHAR(6) NULL;      -- salary | wage
ALTER TABLE hr_people ADD COLUMN IF NOT EXISTS pay_kpk VARCHAR(6) NULL;       -- insurance package of the declaration to the social security fund
ALTER TABLE hr_people ADD COLUMN IF NOT EXISTS pay_eid VARCHAR(6) NULL;       -- speciality code of the declaration
ALTER TABLE hr_people ADD COLUMN IF NOT EXISTS pay_cba VARCHAR(120) NULL;     -- collective agreement applied
ALTER TABLE hr_people ADD COLUMN IF NOT EXISTS pay_grade VARCHAR(40) NULL;    -- grade within the agreement
ALTER TABLE hr_people ADD COLUMN IF NOT EXISTS pay_run TINYINT(1) NOT NULL DEFAULT 1;   -- 0 = not part of the payroll run
INSERT IGNORE INTO staff_roles (name, sort_order, scope) VALUES ('External Accountant', 95, 'payx');
-- lists the payroll fields are chosen from; an entry counts as confirmed once the external accountant has confirmed it
CREATE TABLE IF NOT EXISTS pyr_lists (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(6) NOT NULL,                         -- cba | grade | eid | kpk | apd | fmy | earn
  code VARCHAR(12) NOT NULL,
  label VARCHAR(200) NOT NULL,
  parent VARCHAR(12) NOT NULL DEFAULT '',           -- grade: code of its agreement · kpk: speciality code it belongs to
  apd VARCHAR(4) NULL,                              -- earn: type of earnings of the declaration to the social security fund
  fmy VARCHAR(3) NULL,                              -- earn: kind of earnings of the withholding-tax declaration
  soc TINYINT NULL,                                 -- earn: subject to contributions (NULL = not decided yet)
  tax TINYINT NULL,                                 -- earn: subject to withholding tax (NULL = not decided yet)
  valid_from DATE NULL,
  valid_to DATE NULL,
  source VARCHAR(200) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  confirmed_by INT UNSIGNED NULL,
  confirmed_at DATETIME NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY ux_pyr_list (kind, code, parent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- official codes found on 10/12/2026 in the published instructions; all wait for the confirmation of the external accountant
INSERT IGNORE INTO pyr_lists (kind, code, label, source) VALUES
  ('apd', '001', 'ΤΑΚΤΙΚΕΣ ΑΠΟΔΟΧΕΣ', 'e-ΕΦΚΑ — Οδηγίες υποβολής ΑΠΔ, Παράρτημα 1, Πίνακας 2'),
  ('apd', '003', 'ΔΩΡΟ ΧΡΙΣΤΟΥΓΕΝΝΩΝ', 'e-ΕΦΚΑ — Οδηγίες υποβολής ΑΠΔ, Παράρτημα 1, Πίνακας 2'),
  ('apd', '004', 'ΔΩΡΟ ΠΑΣΧΑ', 'e-ΕΦΚΑ — Οδηγίες υποβολής ΑΠΔ, Παράρτημα 1, Πίνακας 2'),
  ('apd', '005', 'ΕΠΙΔΟΜΑ ΑΔΕΙΑΣ', 'e-ΕΦΚΑ — Οδηγίες υποβολής ΑΠΔ, Παράρτημα 1, Πίνακας 2'),
  ('apd', '010', 'BONUS', 'e-ΕΦΚΑ — Οδηγίες υποβολής ΑΠΔ, Παράρτημα 1'),
  ('fmy', '1', 'Τακτικές αποδοχές', 'ΑΑΔΕ — Α.1099/2019 όπως ισχύει'),
  ('fmy', '2', 'Πρόσθετες αποδοχές (επιδόματα, υπερωρίες, μπόνους που δεν συνεντέλλονται με τις τακτικές)', 'ΑΑΔΕ — Α.1099/2019 όπως ισχύει'),
  ('fmy', '3', 'Λοιπά αποδοχών', 'ΑΑΔΕ — Α.1099/2019 όπως ισχύει');
-- the kinds of earnings the run will work with; codes and treatment are filled in and confirmed by the external accountant
INSERT IGNORE INTO pyr_lists (kind, code, label, apd, fmy) VALUES
  ('earn', 'BASIC', 'Monthly salary / daily wage', '001', '1'),
  ('earn', 'XWORK', 'Extra work', NULL, NULL),
  ('earn', 'OT', 'Lawful overtime', NULL, NULL),
  ('earn', 'NIGHT', 'Night work premium', NULL, NULL),
  ('earn', 'SUNHOL', 'Sunday and public-holiday premium', NULL, NULL),
  ('earn', 'XMAS', 'Christmas bonus', '003', NULL),
  ('earn', 'EASTER', 'Easter bonus', '004', NULL),
  ('earn', 'LEAVEALW', 'Leave allowance', '005', NULL),
  ('earn', 'LEAVEPAY', 'Pay of leave', NULL, NULL),
  ('earn', 'SICK', 'Sickness — part paid by the employer', NULL, NULL),
  ('earn', 'BONUS', 'Bonus', '010', NULL),
  ('earn', 'KIND', 'Benefit in kind', NULL, NULL),
  ('earn', 'AWAY', 'Away-from-base allowance', NULL, NULL),
  ('earn', 'UNUSED', 'Pay in lieu of leave not taken', NULL, NULL),
  ('earn', 'SEVER', 'Severance indemnity', NULL, NULL);
