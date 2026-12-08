-- Migratie 065 (v1.1.10): productcatalogus per procedure en patiëntgebonden
-- bestellingen met meerdere regels.
-- * procedure_catalogus: welke productlijnen (artikelen.merk) horen bij een
--   procedure. Bij een patiëntgebonden bestelling voor die procedure kies je
--   uit die producten (bijv. EVAR Gore: EXCLUDER, DRYSEAL, MOB).
-- * eenmalige_bestellingen.aanvraag_id: regels die samen in één aanvraag
--   zijn besteld (één patiënt, één procedure). aantal_aangevraagd bewaart het
--   aangevraagde aantal (hoeveelheid wordt na het scannen het ontvangen aantal).
CREATE TABLE IF NOT EXISTS procedure_catalogus (
  procedure_type_id INT NOT NULL,
  merk VARCHAR(100) NOT NULL,
  PRIMARY KEY (procedure_type_id, merk),
  CONSTRAINT fk_pc_procedure FOREIGN KEY (procedure_type_id) REFERENCES procedure_typen (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

ALTER TABLE eenmalige_bestellingen
  ADD COLUMN IF NOT EXISTS aanvraag_id CHAR(32) NULL AFTER id,
  ADD COLUMN IF NOT EXISTS aantal_aangevraagd INT NULL AFTER hoeveelheid,
  ADD KEY IF NOT EXISTS idx_eb_aanvraag (aanvraag_id);

-- EVAR per systeem, met de bijbehorende productlijnen.
INSERT IGNORE INTO procedure_typen (naam) VALUES ('EVAR Gore'), ('EVAR ALTO');
INSERT IGNORE INTO procedure_catalogus (procedure_type_id, merk) SELECT id, 'EXCLUDER' FROM procedure_typen WHERE naam = 'EVAR Gore';
INSERT IGNORE INTO procedure_catalogus (procedure_type_id, merk) SELECT id, 'DRYSEAL' FROM procedure_typen WHERE naam = 'EVAR Gore';
INSERT IGNORE INTO procedure_catalogus (procedure_type_id, merk) SELECT id, 'MOB' FROM procedure_typen WHERE naam = 'EVAR Gore';
INSERT IGNORE INTO procedure_catalogus (procedure_type_id, merk) SELECT id, 'ALTO' FROM procedure_typen WHERE naam = 'EVAR ALTO';

INSERT INTO schema_migrations (migratie) VALUES ('065_procedure_catalogus.sql');
