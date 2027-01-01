-- GAS-CP-R97-464 - contacts: the assistant proposes the name day of the person on the contact form.
-- The assistant is switched on per page (Settings > Assistant): the line "Contacts - name day" is added where a list of pages is already set.
-- It is added once: the marker keeps a later run from switching it on again after an administrator has unticked it. Can be run again.
INSERT IGNORE INTO cp_settings (k, v) VALUES ('ct_nameday_ai_464', '0');
UPDATE cp_settings s JOIN cp_settings m ON m.k = 'ct_nameday_ai_464' AND m.v = '0'
   SET s.v = CONCAT(s.v, ',contact_edit')
 WHERE s.k = 'ai_pages' AND s.v <> '' AND s.v NOT LIKE '%contact_edit%';
UPDATE cp_settings SET v = '1' WHERE k = 'ct_nameday_ai_464';
