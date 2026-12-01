-- =====================================================================
-- 051_app_instellingen.sql
-- Algemene instellingen van de installatie (sleutel/waarde), te beginnen
-- met de back-upinstellingen uit Beheer -> Back-ups (includes/backup.php):
--   backup_dagelijks    '1'/'0'  dagelijkse automatische back-up
--   backup_bewaardagen   getal    bewaartermijn automatische back-ups
-- =====================================================================

CREATE TABLE IF NOT EXISTS app_instellingen (
  sleutel VARCHAR(100) PRIMARY KEY,
  waarde TEXT NULL,
  bijgewerkt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO app_instellingen (sleutel, waarde) VALUES
  ('backup_dagelijks', '1'),
  ('backup_bewaardagen', '30');

INSERT INTO schema_migrations (migratie) VALUES ('051_app_instellingen.sql');
