-- GAS-CP-R97-447: identification of the vessel — year of build next to IMO, class, flag and shipyard
ALTER TABLE vessels ADD COLUMN IF NOT EXISTS year_built SMALLINT UNSIGNED NULL;
