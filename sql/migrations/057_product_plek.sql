-- V2 stap 1b (v1.1.1): de "plek" van een product (min, max en vaste kast
-- per locatie) in één echte tabel, in plaats van vaste kolommen per slot
-- op artikelen (min_ik, max_ik, locatie_ik, ...) plus artikel_locatie_extra.
-- Alleen includes/plekken.php leest en schrijft deze tabel. De oude
-- kolommen worden voorlopig nog bijgeschreven (terugdraaien blijft
-- mogelijk) en verdwijnen in stap 1e. Zie V2-NOTITIES.md, §4.
--
-- Kasten worden echte rijen: elke kastnaam die nu bij een product staat,
-- komt in de tabel kasten (die tot nu toe alleen vooraf aangemaakte, lege
-- kasten bevatte, migratie 053). Een locatie heet hier bij zijn vaste
-- sleutel ('ik', 'hybok', 'kar', 'berging' of 'extra_<id>'), die een
-- hernoeming van de locatie overleeft.

INSERT IGNORE INTO kasten (locatie_sleutel, naam)
SELECT DISTINCT 'ik', locatie_ik FROM artikelen WHERE locatie_ik IS NOT NULL AND locatie_ik <> '';
INSERT IGNORE INTO kasten (locatie_sleutel, naam)
SELECT DISTINCT 'hybok', locatie_hybok FROM artikelen WHERE locatie_hybok IS NOT NULL AND locatie_hybok <> '';
INSERT IGNORE INTO kasten (locatie_sleutel, naam)
SELECT DISTINCT 'kar', locatie_kar FROM artikelen WHERE locatie_kar IS NOT NULL AND locatie_kar <> '';
INSERT IGNORE INTO kasten (locatie_sleutel, naam)
SELECT DISTINCT 'berging', locatie_berging FROM artikelen WHERE locatie_berging IS NOT NULL AND locatie_berging <> '';
INSERT IGNORE INTO kasten (locatie_sleutel, naam)
SELECT DISTINCT CONCAT('extra_', locatie_extra_id), kastlocatie FROM artikel_locatie_extra WHERE kastlocatie IS NOT NULL AND kastlocatie <> '';

CREATE TABLE IF NOT EXISTS product_plek (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ean CHAR(14) NOT NULL,
  locatie_sleutel VARCHAR(30) NOT NULL,
  kast_id INT NULL,
  min_aantal INT NOT NULL DEFAULT 0,
  max_aantal INT NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_plek (ean, locatie_sleutel),
  KEY idx_plek_kast (kast_id),
  KEY idx_plek_locatie (locatie_sleutel),
  CONSTRAINT fk_plek_kast FOREIGN KEY (kast_id) REFERENCES kasten (id) ON DELETE RESTRICT,
  -- Geen negatieve aantallen, en een min (als die er is) nooit boven de max.
  CONSTRAINT chk_plek_aantallen CHECK (min_aantal >= 0 AND max_aantal >= 0 AND (min_aantal = 0 OR min_aantal <= max_aantal))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

INSERT INTO product_plek (ean, locatie_sleutel, kast_id, min_aantal, max_aantal)
SELECT a.ean, 'ik', k.id, a.min_ik, a.max_ik FROM artikelen a
LEFT JOIN kasten k ON k.locatie_sleutel = 'ik' AND k.naam = a.locatie_ik
WHERE a.min_ik <> 0 OR a.max_ik <> 0 OR (a.locatie_ik IS NOT NULL AND a.locatie_ik <> '');
INSERT INTO product_plek (ean, locatie_sleutel, kast_id, min_aantal, max_aantal)
SELECT a.ean, 'hybok', k.id, a.min_hybok, a.max_hybok FROM artikelen a
LEFT JOIN kasten k ON k.locatie_sleutel = 'hybok' AND k.naam = a.locatie_hybok
WHERE a.min_hybok <> 0 OR a.max_hybok <> 0 OR (a.locatie_hybok IS NOT NULL AND a.locatie_hybok <> '');
INSERT INTO product_plek (ean, locatie_sleutel, kast_id, min_aantal, max_aantal)
SELECT a.ean, 'kar', k.id, a.min_kar, a.max_kar FROM artikelen a
LEFT JOIN kasten k ON k.locatie_sleutel = 'kar' AND k.naam = a.locatie_kar
WHERE a.min_kar <> 0 OR a.max_kar <> 0 OR (a.locatie_kar IS NOT NULL AND a.locatie_kar <> '');
INSERT INTO product_plek (ean, locatie_sleutel, kast_id, min_aantal, max_aantal)
SELECT a.ean, 'berging', k.id, a.min_berging, a.max_berging FROM artikelen a
LEFT JOIN kasten k ON k.locatie_sleutel = 'berging' AND k.naam = a.locatie_berging
WHERE a.min_berging <> 0 OR a.max_berging <> 0 OR (a.locatie_berging IS NOT NULL AND a.locatie_berging <> '');
INSERT INTO product_plek (ean, locatie_sleutel, kast_id, min_aantal, max_aantal)
SELECT ale.ean, CONCAT('extra_', ale.locatie_extra_id), k.id, ale.min_aantal, ale.max_aantal FROM artikel_locatie_extra ale
LEFT JOIN kasten k ON k.locatie_sleutel = CONCAT('extra_', ale.locatie_extra_id) AND k.naam = ale.kastlocatie;

INSERT INTO schema_migrations (migratie) VALUES ('057_product_plek.sql');
