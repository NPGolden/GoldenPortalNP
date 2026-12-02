-- GAS-CP-R97-321 — HR: onboarding / leaving checklist across departments (HR, IT, CEO, Warehouse, QHSE, head of department, employee).
CREATE TABLE IF NOT EXISTS hr_ob_tpl (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(4) NOT NULL DEFAULT 'on',            -- on = onboarding · off = leaving
  discipline_id INT UNSIGNED NOT NULL DEFAULT 0,    -- 0 = everybody
  dept VARCHAR(8) NOT NULL,                         -- hr · it · ceo · wh · qhse · head · emp
  title VARCHAR(200) NOT NULL,
  due_days SMALLINT NOT NULL DEFAULT 0,             -- days from the first day (leaving: from the last day); negative = before
  auto_key VARCHAR(24) NULL,                        -- the portal ticks the line itself when it can read the result
  for_ext TINYINT(1) NOT NULL DEFAULT 0,            -- the line also applies to external collaborators
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  KEY ix_hr_ob_tpl (kind, discipline_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_ob_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  person_id INT UNSIGNED NOT NULL,
  kind VARCHAR(4) NOT NULL DEFAULT 'on',
  discipline_id INT UNSIGNED NOT NULL DEFAULT 0,
  first_day DATE NOT NULL,
  is_ext TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'open',       -- open · done · cancelled
  source VARCHAR(8) NOT NULL DEFAULT 'hr',          -- hr · offer · end
  started_by INT UNSIGNED NULL,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME NULL,
  KEY ix_hr_ob_run_person (person_id, kind, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_ob_lines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  dept VARCHAR(8) NOT NULL,
  title VARCHAR(200) NOT NULL,
  due_date DATE NULL,
  auto_key VARCHAR(24) NULL,
  status VARCHAR(6) NOT NULL DEFAULT 'todo',        -- todo · done · na
  done_by INT UNSIGNED NULL,
  done_at DATETIME NULL,
  done_auto TINYINT(1) NOT NULL DEFAULT 0,          -- ticked by the portal from its own data
  by_hr TINYINT(1) NOT NULL DEFAULT 0,              -- ticked by HR on behalf of the department
  done_note VARCHAR(300) NULL,
  reminded_at DATETIME NULL,
  sort_order INT NOT NULL DEFAULT 0,
  KEY ix_hr_ob_line_run (run_id), KEY ix_hr_ob_line_open (status, dept, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE hr_people ADD COLUMN IF NOT EXISTS size_top VARCHAR(12) NULL, ADD COLUMN IF NOT EXISTS size_trousers VARCHAR(12) NULL, ADD COLUMN IF NOT EXISTS size_shoes VARCHAR(12) NULL;
INSERT INTO hr_ob_tpl (kind, discipline_id, dept, title, due_days, auto_key, for_ext, sort_order)
SELECT * FROM (
  SELECT 'on' k, 0 d, 'hr' p, 'Contract signed and filed on the card' t, -1 dd, NULL a, 1 x, 10 s UNION ALL
  SELECT 'on', 0, 'hr', 'Hiring declared to ERGANI', -1, NULL, 0, 20 UNION ALL
  SELECT 'on', 0, 'hr', 'Employment opened on the card', 0, 'employment', 0, 30 UNION ALL
  SELECT 'on', 0, 'hr', 'Job description assigned', -1, 'jd_assigned', 0, 40 UNION ALL
  SELECT 'on', 0, 'hr', 'Introductory training planned', 5, 'training', 0, 50 UNION ALL
  SELECT 'on', 0, 'hr', 'Buddy named and My first weeks started', 0, 'weeks', 0, 60 UNION ALL
  SELECT 'on', 0, 'it', 'Company e-mail account created', -3, NULL, 1, 110 UNION ALL
  SELECT 'on', 0, 'it', 'Laptop and phone prepared and entered as equipment', -2, 'eq_it', 0, 120 UNION ALL
  SELECT 'on', 0, 'it', 'Access to shared folders and applications', 0, NULL, 1, 130 UNION ALL
  SELECT 'on', 0, 'ceo', 'Portal account opened with role and discipline, linked to the card', -2, 'account', 1, 210 UNION ALL
  SELECT 'on', 0, 'ceo', 'Special rights approved (purchasing, warehouse, planning)', 5, NULL, 0, 220 UNION ALL
  SELECT 'on', 0, 'wh', 'Clothing package prepared in the sizes of the person', -2, 'eq_clothes', 0, 310 UNION ALL
  SELECT 'on', 0, 'wh', 'Tools package of the discipline handed out', 0, 'eq_tools', 0, 320 UNION ALL
  SELECT 'on', 0, 'qhse', 'Protection equipment package handed out', 0, 'eq_ppe', 1, 410 UNION ALL
  SELECT 'on', 0, 'qhse', 'Safety induction given', 0, NULL, 1, 420 UNION ALL
  SELECT 'on', 0, 'qhse', 'Certificates of the person checked and recorded', 5, NULL, 1, 430 UNION ALL
  SELECT 'on', 0, 'head', 'First-week plan and entry on the planning', -1, 'planning', 1, 510 UNION ALL
  SELECT 'on', 0, 'head', 'Introduction to the team and the projects', 5, NULL, 1, 520 UNION ALL
  SELECT 'on', 0, 'emp', 'Job description confirmed', 5, 'jd_ack', 0, 610 UNION ALL
  SELECT 'on', 0, 'emp', 'Equipment lists accepted', 5, 'eq_accept', 0, 620 UNION ALL
  SELECT 'on', 0, 'emp', 'App installed and sign-in protected', 5, NULL, 1, 630 UNION ALL
  SELECT 'off', 0, 'hr', 'End of employment recorded on the card', 0, 'end', 0, 10 UNION ALL
  SELECT 'off', 0, 'hr', 'Leaving declared to ERGANI', 0, NULL, 0, 20 UNION ALL
  SELECT 'off', 0, 'hr', 'Leave balance and final documents settled', 0, NULL, 0, 30 UNION ALL
  SELECT 'off', 0, 'head', 'Work handed over to a colleague', -2, NULL, 1, 110 UNION ALL
  SELECT 'off', 0, 'it', 'Laptop and phone returned', 0, 'eq_it_back', 0, 210 UNION ALL
  SELECT 'off', 0, 'it', 'E-mail account closed or forwarded', 0, NULL, 1, 220 UNION ALL
  SELECT 'off', 0, 'wh', 'Clothing and tools returned', 0, 'eq_wh_back', 0, 310 UNION ALL
  SELECT 'off', 0, 'qhse', 'Protection equipment and instruments returned', 0, 'eq_ppe_back', 1, 410 UNION ALL
  SELECT 'off', 0, 'ceo', 'Portal account closed', 0, 'account_closed', 1, 510 UNION ALL
  SELECT 'off', 0, 'emp', 'Equipment handover completed', 0, 'eq_return', 0, 610
) z WHERE NOT EXISTS (SELECT 1 FROM hr_ob_tpl);
