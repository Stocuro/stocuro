-- Migratie 075 (v1.1.31): tweestapsverificatie (TOTP) met een
-- authenticator-app (bijv. Microsoft Authenticator). Standaard uit; een
-- beheerder zet het aan in Gebruikers. Zie includes/tweestap.php.

ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_geheim VARCHAR(64) NULL;

ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_actief TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_laatste_stap BIGINT NULL;

ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_herstelcodes TEXT NULL;

ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_ingesteld_op DATETIME NULL;

-- Apparaten die na een geldige code 30 dagen geen code meer vragen.
-- Alleen een hash van het token staat hier; het token zelf zit in een cookie.
CREATE TABLE IF NOT EXISTS vertrouwde_apparaten (
  id INT PRIMARY KEY AUTO_INCREMENT,
  gebruiker_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  omschrijving VARCHAR(150) NULL,
  aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  verloopt_op DATETIME NOT NULL,
  UNIQUE KEY uniq_token (token_hash),
  INDEX idx_gebruiker (gebruiker_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO app_instellingen (sleutel, waarde) VALUES ('tweestap_modus', 'uit');

INSERT IGNORE INTO schema_migrations (migratie) VALUES ('075_tweestapsverificatie.sql');
