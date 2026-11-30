-- GAS-CP-R97-305 — internal delivery note «to staff for testing»: parts leave the warehouse in the name of a staff member, for a project / sub-project, and come back with a return note (key r9aj)
SET NAMES utf8mb4;
ALTER TABLE inv_delivery_notes
  MODIFY COLUMN kind ENUM('project','customer','production','return','transfer','back','test') NOT NULL DEFAULT 'project';
