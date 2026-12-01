-- GAS-CP-R97-319 — In / Out: accepted overtime gets a way of settlement (paid / time off), a project with an overtime timesheet for approval, and a settlement record.
ALTER TABLE io_overtime
  ADD COLUMN settle        VARCHAR(8)   NULL,          -- pay | toil : chosen by the approver
  ADD COLUMN project_id    INT UNSIGNED NULL,
  ADD COLUMN subproject_id INT UNSIGNED NULL,
  ADD COLUMN timesheet_id  INT UNSIGNED NULL,          -- the overtime timesheet made for the project (no timesheet of the person covered the day)
  ADD COLUMN settled_at    DATETIME     NULL,
  ADD COLUMN settled_by    INT UNSIGNED NULL,
  ADD COLUMN settled_how   VARCHAR(8)   NULL,          -- pay | toil : how it was settled in the end
  ADD COLUMN settled_ref   VARCHAR(160) NULL,          -- payroll month, date of the time off …
  ADD KEY ix_io_ot_open (status, settled_at);
