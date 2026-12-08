-- Migratie 063 (v1.1.10): "Schap leeg" bij Bijvullen.
-- Eén rij per periode dat een product niet beschikbaar was in de bron-
-- locatie (meestal het Magazijn). Een melding opent een periode; een
-- volgende melding verlengt hem; de periode sluit vanzelf (beschikbaar_op)
-- zodra het product weer uit die locatie wordt bijgevuld of daar wordt
-- ontvangen. Zie includes/schap_leeg.php.
CREATE TABLE IF NOT EXISTS schap_leeg (
  id INT NOT NULL AUTO_INCREMENT,
  ean CHAR(14) NOT NULL,
  van_locatie VARCHAR(100) NOT NULL,
  begin_op DATETIME NOT NULL,
  laatst_gemeld_op DATETIME NOT NULL,
  vorige_gemeld_op DATETIME NULL,
  aantal_meldingen INT NOT NULL DEFAULT 1,
  gemeld_door VARCHAR(100) NULL,
  laatst_gemeld_door VARCHAR(100) NULL,
  beschikbaar_op DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_schap_leeg_ean (ean),
  KEY idx_schap_leeg_open (beschikbaar_op, van_locatie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

INSERT INTO schema_migrations (migratie) VALUES ('063_schap_leeg.sql');
