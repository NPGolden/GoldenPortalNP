-- GAS-CP-R97-391 — Remote work: a kind of day on the planning board and a type in HR (requested and approved like leave, not an absence)
ALTER TABLE plan_entries MODIFY kind ENUM('work','leave','sick','parental','strike','office','warehouse','training','travel','other','remote') NOT NULL DEFAULT 'work';
INSERT IGNORE INTO hr_leave_types (code, name, name_el, name_it, kind, counts, needs_reason, builtin, sort_order, is_active, unit, hr_only, needs_doc, paid, consumes_annual) VALUES ('RW', 'Remote work', 'Τηλεργασία', 'Lavoro da remoto', 'remote', 0, 0, 1, 95, 1, 'day', 0, 0, 1, 0);
