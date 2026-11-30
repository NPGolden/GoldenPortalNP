-- GAS-CP-R97-302 — return note: chosen lines and quantities of a delivery note come back to a warehouse on a new note (key r9ai)
SET NAMES utf8mb4;
ALTER TABLE inv_delivery_notes
  MODIFY COLUMN kind ENUM('project','customer','production','return','transfer','back') NOT NULL DEFAULT 'project',
  ADD COLUMN return_of_id INT UNSIGNED NULL,            -- the delivery note whose goods come back
  ADD INDEX idx_dn_return_of (return_of_id);
ALTER TABLE inv_dn_lines
  ADD COLUMN ret_line_id INT UNSIGNED NULL,             -- the line of the original note this line returns
  ADD INDEX idx_dnl_ret (ret_line_id);
