-- =====================================================================
-- 053_kasten.sql
-- Kasten die vooraf zijn aangemaakt onder Beheer -> Locaties, nog voordat
-- er producten in liggen. Een kast bestond tot nu toe alleen als
-- kastlocatie-waarde op een product; een lege kast kon dus niet bestaan.
-- Zo kun je een kast eerst aanmaken en daarna met Inventarisatie vullen.
-- locatie_sleutel: zelfde vorm als kast_tellingen ('ik', 'berging',
-- 'extra_<id>', ...), zie locatieSleutel() in includes/locaties.php.
-- =====================================================================

CREATE TABLE IF NOT EXISTS kasten (
  id INT PRIMARY KEY AUTO_INCREMENT,
  locatie_sleutel VARCHAR(30) NOT NULL,
  naam VARCHAR(100) NOT NULL,
  aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_locatie_naam (locatie_sleutel, naam)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO schema_migrations (migratie) VALUES ('053_kasten.sql');
