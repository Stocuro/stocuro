-- =====================================================================
-- 048_logistiek_magazijn.sql
-- Bevoorrading via Logistiek: bij sommige ziekenhuizen beheert Logistiek
-- het magazijn (Berging-slot) zelf -- zij scannen de voorraad en vullen
-- het magazijn aan -- voor alle producten met besteltype Automatisch. De
-- voorraad van die producten in het magazijn is voor Stocuro dan
-- onbekend en geldt als onbeperkt. Handmatig bestelde producten die het
-- team zelf in het magazijn legt, worden wél gewoon bijgehouden.
--
-- Vinkje op de Berging-rij (Beheer -> Locaties), standaard uit: dan
-- verandert er niets. Zie magazijnOnbeperkt() in includes/voorraad.php.
-- =====================================================================

ALTER TABLE locatie_instellingen
  ADD COLUMN IF NOT EXISTS logistiek_automatisch TINYINT(1) NOT NULL DEFAULT 0;

INSERT INTO schema_migrations (migratie) VALUES ('048_logistiek_magazijn.sql');
