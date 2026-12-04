-- GAS-CP-R97-347: further recipients (CC) of a document sent for acceptance by e-mail.
-- Each receives a copy of the document for information, without the personal link; the copy is kept with the link it accompanied.
CREATE TABLE IF NOT EXISTS doc_link_cc (
  id INT AUTO_INCREMENT PRIMARY KEY,
  link_id INT NOT NULL,
  doc VARCHAR(10) NOT NULL,
  doc_id INT NOT NULL,
  email VARCHAR(190) NOT NULL,
  ok TINYINT(1) NOT NULL DEFAULT 1,
  note VARCHAR(200) NULL,
  created_by INT NULL, created_name VARCHAR(160) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_dlcc_link (link_id), KEY ix_dlcc_doc (doc, doc_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
