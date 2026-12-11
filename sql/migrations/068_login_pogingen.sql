-- Migratie 068 (v1.1.14): mislukte inlogpogingen, om raden van wachtwoorden
-- te begrenzen (5 per account / 30 per IP-adres per 15 minuten). Zie
-- includes/beveiliging.php. Rijen ouder dan een dag worden vanzelf opgeruimd.
CREATE TABLE IF NOT EXISTS login_pogingen (
  id INT NOT NULL AUTO_INCREMENT,
  account VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  tijdstip DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_lp_account (account, tijdstip),
  KEY idx_lp_ip (ip, tijdstip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('068_login_pogingen.sql');
