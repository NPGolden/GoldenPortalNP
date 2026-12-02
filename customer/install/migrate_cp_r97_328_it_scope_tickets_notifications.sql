-- GAS-CP-R97-328 — IT department scope, IT tickets, notifications only for pages a person may open.
-- Tickets get a department: '' = the service tickets of vessels (as before), 'it' = internal IT tickets of the personnel.
ALTER TABLE tickets ADD COLUMN IF NOT EXISTS dept VARCHAR(12) NOT NULL DEFAULT '' AFTER ticket_no;
ALTER TABLE tickets ADD INDEX IF NOT EXISTS ix_tickets_dept (dept, status);
-- A staff role for the IT department (scope "it"): own pages, IT & Cybersecurity and the IT tickets — nothing of Sales, Commercial, Projects or HR.
-- Nobody is given the role here; an administrator account is not limited by any role.
INSERT INTO staff_roles (name, sort_order, is_active, see_financials, can_offer, scope)
SELECT 'IT Department', 14, 1, 0, 0, 'it' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM staff_roles WHERE scope = 'it') AND NOT EXISTS (SELECT 1 FROM staff_roles WHERE name = 'IT Department');
