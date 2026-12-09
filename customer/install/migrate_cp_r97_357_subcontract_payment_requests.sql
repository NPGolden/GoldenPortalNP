-- GAS-CP-R97-357 — Payment request of a subcontract order: the request carries the line it pays for
ALTER TABLE si_requests ADD COLUMN IF NOT EXISTS sub_id INT UNSIGNED NULL;
ALTER TABLE si_requests ADD INDEX IF NOT EXISTS ix_sir_sub (sub_id);
