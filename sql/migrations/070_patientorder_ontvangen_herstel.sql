-- Migratie 070 (v1.1.21): herstel van patiëntorderregels die wel ontvangen
-- zijn maar nog op Aangevraagd/Besteld staan. Oorzaak (opgelost in
-- includes/eenmalige_bestellingen.php::updateEenmaligeBestelling()): na
-- scannen via het bewerkformulier zette het opslaan van dat formulier de
-- oude status en vrije tekst ("Gore") terug op de oorspronkelijke regel.
-- Alleen regels waarvan alle gevraagde stuks ontvangen zijn (geen onbekende
-- items). Eerst de omschrijving (alleen bij een opgesplitste order met één
-- product op de regel), dan de status.

UPDATE eenmalige_bestellingen e
JOIN artikelen a ON a.ean = e.ean
JOIN (SELECT aanvraag_id, COUNT(*) AS n FROM eenmalige_bestellingen WHERE aanvraag_id IS NOT NULL GROUP BY aanvraag_id) g ON g.aanvraag_id = e.aanvraag_id
JOIN (SELECT eenmalige_bestelling_id AS id, COUNT(*) AS n, SUM(onbekend) AS onbekend, COUNT(DISTINCT ean) AS eans, MIN(ean) AS ean FROM eenmalige_bestelling_items GROUP BY eenmalige_bestelling_id) r ON r.id = e.id
SET e.artikelomschrijving = CONCAT(a.productnaam, IF(a.artikelref IS NULL OR a.artikelref = '', '', CONCAT(' (', a.artikelref, ')')))
WHERE e.status IN ('Aangevraagd', 'Besteld') AND g.n > 1 AND r.onbekend = 0 AND r.eans = 1 AND r.ean = e.ean
  AND r.n >= COALESCE(e.aantal_aangevraagd, e.hoeveelheid)
  AND e.artikelomschrijving NOT LIKE CONCAT('%', a.productnaam, '%');

UPDATE eenmalige_bestellingen e
JOIN (SELECT eenmalige_bestelling_id AS id, COUNT(*) AS n, SUM(onbekend) AS onbekend, SUM(ontvangst_verwerkt) AS verwerkt FROM eenmalige_bestelling_items GROUP BY eenmalige_bestelling_id) r ON r.id = e.id
SET e.status = 'Ontvangen'
WHERE e.status IN ('Aangevraagd', 'Besteld') AND r.onbekend = 0 AND r.verwerkt = r.n
  AND r.n >= COALESCE(e.aantal_aangevraagd, e.hoeveelheid);

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('070_patientorder_ontvangen_herstel.sql');
