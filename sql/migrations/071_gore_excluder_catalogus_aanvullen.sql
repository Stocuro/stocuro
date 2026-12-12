-- Migratie 071 (v1.1.21): GORE EXCLUDER-catalogus aanvullen met de producten
-- van goremedical.com (EXCLUDER en EXCLUDER Iliac Branch, specificaties) die
-- nog ontbraken. Alleen op een installatie die al GORE EXCLUDER-producten
-- heeft (andere installaties: niets). Zonder prijs.
--
-- 1. Al gescande producten zonder catalogusnummer krijgen het nummer, een
--    nette naam, producent/merk en maten (alleen als het nummer nog leeg is).
-- 2. De rest wordt aangemaakt met een tijdelijke EAN (TIJD + catalogusnummer,
--    aangevuld tot 14 tekens zoals elke EAN, bijv. TIJD0CEB231010);
--    de eerste scan met het catalogusnummer (GS1 AI 240) neemt de echte
--    barcode over, net als bij de eerdere Gore-producten.

UPDATE artikelen SET artikelref = 'CEB231410', productnaam = 'GORE EXCLUDER Iliac Branch Component 23mm x 14.5mm x 10cm', producent = 'Gore', merk = 'EXCLUDER',
    categorie = IF(COALESCE(categorie, '') = '', 'Stentgraft', categorie), specs = '{"diameter_mm": "23", "diameter_distaal_mm": "14.5", "lengte_cm": "10"}'
WHERE ean = '00733132620210' AND COALESCE(artikelref, '') = ''
  AND NOT EXISTS (SELECT 1 FROM (SELECT artikelref FROM artikelen WHERE artikelref = 'CEB231410') x);

UPDATE artikelen SET artikelref = 'HGB161207', productnaam = 'GORE EXCLUDER Internal Iliac Component 16mm x 12mm x 7cm', producent = 'Gore', merk = 'EXCLUDER',
    categorie = IF(COALESCE(categorie, '') = '', 'Stentgraft', categorie), specs = '{"diameter_mm": "16", "diameter_distaal_mm": "12", "lengte_cm": "7"}'
WHERE ean = '00733132620142' AND COALESCE(artikelref, '') = ''
  AND NOT EXISTS (SELECT 1 FROM (SELECT artikelref FROM artikelen WHERE artikelref = 'HGB161207') x);

UPDATE artikelen SET artikelref = 'RLT281412', productnaam = 'GORE EXCLUDER Trunk-Ipsilateral Leg 28.5mm x 14.5mm x 12cm', producent = 'Gore', merk = 'EXCLUDER',
    categorie = IF(COALESCE(categorie, '') = '', 'Stentgraft', categorie), specs = '{"diameter_mm": "28.5", "diameter_distaal_mm": "14.5", "lengte_cm": "12"}'
WHERE ean = '00733132622528' AND COALESCE(artikelref, '') = ''
  AND NOT EXISTS (SELECT 1 FROM (SELECT artikelref FROM artikelen WHERE artikelref = 'RLT281412') x);

UPDATE artikelen SET artikelref = 'PLA280300', productnaam = 'GORE EXCLUDER Aortic Extender 28.5mm x 3.3cm', producent = 'Gore', merk = 'EXCLUDER',
    categorie = IF(COALESCE(categorie, '') = '', 'Stentgraft', categorie), specs = '{"diameter_mm": "28.5", "lengte_cm": "3.3"}'
WHERE ean = '00733132618781' AND COALESCE(artikelref, '') = ''
  AND NOT EXISTS (SELECT 1 FROM (SELECT artikelref FROM artikelen WHERE artikelref = 'PLA280300') x);

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0CEB231010', 'GORE EXCLUDER Iliac Branch Component 23mm x 10mm x 10cm', 'CEB231010', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "10", "lengte_cm": "10"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'CEB231010' OR a.ean = 'TIJD0CEB231010');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0CEB231210', 'GORE EXCLUDER Iliac Branch Component 23mm x 12mm x 10cm', 'CEB231210', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "12", "lengte_cm": "10"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'CEB231210' OR a.ean = 'TIJD0CEB231210');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0CEB231410', 'GORE EXCLUDER Iliac Branch Component 23mm x 14.5mm x 10cm', 'CEB231410', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "14.5", "lengte_cm": "10"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'CEB231410' OR a.ean = 'TIJD0CEB231410');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0HGB161007', 'GORE EXCLUDER Internal Iliac Component 16mm x 10mm x 7cm', 'HGB161007', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "16", "diameter_distaal_mm": "10", "lengte_cm": "7"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'HGB161007' OR a.ean = 'TIJD0HGB161007');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0HGB161207', 'GORE EXCLUDER Internal Iliac Component 16mm x 12mm x 7cm', 'HGB161207', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "16", "diameter_distaal_mm": "12", "lengte_cm": "7"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'HGB161207' OR a.ean = 'TIJD0HGB161207');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0HGB161407', 'GORE EXCLUDER Internal Iliac Component 16mm x 14.5mm x 7cm', 'HGB161407', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "16", "diameter_distaal_mm": "14.5", "lengte_cm": "7"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'HGB161407' OR a.ean = 'TIJD0HGB161407');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT231218', 'GORE EXCLUDER Trunk-Ipsilateral Leg 23mm x 12mm x 18cm', 'RLT231218', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "12", "lengte_cm": "18"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT231218' OR a.ean = 'TIJD0RLT231218');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT231412', 'GORE EXCLUDER Trunk-Ipsilateral Leg 23mm x 14.5mm x 12cm', 'RLT231412', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "14.5", "lengte_cm": "12"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT231412' OR a.ean = 'TIJD0RLT231412');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT231414', 'GORE EXCLUDER Trunk-Ipsilateral Leg 23mm x 14.5mm x 14cm', 'RLT231414', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "14.5", "lengte_cm": "14"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT231414' OR a.ean = 'TIJD0RLT231414');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT231416', 'GORE EXCLUDER Trunk-Ipsilateral Leg 23mm x 14.5mm x 16cm', 'RLT231416', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "14.5", "lengte_cm": "16"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT231416' OR a.ean = 'TIJD0RLT231416');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT231418', 'GORE EXCLUDER Trunk-Ipsilateral Leg 23mm x 14.5mm x 18cm', 'RLT231418', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "diameter_distaal_mm": "14.5", "lengte_cm": "18"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT231418' OR a.ean = 'TIJD0RLT231418');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT261218', 'GORE EXCLUDER Trunk-Ipsilateral Leg 26mm x 12mm x 18cm', 'RLT261218', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "26", "diameter_distaal_mm": "12", "lengte_cm": "18"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT261218' OR a.ean = 'TIJD0RLT261218');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT261412', 'GORE EXCLUDER Trunk-Ipsilateral Leg 26mm x 14.5mm x 12cm', 'RLT261412', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "26", "diameter_distaal_mm": "14.5", "lengte_cm": "12"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT261412' OR a.ean = 'TIJD0RLT261412');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT261414', 'GORE EXCLUDER Trunk-Ipsilateral Leg 26mm x 14.5mm x 14cm', 'RLT261414', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "26", "diameter_distaal_mm": "14.5", "lengte_cm": "14"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT261414' OR a.ean = 'TIJD0RLT261414');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT261416', 'GORE EXCLUDER Trunk-Ipsilateral Leg 26mm x 14.5mm x 16cm', 'RLT261416', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "26", "diameter_distaal_mm": "14.5", "lengte_cm": "16"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT261416' OR a.ean = 'TIJD0RLT261416');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT261418', 'GORE EXCLUDER Trunk-Ipsilateral Leg 26mm x 14.5mm x 18cm', 'RLT261418', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "26", "diameter_distaal_mm": "14.5", "lengte_cm": "18"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT261418' OR a.ean = 'TIJD0RLT261418');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT281218', 'GORE EXCLUDER Trunk-Ipsilateral Leg 28.5mm x 12mm x 18cm', 'RLT281218', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "28.5", "diameter_distaal_mm": "12", "lengte_cm": "18"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT281218' OR a.ean = 'TIJD0RLT281218');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT281412', 'GORE EXCLUDER Trunk-Ipsilateral Leg 28.5mm x 14.5mm x 12cm', 'RLT281412', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "28.5", "diameter_distaal_mm": "14.5", "lengte_cm": "12"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT281412' OR a.ean = 'TIJD0RLT281412');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT281414', 'GORE EXCLUDER Trunk-Ipsilateral Leg 28.5mm x 14.5mm x 14cm', 'RLT281414', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "28.5", "diameter_distaal_mm": "14.5", "lengte_cm": "14"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT281414' OR a.ean = 'TIJD0RLT281414');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT281416', 'GORE EXCLUDER Trunk-Ipsilateral Leg 28.5mm x 14.5mm x 16cm', 'RLT281416', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "28.5", "diameter_distaal_mm": "14.5", "lengte_cm": "16"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT281416' OR a.ean = 'TIJD0RLT281416');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT281418', 'GORE EXCLUDER Trunk-Ipsilateral Leg 28.5mm x 14.5mm x 18cm', 'RLT281418', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "28.5", "diameter_distaal_mm": "14.5", "lengte_cm": "18"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT281418' OR a.ean = 'TIJD0RLT281418');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT311413', 'GORE EXCLUDER Trunk-Ipsilateral Leg 31mm x 14.5mm x 13cm', 'RLT311413', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "31", "diameter_distaal_mm": "14.5", "lengte_cm": "13"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT311413' OR a.ean = 'TIJD0RLT311413');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT311415', 'GORE EXCLUDER Trunk-Ipsilateral Leg 31mm x 14.5mm x 15cm', 'RLT311415', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "31", "diameter_distaal_mm": "14.5", "lengte_cm": "15"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT311415' OR a.ean = 'TIJD0RLT311415');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT311417', 'GORE EXCLUDER Trunk-Ipsilateral Leg 31mm x 14.5mm x 17cm', 'RLT311417', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "31", "diameter_distaal_mm": "14.5", "lengte_cm": "17"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT311417' OR a.ean = 'TIJD0RLT311417');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0RLT351414', 'GORE EXCLUDER Trunk-Ipsilateral Leg 35mm x 14.5mm x 14cm', 'RLT351414', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "35", "diameter_distaal_mm": "14.5", "lengte_cm": "14"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'RLT351414' OR a.ean = 'TIJD0RLT351414');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0PLA230300', 'GORE EXCLUDER Aortic Extender 23mm x 3.3cm', 'PLA230300', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "23", "lengte_cm": "3.3"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'PLA230300' OR a.ean = 'TIJD0PLA230300');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0PLA260300', 'GORE EXCLUDER Aortic Extender 26mm x 3.3cm', 'PLA260300', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "26", "lengte_cm": "3.3"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'PLA260300' OR a.ean = 'TIJD0PLA260300');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0PLA280300', 'GORE EXCLUDER Aortic Extender 28.5mm x 3.3cm', 'PLA280300', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "28.5", "lengte_cm": "3.3"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'PLA280300' OR a.ean = 'TIJD0PLA280300');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0PLA320400', 'GORE EXCLUDER Aortic Extender 32mm x 4.5cm', 'PLA320400', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "32", "lengte_cm": "4.5"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'PLA320400' OR a.ean = 'TIJD0PLA320400');

INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype, producent, merk, prijs, lot_tracking, specs)
SELECT 'TIJD0PLA360400', 'GORE EXCLUDER Aortic Extender 36mm x 4.5cm', 'PLA360400', 'Stentgraft', 'Handmatig', 'Gore', 'EXCLUDER', 0, 'automatisch', '{"diameter_mm": "36", "lengte_cm": "4.5"}' FROM DUAL
WHERE EXISTS (SELECT 1 FROM artikelen g WHERE g.producent = 'Gore' AND g.merk = 'EXCLUDER') AND NOT EXISTS (SELECT 1 FROM artikelen a WHERE a.artikelref = 'PLA360400' OR a.ean = 'TIJD0PLA360400');

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('071_gore_excluder_catalogus_aanvullen.sql');
