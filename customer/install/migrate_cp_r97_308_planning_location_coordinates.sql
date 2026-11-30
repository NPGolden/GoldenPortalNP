-- GAS-CP-R97-308 — planning: the place of the work and its coordinates on every entry (key r9ak)
SET NAMES utf8mb4;
ALTER TABLE plan_entries
  ADD COLUMN loc_name VARCHAR(160) NULL,          -- yard, marina, address
  ADD COLUMN loc_lat DECIMAL(9,6) NULL,
  ADD COLUMN loc_lng DECIMAL(9,6) NULL;
