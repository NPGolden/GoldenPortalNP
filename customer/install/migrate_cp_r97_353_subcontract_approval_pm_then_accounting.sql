-- GAS-CP-R97-353: a subcontract order and its amount are approved by the project manager and then by Accounting, and are listed in Payables.
-- ap_status: none (not sent — lines from before the rule, or without an amount) · pm (awaits the project manager) · acc (awaits Accounting) · ok (approved) · rej (rejected).
-- ap_sig = what was sent for approval (supplier, amount, currency): a later change of any of them sends the line for approval again.
ALTER TABLE production_subs
  ADD COLUMN IF NOT EXISTS ap_status VARCHAR(6) NOT NULL DEFAULT 'none',
  ADD COLUMN IF NOT EXISTS ap_sig CHAR(32) NULL,
  ADD COLUMN IF NOT EXISTS ap_sent_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS ap_sent_name VARCHAR(160) NULL,
  ADD COLUMN IF NOT EXISTS pm_by INT NULL,
  ADD COLUMN IF NOT EXISTS pm_name VARCHAR(160) NULL,
  ADD COLUMN IF NOT EXISTS pm_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS acc_by INT NULL,
  ADD COLUMN IF NOT EXISTS acc_name VARCHAR(160) NULL,
  ADD COLUMN IF NOT EXISTS acc_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS ap_note VARCHAR(500) NULL,
  ADD KEY IF NOT EXISTS ix_ps_ap (ap_status);
