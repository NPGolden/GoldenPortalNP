-- GAS-CP-R97-320 — Goods receipt: a line can be received as another inventory code than the one ordered.
ALTER TABLE po_receipt_lines
  ADD COLUMN sub_item_id INT UNSIGNED NULL,     -- the item actually received and booked into stock, when it differs from the item of the order line
  ADD COLUMN sub_note    VARCHAR(200) NULL,     -- ordered code → received code, for the record
  ADD KEY ix_porl_sub (sub_item_id);
