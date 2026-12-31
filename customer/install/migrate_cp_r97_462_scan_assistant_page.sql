-- GAS-CP-R97-462 - scanned part codes: the assistant may search the internet for a scanned code that the inventory does not hold.
-- The assistant is switched on per page (Settings > Assistant): the line "Scanned part codes" is added where a list of pages is already set.
-- It is added once: the marker keeps a later run from switching it on again after an administrator has unticked it. Can be run again.
INSERT IGNORE INTO cp_settings (k, v) VALUES ('scan_ai_462', '0');
UPDATE cp_settings s JOIN cp_settings m ON m.k = 'scan_ai_462' AND m.v = '0'
   SET s.v = CONCAT(s.v, ',scan_part')
 WHERE s.k = 'ai_pages' AND s.v <> '' AND s.v NOT LIKE '%scan_part%';
UPDATE cp_settings SET v = '1' WHERE k = 'scan_ai_462';
