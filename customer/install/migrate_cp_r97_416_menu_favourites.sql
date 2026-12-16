-- GAS-CP-R97-416: favourites of the menu — the pages an account pinned to the top of its menu, in its own order.
ALTER TABLE user_menu ADD COLUMN IF NOT EXISTS favs TEXT NULL;
