-- GAS-CP-R97-399 — «No greetings» recorded on the contact: who set it, when and why
ALTER TABLE contacts ADD COLUMN IF NOT EXISTS no_greet_at DATETIME NULL, ADD COLUMN IF NOT EXISTS no_greet_by INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS no_greet_by_name VARCHAR(120) NULL, ADD COLUMN IF NOT EXISTS no_greet_why VARCHAR(200) NULL;
