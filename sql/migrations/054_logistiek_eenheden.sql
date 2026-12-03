-- =====================================================================
-- 054_logistiek_eenheden.sql
-- Stuks per interne logistiekcode. Een interne code (bv. het interne
-- artikelnummer van het ziekenhuis op een magazijnlabel) kan voor één
-- stuk staan, maar ook voor een doos of pak van meerdere stuks. NULL of 1
-- = per stuk. Een scan van de logistiek_code boekt dit aantal stuks in
-- één keer (zie lookupArtikelen() in includes/transacties.php), en
-- Onvolledige productgegevens meldt een product waarvan de interne code
-- per doos is terwijl de doosverpakking in Stocuro ontbreekt of afwijkt
-- (zie includes/compleetheid.php, 'doosInterneCode').
-- =====================================================================

ALTER TABLE artikelen
  ADD COLUMN logistiek_eenheden INT NULL DEFAULT NULL AFTER logistiek_code;

INSERT INTO schema_migrations (migratie) VALUES ('054_logistiek_eenheden.sql');
