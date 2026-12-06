-- V2 stap 1e (v1.1.5): opruimen.
--
-- 1. Eén tabel locaties voor alle locaties, in plaats van de vier vaste
--    slots (locatie_instellingen) plus de extra locaties (locaties_extra).
--    De sleutel blijft dezelfde ('ik', 'hybok', 'kar', 'berging' of
--    'extra_<nr>'), zodat kasten, plekken en teldatums ongewijzigd blijven
--    kloppen. vast_slot = 1 voor de vier oorspronkelijke locaties (die
--    hebben elk hun eigen rol: berging = het magazijn, enz.).
CREATE TABLE IF NOT EXISTS locaties (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sleutel VARCHAR(30) NOT NULL,
  vast_slot TINYINT(1) NOT NULL DEFAULT 0,
  naam VARCHAR(100) NOT NULL,
  volgorde INT NOT NULL DEFAULT 0,
  actief TINYINT(1) NOT NULL DEFAULT 1,
  logistiek_automatisch TINYINT(1) NOT NULL DEFAULT 0,
  laatst_geteld_op DATETIME NULL,
  aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_locatie_sleutel (sleutel),
  UNIQUE KEY uniq_locatie_naam (naam)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

INSERT INTO locaties (sleutel, vast_slot, naam, volgorde, actief, logistiek_automatisch, laatst_geteld_op)
SELECT slot, 1, naam, volgorde, actief, logistiek_automatisch, laatst_geteld_op FROM locatie_instellingen;
INSERT INTO locaties (sleutel, vast_slot, naam, volgorde, actief, laatst_geteld_op, aangemaakt_op)
SELECT CONCAT('extra_', id), 0, naam, volgorde, actief, laatst_geteld_op, aangemaakt_op FROM locaties_extra;

-- 2. De V1-opslag van min/max/kast per locatie is sinds v1.1.1 vervangen
--    door product_plek en wordt sinds v1.1.3 alleen nog bijgeschreven.
--    Nu weg: artikel_locatie_extra en de kolommen per slot op artikelen.
DROP TABLE IF EXISTS artikel_locatie_extra;
DROP TABLE IF EXISTS locaties_extra;
DROP TABLE IF EXISTS locatie_instellingen;
ALTER TABLE artikelen
  DROP COLUMN min_ik, DROP COLUMN max_ik, DROP COLUMN locatie_ik,
  DROP COLUMN min_hybok, DROP COLUMN max_hybok, DROP COLUMN locatie_hybok,
  DROP COLUMN min_kar, DROP COLUMN max_kar, DROP COLUMN locatie_kar,
  DROP COLUMN min_berging, DROP COLUMN max_berging, DROP COLUMN locatie_berging;

INSERT INTO schema_migrations (migratie) VALUES ('061_locaties_en_v1_opslag_weg.sql');
