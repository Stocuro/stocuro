-- V2 stap 1c-2 (v1.1.3): een product kan op één locatie in meerdere kasten
-- liggen, elk met een eigen min en max (besloten 6 december 2026). Eén van
-- die kasten is de vaste kast (is_vast = 1): daar komt nieuwe voorraad
-- standaard terecht en die naam staat bij het product als "kastlocatie".
-- De min/max van de locatie is de optelsom van de kasten.
-- Een plek zonder kast (kast_id NULL) kan er per product per locatie
-- hooguit één zijn; dat bewaakt includes/plekken.php.
ALTER TABLE product_plek
  ADD COLUMN is_vast TINYINT(1) NOT NULL DEFAULT 1 AFTER kast_id,
  DROP INDEX uniq_plek,
  ADD UNIQUE KEY uniq_plek_kast (ean, locatie_sleutel, kast_id),
  ADD KEY idx_plek_ean_locatie (ean, locatie_sleutel);

INSERT INTO schema_migrations (migratie) VALUES ('059_product_plek_meerdere_kasten.sql');
