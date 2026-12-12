-- Migratie 072 (v1.1.22): Beheer -> Back-ups -> Lotnummers herstellen,
-- lijst "Zelf controleren". Een beheerder kan een regel afvinken als
-- gecontroleerd (na tellen of nakijken op het etiket); dan verschijnt hij
-- niet meer. Eén regel = één product (ean) + het verdachte lotnummer.
-- Zie includes/lot_herstel.php.

CREATE TABLE IF NOT EXISTS lot_herstel_gecontroleerd (
  id INT PRIMARY KEY AUTO_INCREMENT,
  ean CHAR(14) NOT NULL,
  lot VARCHAR(100) NOT NULL,
  gecontroleerd_door VARCHAR(100) NULL,
  gecontroleerd_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_ean_lot (ean, lot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('072_lot_herstel_gecontroleerd.sql');
