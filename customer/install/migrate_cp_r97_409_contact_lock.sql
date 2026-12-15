-- GAS-CP-R97-409 — private (locked) contacts: seen only by the CEO, the General Manager and the assistants of the management
ALTER TABLE contacts ADD COLUMN IF NOT EXISTS is_locked TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS locked_at DATETIME NULL, ADD COLUMN IF NOT EXISTS locked_by INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS locked_by_name VARCHAR(120) NULL;
ALTER TABLE contacts ADD INDEX IF NOT EXISTS ix_ct_locked (is_locked);
