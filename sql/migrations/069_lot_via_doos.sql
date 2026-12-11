-- Migratie 069 (v1.1.17): lotregistratie "Lot via de doos".
-- Voor producten waarvan het losse stuk geen lot/vervaldatum heeft, maar de
-- doos wel. Ontvangst: de doos scannen (lot + datum, zoveel stuks).
-- Verbruik: het losse stuk scannen zonder foutsignaal; Stocuro boekt het
-- oudste lot op de locatie af. Zie lotViaDoos() in includes/voorraad.php.
ALTER TABLE artikelen
  MODIFY COLUMN lot_tracking ENUM('automatisch','met_lot','zonder_lot','nog_aanvullen','via_doos') NOT NULL DEFAULT 'automatisch';

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('069_lot_via_doos.sql');
