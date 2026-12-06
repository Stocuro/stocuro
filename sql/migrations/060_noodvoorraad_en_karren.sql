-- V2 stap 1d (v1.1.4), besloten 6 december 2026.
--
-- 1. Kasten krijgen drie eigenschappen:
--    - noodvoorraad: verbruik pakt deze kast als laatste, aanvullen als eerste;
--    - als_scanlocatie: de kast verschijnt bij het scannen als eigen keuze
--      (de knop "Noodbak"), maar boekt op deze kast van zijn locatie;
--    - ouder_id: een kast onder een andere kast (een lade onder een kar).
ALTER TABLE kasten
  ADD COLUMN noodvoorraad TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN als_scanlocatie TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN ouder_id INT NULL,
  ADD CONSTRAINT fk_kast_ouder FOREIGN KEY (ouder_id) REFERENCES kasten (id) ON DELETE SET NULL;

-- 2. De Noodbak (sinds 5 december een eigen extra locatie) wordt weer een
--    kast in de Container (vast slot 'ik'), met noodvoorraad en scankeuze.
--    Plekken (min/max), voorraad en historie gaan mee. Doet niets als er
--    geen extra locatie "Noodbak" is.
SET @nood := (SELECT id FROM locaties_extra WHERE naam = 'Noodbak' LIMIT 1);
SET @noodsleutel := CONCAT('extra_', @nood);
SET @container := (SELECT naam FROM locatie_instellingen WHERE slot = 'ik');
INSERT IGNORE INTO kasten (locatie_sleutel, naam) SELECT 'ik', 'Noodbak' FROM DUAL WHERE @nood IS NOT NULL;
UPDATE kasten SET noodvoorraad = 1, als_scanlocatie = 1 WHERE locatie_sleutel = 'ik' AND naam = 'Noodbak' AND @nood IS NOT NULL;
SET @kast := (SELECT id FROM kasten WHERE locatie_sleutel = 'ik' AND naam = 'Noodbak' AND @nood IS NOT NULL);

-- Plekken: de Noodbak-plek wordt een extra kast van het product in de
-- Container (vaste kast alleen als het product daar nog nergens lag).
-- Alleen echte Noodbak-plekken: met kast of met een min/max. Plekken
-- zonder kast met min/max 0 ontstonden alleen doordat het bewerkformulier
-- "Min/Max Noodbak = 0" meestuurde; die vervallen.
INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal)
SELECT n.ean, 'ik', @kast,
       NOT EXISTS (SELECT 1 FROM product_plek c WHERE c.ean = n.ean AND c.locatie_sleutel = 'ik'),
       n.min_aantal, n.max_aantal
FROM product_plek n WHERE n.locatie_sleutel = @noodsleutel AND @kast IS NOT NULL
  AND (n.kast_id IS NOT NULL OR n.min_aantal <> 0 OR n.max_aantal <> 0)
ON DUPLICATE KEY UPDATE min_aantal = product_plek.min_aantal + VALUES(min_aantal), max_aantal = product_plek.max_aantal + VALUES(max_aantal);
DELETE FROM product_plek WHERE locatie_sleutel = @noodsleutel AND @kast IS NOT NULL;
DELETE FROM artikel_locatie_extra WHERE locatie_extra_id = @nood AND @kast IS NOT NULL;

-- Voorraad en historie: boekingen op "Noodbak" worden boekingen op de
-- kast Noodbak in de Container. De verplaatsingen van 5 december
-- (Container -> Noodbak) worden zo verplaatsingen binnen de Container.
UPDATE transactielog SET locatie = @container, kast_id = @kast WHERE locatie = 'Noodbak' AND @kast IS NOT NULL;
UPDATE controle_log SET locatie = @container WHERE locatie = 'Noodbak' AND @kast IS NOT NULL;
UPDATE minmax_advies_genegeerd SET locatie = @container WHERE locatie = 'Noodbak' AND @kast IS NOT NULL;
UPDATE kast_tellingen SET locatie_sleutel = 'ik' WHERE locatie_sleutel = @noodsleutel AND @kast IS NOT NULL;
DELETE FROM kasten WHERE locatie_sleutel = @noodsleutel AND @kast IS NOT NULL;
UPDATE locaties_extra SET actief = 0, naam = 'Noodbak (oud, nu kast in de Container)' WHERE id = @nood AND @kast IS NOT NULL;

-- V1-kolommen van de Container opnieuw gelijkzetten (optelsom en vaste kast).
UPDATE artikelen a SET
  a.min_ik = COALESCE((SELECT SUM(p.min_aantal) FROM product_plek p WHERE p.ean = a.ean AND p.locatie_sleutel = 'ik'), 0),
  a.max_ik = COALESCE((SELECT SUM(p.max_aantal) FROM product_plek p WHERE p.ean = a.ean AND p.locatie_sleutel = 'ik'), 0),
  a.locatie_ik = (SELECT k.naam FROM product_plek p JOIN kasten k ON k.id = p.kast_id WHERE p.ean = a.ean AND p.locatie_sleutel = 'ik' AND p.is_vast = 1 LIMIT 1)
WHERE @kast IS NOT NULL;

-- 3. De Regenboogkar wordt een kar met laden: de kasten "Regenboogkar
--    <kleur>" in de Container komen onder de kast "Regenboogkar".
INSERT IGNORE INTO kasten (locatie_sleutel, naam)
SELECT 'ik', 'Regenboogkar' FROM DUAL WHERE EXISTS (SELECT 1 FROM kasten WHERE locatie_sleutel = 'ik' AND naam LIKE 'Regenboogkar %');
SET @kar := (SELECT id FROM kasten WHERE locatie_sleutel = 'ik' AND naam = 'Regenboogkar');
UPDATE kasten SET ouder_id = @kar WHERE locatie_sleutel = 'ik' AND naam LIKE 'Regenboogkar %' AND @kar IS NOT NULL;

INSERT INTO schema_migrations (migratie) VALUES ('060_noodvoorraad_en_karren.sql');
