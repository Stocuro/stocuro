-- Migratie 073 (v1.1.30): patiëntgebonden bestellingen krijgen een eigen
-- ordernummer (PO-2026-0045) in plaats van een patiëntnummer. Stocuro legt
-- zelf geen patiëntnummer meer vast: de koppeling met de patiënt staat in
-- het EPD (daar noteer je het ordernummer). Zie includes/eenmalige_bestellingen.php
-- (nieuwOrdernummer()).
--
-- Bestaande patiëntnummers blijven staan (alleen-lezen, "Patiëntnr. (oud)")
-- tot een beheerder ze wist via Patiëntgebonden bestelling -> "Oude
-- patiëntnummers wissen". Nieuwe orders krijgen er nooit meer een.

ALTER TABLE eenmalige_bestellingen MODIFY patientnummer VARCHAR(50) NULL;

ALTER TABLE eenmalige_bestellingen ADD COLUMN IF NOT EXISTS ordernummer VARCHAR(20) NULL AFTER aanvraag_id;

ALTER TABLE eenmalige_bestellingen ADD INDEX IF NOT EXISTS idx_ordernummer (ordernummer);

-- Teller per jaar; de rij blijft tijdens het aanmaken van een order
-- vergrendeld, zodat twee orders nooit hetzelfde nummer krijgen.
CREATE TABLE IF NOT EXISTS ordernummer_teller (
  jaar SMALLINT PRIMARY KEY,
  laatste INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bestaande orders nummeren: één nummer per order (alle regels van één
-- aanvraag delen het; een losse regel zonder aanvraag is een eigen order),
-- per jaar oplopend in volgorde van aanmaken.
UPDATE eenmalige_bestellingen e
JOIN (
  SELECT sleutel, CONCAT('PO-', jaar, '-', LPAD(ROW_NUMBER() OVER (PARTITION BY jaar ORDER BY eerste, sleutel), 4, '0')) AS nr
  FROM (
    SELECT COALESCE(aanvraag_id, CONCAT('los-', id)) AS sleutel, MIN(tijdstempel) AS eerste, YEAR(MIN(tijdstempel)) AS jaar
    FROM eenmalige_bestellingen
    WHERE ordernummer IS NULL
    GROUP BY COALESCE(aanvraag_id, CONCAT('los-', id))
  ) g
) n ON n.sleutel = COALESCE(e.aanvraag_id, CONCAT('los-', e.id))
SET e.ordernummer = n.nr
WHERE e.ordernummer IS NULL;

INSERT INTO ordernummer_teller (jaar, laatste)
SELECT CAST(SUBSTRING(ordernummer, 4, 4) AS UNSIGNED), MAX(CAST(SUBSTRING(ordernummer, 9) AS UNSIGNED))
FROM eenmalige_bestellingen
WHERE ordernummer LIKE 'PO-____-%'
GROUP BY CAST(SUBSTRING(ordernummer, 4, 4) AS UNSIGNED)
ON DUPLICATE KEY UPDATE laatste = GREATEST(laatste, VALUES(laatste));

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('073_ordernummer_ipv_patientnummer.sql');
