-- Migratie 074 (v1.1.30): behandeldatum (en -tijd) bij een patiëntgebonden
-- bestelling. Alle regels van één order delen dezelfde waarde. Een datum
-- zonder tijd wordt opgeslagen als 00:00:00 en zo ook getoond (alleen de
-- datum). Home toont de geplande procedures met de stand van de order, zie
-- getGeplandeProcedures() in includes/eenmalige_bestellingen.php.

ALTER TABLE eenmalige_bestellingen ADD COLUMN IF NOT EXISTS behandeling_op DATETIME NULL AFTER opmerking;

ALTER TABLE eenmalige_bestellingen ADD INDEX IF NOT EXISTS idx_behandeling_op (behandeling_op);

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('074_behandeldatum.sql');
