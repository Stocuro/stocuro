-- Migratie 064 (v1.1.10): elke "Schap leeg"-melding apart, met naam en tijd,
-- zodat de productpagina kan tonen wie het wanneer meldde. Een periode
-- (schap_leeg) kan meerdere dagen lopen en door verschillende mensen gemeld
-- zijn. Op het gedeelde scanaccount wordt de melding eerst op het account
-- vastgelegd en bij het opslaan van de bijvullijst op naam van de pashouder
-- gezet (zie schapLeegNaamToekennen() in includes/schap_leeg.php).
CREATE TABLE IF NOT EXISTS schap_leeg_meldingen (
  id INT NOT NULL AUTO_INCREMENT,
  schap_leeg_id INT NOT NULL,
  gemeld_op DATETIME NOT NULL,
  gemeld_door VARCHAR(100) NULL,
  PRIMARY KEY (id),
  KEY idx_slm_periode (schap_leeg_id),
  CONSTRAINT fk_slm_periode FOREIGN KEY (schap_leeg_id) REFERENCES schap_leeg (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Bestaande meldingen overnemen: de eerste melding van elke periode, en de
-- laatste als er meer dan één was (tussenliggende waren niet apart bewaard).
INSERT INTO schap_leeg_meldingen (schap_leeg_id, gemeld_op, gemeld_door)
  SELECT id, begin_op, gemeld_door FROM schap_leeg
  WHERE NOT EXISTS (SELECT 1 FROM schap_leeg_meldingen m WHERE m.schap_leeg_id = schap_leeg.id);
INSERT INTO schap_leeg_meldingen (schap_leeg_id, gemeld_op, gemeld_door)
  SELECT id, laatst_gemeld_op, laatst_gemeld_door FROM schap_leeg
  WHERE aantal_meldingen > 1 AND laatst_gemeld_op <> begin_op
    AND (SELECT COUNT(*) FROM schap_leeg_meldingen m WHERE m.schap_leeg_id = schap_leeg.id) = 1;

INSERT INTO schema_migrations (migratie) VALUES ('064_schap_leeg_meldingen.sql');
