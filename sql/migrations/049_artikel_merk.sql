-- =====================================================================
-- 049_artikel_merk.sql
-- Merk/productlijn los van de producent: de producent is het bedrijf
-- (BD, Medtronic, Boston Scientific), het merk de productlijn (Fluency
-- Plus, Revello, Mustang, BeGraft). Voorheen stonden merknamen soms als
-- "producent" ingevuld. Gebruikt in de productsortering (producent,
-- categorie, merk, diameter, lengte, naam).
-- =====================================================================

ALTER TABLE artikelen
  ADD COLUMN IF NOT EXISTS merk VARCHAR(100) NULL AFTER producent;

INSERT INTO schema_migrations (migratie) VALUES ('049_artikel_merk.sql');
