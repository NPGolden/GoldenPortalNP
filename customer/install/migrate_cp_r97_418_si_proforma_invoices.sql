-- GAS-CP-R97-418: several sales invoices of the supplier assigned to one proforma (goods received in parts, invoiced on different dates)
CREATE TABLE IF NOT EXISTS si_pf_invoices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  supplier_id INT UNSIGNED NOT NULL,
  inv_no VARCHAR(80) NOT NULL,
  issue_date DATE NOT NULL,
  amount DECIMAL(14,2) NULL,
  file_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_spi_invoice (invoice_id),
  KEY ix_spi_supplier (supplier_id, inv_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
