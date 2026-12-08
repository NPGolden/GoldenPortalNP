-- GAS-CP-R97-355: the personal menu of an account — the pages the person chose, and which menu is shown (the full one or his own).
CREATE TABLE IF NOT EXISTS user_menu (
  user_id INT NOT NULL PRIMARY KEY,
  mode VARCHAR(5) NOT NULL DEFAULT 'full',
  items TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
