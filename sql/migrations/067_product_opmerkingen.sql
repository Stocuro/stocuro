-- Migratie 067 (v1.1.11): opmerkingen bij een product.
-- Een laborant plaatst een opmerking bij een product ("min/max mag naar 4",
-- "naam klopt niet", ...). Open opmerkingen staan als taak op het tabblad
-- Taken (AL) (scherm 'taken-al'); wie dat scherm heeft, handelt ze af met
-- een korte reactie. Zie includes/product_opmerkingen.php.
CREATE TABLE IF NOT EXISTS product_opmerkingen (
  id INT NOT NULL AUTO_INCREMENT,
  ean CHAR(14) NOT NULL,
  soort VARCHAR(20) NOT NULL DEFAULT 'overig',
  tekst TEXT NOT NULL,
  aangemaakt_op DATETIME NOT NULL,
  aangemaakt_door VARCHAR(100) NOT NULL,
  status ENUM('open','afgehandeld') NOT NULL DEFAULT 'open',
  reactie TEXT NULL,
  afgehandeld_op DATETIME NULL,
  afgehandeld_door VARCHAR(100) NULL,
  PRIMARY KEY (id),
  KEY idx_po_ean (ean),
  KEY idx_po_status (status, aangemaakt_op)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

INSERT INTO schema_migrations (migratie) VALUES ('067_product_opmerkingen.sql');
