-- v1.0.78: daadwerkelijke scans per scanronde (Leaderboard / Team).
-- Eén rij per geslaagde scanronde: wie, wat voor soort actie, waar en
-- hoeveel barcodes er gescand zijn (een doosbarcode telt als één scan;
-- personeelspas en onleesbare regels tellen niet mee). Zie
-- includes/scanaccount.php::pasScanrondeToe() en
-- includes/api_helpers.php::jsonResponse().
CREATE TABLE IF NOT EXISTS scan_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tijdstempel DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  gebruiker_naam VARCHAR(100) NOT NULL,
  soort VARCHAR(30) NOT NULL,
  locatie VARCHAR(100) NULL,
  aantal_scans INT NOT NULL,
  bron VARCHAR(20) NOT NULL DEFAULT 'scan',
  INDEX idx_scan_log_tijd (tijdstempel),
  INDEX idx_scan_log_naam (gebruiker_naam)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO schema_migrations (migratie) VALUES ('055_scan_log.sql');
