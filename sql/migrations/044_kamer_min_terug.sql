-- =====================================================================
-- 044_kamer_min_terug.sql
-- Draait migratie 031 deels terug: ook kamers (de vaste slots ik/hybok/
-- kar en elke extra locatie) krijgen weer een eigen minimum, maar nu
-- OPTIONEEL. Praktijkvraag: van producten als naalden, spuiten, jassen en
-- pakketten ligt er bijv. 10 op de plank waar de hele week mee gewerkt
-- wordt; die hoeven niet na elk verbruikt stuk aangevuld te worden, maar
-- er moet wel altijd een minimum liggen om mee te kunnen werken.
--
--   min = 0 (standaard, alle bestaande artikelen): ongewijzigd
--           "par"-gedrag -- alles onder de max is Laag/bijvullen.
--   min > 0: pas Laag/bijvullen als de voorraad ONDER de min zakt, en dan
--           tot de max aanvullen.
--
-- Zie artikelMinMax()/locatieHeeftGat() in includes/voorraad.php.
-- IF NOT EXISTS: sql/herstel_ontbrekende_tabellen.sql maakt deze kolommen
-- inmiddels ook zelf aan.
-- =====================================================================

ALTER TABLE artikelen
  ADD COLUMN IF NOT EXISTS min_ik INT NOT NULL DEFAULT 0 AFTER vervangend_artikel_id,
  ADD COLUMN IF NOT EXISTS min_hybok INT NOT NULL DEFAULT 0 AFTER max_ik,
  ADD COLUMN IF NOT EXISTS min_kar INT NOT NULL DEFAULT 0 AFTER max_hybok;

ALTER TABLE artikel_locatie_extra
  ADD COLUMN IF NOT EXISTS min_aantal INT NOT NULL DEFAULT 0 AFTER locatie_extra_id;

INSERT INTO schema_migrations (migratie) VALUES ('044_kamer_min_terug.sql');
