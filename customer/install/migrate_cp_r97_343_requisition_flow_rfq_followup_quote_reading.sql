-- GAS-CP-R97-343: RFQ follow-up per supplier, and the reading of a supplier's quotation (Excel, PDF, scan) into a quote.
ALTER TABLE po_rfq_suppliers ADD COLUMN reply_by DATE NULL, ADD COLUMN reminded_at DATETIME NULL, ADD COLUMN reminders TINYINT UNSIGNED NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS po_rfq_reads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rfq_id INT UNSIGNED NOT NULL, rfq_supplier_id INT UNSIGNED NOT NULL,
  file_name VARCHAR(160) NOT NULL, file_id INT UNSIGNED NULL, src VARCHAR(8) NOT NULL DEFAULT 'doc',
  status ENUM('reading','failed','ready','applied','discarded') NOT NULL DEFAULT 'reading',
  ai_notes VARCHAR(600) NULL, doc_no VARCHAR(80) NULL, doc_date DATE NULL, currency CHAR(3) NULL, valid_until DATE NULL,
  pay_terms VARCHAR(160) NULL, del_terms VARCHAR(160) NULL, notes VARCHAR(600) NULL,
  created_by INT UNSIGNED NOT NULL, created_name VARCHAR(160) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, applied_at DATETIME NULL,
  KEY ix_rqr_rfq (rfq_id, rfq_supplier_id), KEY ix_rqr_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS po_rfq_read_lines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  read_id INT UNSIGNED NOT NULL, seq SMALLINT UNSIGNED NOT NULL,
  doc_code VARCHAR(80) NULL, doc_desc VARCHAR(255) NULL, doc_qty DECIMAL(12,3) NULL, doc_unit VARCHAR(12) NULL,
  list_price DECIMAL(12,4) NULL, discount_pct DECIMAL(5,2) NULL, net_price DECIMAL(12,4) NULL, lead_days SMALLINT NULL,
  po_line_id INT UNSIGNED NULL, conf TINYINT UNSIGNED NOT NULL DEFAULT 0, reason VARCHAR(255) NULL, use_it TINYINT(1) NOT NULL DEFAULT 1,
  KEY ix_rqrl_read (read_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
