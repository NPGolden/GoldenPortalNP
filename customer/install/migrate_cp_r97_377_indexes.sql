-- GAS-CP-R97-377 — indexes for statements that searched whole tables (health report of 10/12/2026)
ALTER TABLE inv_dn_lines ADD INDEX IF NOT EXISTS ix_dnl_po_line (po_line_id);
ALTER TABLE inv_dn_lines ADD INDEX IF NOT EXISTS ix_dnl_pr_line (pr_line_id);
ALTER TABLE inv_delivery_notes ADD INDEX IF NOT EXISTS ix_dn_sub (subproject_id);
ALTER TABLE inv_delivery_notes ADD INDEX IF NOT EXISTS ix_dn_vessel (vessel_id);
ALTER TABLE inv_delivery_notes ADD INDEX IF NOT EXISTS ix_dn_order (order_id);
ALTER TABLE hr_people ADD INDEX IF NOT EXISTS ix_hp_jd (jd_id);
