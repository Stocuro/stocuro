-- =====================================================================
-- 050_lot_nog_aanvullen.sql
-- Extra lot-tracking-keuze 'nog_aanvullen': "voorlopig zonder lot". Gedraagt
-- zich bij het scannen als 'zonder_lot' (scannen zonder lot wordt niet
-- tegengehouden), maar het product staat bij Beheerder-taken ->
-- Onvolledige productgegevens ("Lotregistratie nog aanvullen") totdat een
-- beheerder het op met_lot/automatisch/zonder_lot zet. Voor producten
-- waarvan het lot (nog) niet bekend is, zonder te doen alsof ze nooit een
-- lot hebben.
-- =====================================================================

ALTER TABLE artikelen
  MODIFY COLUMN lot_tracking ENUM('automatisch','met_lot','zonder_lot','nog_aanvullen') NOT NULL DEFAULT 'automatisch';

INSERT INTO schema_migrations (migratie) VALUES ('050_lot_nog_aanvullen.sql');
