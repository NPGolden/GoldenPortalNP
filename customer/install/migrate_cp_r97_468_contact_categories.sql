-- GAS-CP-R97-468 - contacts: a contact may have several categories.
-- The main category stays in contacts.category; the further ones are kept here as a comma-separated list of category keys.
-- Can be run again.
ALTER TABLE contacts
  ADD COLUMN IF NOT EXISTS categories VARCHAR(400) NULL;
