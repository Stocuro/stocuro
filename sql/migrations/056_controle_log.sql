-- v1.0.84: wanneer is een product op een locatie voor het laatst fysiek
-- gecontroleerd? Een telling zonder verschil boekt niets in de
-- transactielog, dus dat was tot nu toe niet terug te vinden. Eén rij per
-- gecontroleerd product per controle (hertelling, kast- of planktelling,
-- inventarisatie). Gebruikt door de dagelijkse steekproef op Taken, zie
-- includes/taken.php::getSteekproef().
CREATE TABLE IF NOT EXISTS controle_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ean CHAR(14) NOT NULL,
  locatie VARCHAR(100) NOT NULL,
  tijdstempel DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  gebruiker_naam VARCHAR(100) NULL,
  bron VARCHAR(30) NOT NULL,
  INDEX idx_controle_ean_loc (ean, locatie, tijdstempel),
  INDEX idx_controle_tijd (tijdstempel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historie: tellingen met een verschil (transactielog) ...
INSERT INTO controle_log (ean, locatie, tijdstempel, gebruiker_naam, bron)
SELECT ean, locatie, MAX(tijdstempel), NULL, 'historisch'
FROM transactielog
WHERE transactietype IN ('Telling: overschot', 'Telling: tekort')
GROUP BY ean, locatie;

-- ... en per kast getelde kasten (kast_tellingen): alle producten met die
-- kast als vaste plek op die locatie. Vaste locaties via hun kolom op
-- artikelen, extra locaties via artikel_locatie_extra.
INSERT INTO controle_log (ean, locatie, tijdstempel, gebruiker_naam, bron)
SELECT a.ean, li.naam, kt.laatst_geteld_op, NULL, 'historisch'
FROM kast_tellingen kt
JOIN locatie_instellingen li ON li.slot = kt.locatie_sleutel
JOIN artikelen a ON kt.kastlocatie = CASE kt.locatie_sleutel
    WHEN 'ik' THEN a.locatie_ik WHEN 'hybok' THEN a.locatie_hybok
    WHEN 'berging' THEN a.locatie_berging WHEN 'kar' THEN a.locatie_kar END;

INSERT INTO controle_log (ean, locatie, tijdstempel, gebruiker_naam, bron)
SELECT ale.ean, le.naam, kt.laatst_geteld_op, NULL, 'historisch'
FROM kast_tellingen kt
JOIN locaties_extra le ON kt.locatie_sleutel = CONCAT('extra_', le.id)
JOIN artikel_locatie_extra ale ON ale.locatie_extra_id = le.id AND ale.kastlocatie = kt.kastlocatie;

INSERT INTO schema_migrations (migratie) VALUES ('056_controle_log.sql');
