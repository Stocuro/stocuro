-- =====================================================================
-- 047_kar_kastlocatie.sql
-- Ook de mobiele kar heeft kasten (lades/vakken): elke locatie krijgt
-- minstens één kast, en tellen gebeurt altijd per kast (zie migratie
-- 046). De kar was tot nu toe uitgezonderd ("mobiel, geen kastlocatie");
-- dit voegt de ontbrekende kastlocatie-kolom voor het 'kar'-slot toe.
-- =====================================================================

ALTER TABLE artikelen
  ADD COLUMN IF NOT EXISTS locatie_kar VARCHAR(100) NULL AFTER locatie_hybok;

INSERT INTO schema_migrations (migratie) VALUES ('047_kar_kastlocatie.sql');
