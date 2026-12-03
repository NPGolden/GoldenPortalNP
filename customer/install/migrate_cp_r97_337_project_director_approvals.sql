-- GAS-CP-R97-337: approvals pass first through the Project Director, then the manager, then HR.
-- Staff role «Project Director» (settings taken from the Project Manager role when there is one). Nobody is given the role here.
INSERT INTO staff_roles (name, sort_order, is_active, see_financials, can_offer, scope)
SELECT 'Project Director', c.sort_order, 1, c.see_financials, c.can_offer, c.scope FROM (SELECT sort_order, see_financials, can_offer, scope FROM staff_roles WHERE LOWER(TRIM(name)) IN ('project manager', 'pm') ORDER BY id LIMIT 1) c
WHERE NOT EXISTS (SELECT 1 FROM (SELECT id FROM staff_roles WHERE LOWER(TRIM(name)) = 'project director') x);
INSERT INTO staff_roles (name, sort_order, is_active, see_financials, can_offer, scope)
SELECT 'Project Director', 3, 1, 0, 0, 'full' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM (SELECT id FROM staff_roles WHERE LOWER(TRIM(name)) = 'project director') x);
-- leave requests: the step of the Project Director
ALTER TABLE hr_requests ADD COLUMN pd_user_id INT NULL, ADD COLUMN pd_at DATETIME NULL, ADD COLUMN pd_note VARCHAR(300) NULL;
-- timesheets: NULL = no such step, 0 = waiting for the Project Director, 1 = accepted by the Project Director
ALTER TABLE timesheets ADD COLUMN pd_state TINYINT NULL, ADD COLUMN pd_by INT NULL, ADD COLUMN pd_name VARCHAR(160) NULL, ADD COLUMN pd_at DATETIME NULL, ADD COLUMN pd_note VARCHAR(300) NULL;
-- overtime of In / Out: the agreement of the Project Director before the manager accepts
CREATE TABLE IF NOT EXISTS io_overtime_pd (
  user_id INT NOT NULL, day DATE NOT NULL,
  pd_by INT NOT NULL, pd_name VARCHAR(160) NULL, pd_at DATETIME NOT NULL, note VARCHAR(300) NULL,
  PRIMARY KEY (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
