-- v1.1.7: de noodvoorraad-kast in de Container heet "Noodset" (niet meer
-- "Noodbak"), op verzoek van het team. Plekken, voorraad en historie
-- verwijzen naar de kast via zijn id en blijven dus kloppen; de teldatum
-- (kast_tellingen, op naam) gaat mee. Doet niets als er al een Noodset is.
SET @heeftNoodset := (SELECT COUNT(*) FROM kasten WHERE locatie_sleutel = 'ik' AND naam = 'Noodset');
UPDATE kast_tellingen SET kastlocatie = 'Noodset' WHERE locatie_sleutel = 'ik' AND kastlocatie = 'Noodbak' AND @heeftNoodset = 0;
UPDATE kasten SET naam = 'Noodset' WHERE locatie_sleutel = 'ik' AND naam = 'Noodbak' AND noodvoorraad = 1 AND @heeftNoodset = 0;
UPDATE locaties SET naam = 'Noodbak (oud, nu kast Noodset in de Container)' WHERE naam = 'Noodbak (oud, nu kast in de Container)';

INSERT INTO schema_migrations (migratie) VALUES ('062_noodset.sql');
