-- GAS-CP-R97-323 — staff role COO (Chief Operating Officer): holds what the CEO role holds.
-- The role takes the settings of the CEO role (financials, offers, scope). Nobody is given the role here: it is assigned on the account by management.
INSERT INTO staff_roles (name, sort_order, is_active, see_financials, can_offer, scope)
SELECT 'COO', c.sort_order, 1, c.see_financials, c.can_offer, c.scope FROM (SELECT sort_order, see_financials, can_offer, scope FROM staff_roles WHERE LOWER(TRIM(name)) = 'ceo' ORDER BY id LIMIT 1) c
WHERE NOT EXISTS (SELECT 1 FROM (SELECT id FROM staff_roles WHERE LOWER(TRIM(name)) = 'coo') x);
INSERT IGNORE INTO staff_roles (name, sort_order, is_active, see_financials, can_offer, scope) VALUES ('COO', 2, 1, 1, 1, 'full');
