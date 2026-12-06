-- V2 stap 1c-1 (v1.1.2): elke boeking in de transactielog hoort bij een
-- kast. De voorraad per kast is daarmee de optelsom van de boekingen per
-- kast; de voorraad per locatie blijft de optelsom over alle kasten (en
-- boekingen zonder kast). Zie includes/plekken.php::plekKastenVoorBoeking().
--
-- Historie: tot nu toe werd voorraad alleen per locatie bijgehouden. Elke
-- bestaande boeking krijgt de huidige vaste kast van het product op die
-- locatie (product_plek). Dat geeft precies de huidige situatie weer: alle
-- voorraad van een product ligt in zijn vaste kast. Producten zonder kast
-- op die locatie houden kast_id NULL ("kast onbekend").
-- Een kast die wordt verwijderd (alleen als hij leeg is) laat zijn
-- historie staan, met kast_id NULL.
ALTER TABLE transactielog
  ADD COLUMN kast_id INT NULL AFTER locatie,
  ADD KEY idx_transactielog_kast (kast_id),
  ADD CONSTRAINT fk_transactielog_kast FOREIGN KEY (kast_id) REFERENCES kasten (id) ON DELETE SET NULL;

UPDATE transactielog t
JOIN locatie_instellingen li ON li.naam = t.locatie
JOIN product_plek p ON p.ean = t.ean AND p.locatie_sleutel = li.slot
SET t.kast_id = p.kast_id;

UPDATE transactielog t
JOIN locaties_extra le ON le.naam = t.locatie
JOIN product_plek p ON p.ean = t.ean AND p.locatie_sleutel = CONCAT('extra_', le.id)
SET t.kast_id = p.kast_id;

INSERT INTO schema_migrations (migratie) VALUES ('058_transactielog_kast.sql');
