-- =====================================================================
-- 045_scanaccount_personeelsnummer.sql
-- Gedeelde scanplek: op een vaste werkplek is standaard het scanaccount
-- 'stocuro' ingelogd (geen bestaand persoon). Wie daar scant, scant in
-- elke scanronde ook zijn/haar personeelspas (barcode = personeelsnummer);
-- de boeking komt dan op naam van die persoon. Zie includes/scanaccount.php.
--
--   users.personeelsnummer: uniek, optioneel (NULL = geen pas).
--   users.is_scanaccount:   het gedeelde account. Gratis (telt niet als
--                           licentie -- de pashouder moet wél een geldige
--                           licentie hebben), alleen de scanschermen, geen
--                           beheer. Niet via het Gebruikers-scherm aan te
--                           maken of om te zetten.
--
-- Het account zelf: inlognaam 'stocuro', wachtwoord 'stocuro' (op verzoek;
-- aan te passen via Beheer -> Gebruikers -> Wachtwoord resetten).
-- rol 'bekijker': houdt het buiten specialist/laborant-keuzelijsten,
-- leaderboard en teamoverzicht.
-- IF NOT EXISTS / NOT EXISTS: sql/herstel_ontbrekende_tabellen.sql maakt
-- de kolommen ook zelf aan.
-- =====================================================================

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS personeelsnummer VARCHAR(50) NULL AFTER email,
  ADD COLUMN IF NOT EXISTS is_scanaccount TINYINT(1) NOT NULL DEFAULT 0 AFTER is_beheerder,
  ADD UNIQUE KEY IF NOT EXISTS uniq_personeelsnummer (personeelsnummer);

INSERT INTO users (naam, email, wachtwoord_hash, rol, is_beheerder, is_scanaccount, licentie_vrij, licentie_geblokkeerd, taal)
SELECT 'Stocuro (scanaccount)', 'stocuro', '$2y$10$vn/DJEx4hMvNQpHJQsPeyO2bCWY6FvCZNYX54LFR97ic0sa.d5SP2', 'bekijker', 0, 1, 0, 0, 'nl'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE is_scanaccount = 1 OR email = 'stocuro');

INSERT INTO schema_migrations (migratie) VALUES ('045_scanaccount_personeelsnummer.sql');
