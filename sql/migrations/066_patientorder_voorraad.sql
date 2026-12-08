-- Migratie 066 (v1.1.10): retour van patiëntorders.
-- Stuk (eenmalige_bestelling_items) 'voorraad': niet gebruikt en niet retour,
-- maar bewust als gewone voorraad gehouden ("Rest blijft op voorraad" bij
-- Verplaatsing & Retouren). Orderregel 'Op voorraad': alles van die regel is
-- verbruikt, retour of als voorraad gehouden, en er is niets retour.
ALTER TABLE eenmalige_bestelling_items
  MODIFY status ENUM('ontvangen','verbruikt','retour','voorraad') NOT NULL DEFAULT 'ontvangen';
ALTER TABLE eenmalige_bestellingen
  MODIFY status ENUM('Aangevraagd','Besteld','Ontvangen','Gebruikt','Retourneren','Op voorraad') NOT NULL DEFAULT 'Aangevraagd';

INSERT INTO schema_migrations (migratie) VALUES ('066_patientorder_voorraad.sql');
