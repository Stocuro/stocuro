-- =====================================================================
-- 046_kast_tellingen.sql
-- "Voorraadtellingen verschuldigd" per KAST binnen een locatie i.p.v. per
-- hele locatie. Een kastnaam is alleen uniek binnen zijn locatie (Kast 1
-- op de IV-kamer is niet Kast 1 op de Hybride OK), dus de sleutel is
-- locatie + kast. locatie_sleutel is het vaste slot ('ik', 'hybok',
-- 'berging', ...) of 'extra_<id>' -- niet de naam, zodat hernoemen van een
-- locatie de teldata niet kwijtraakt.
--
-- Gezet door een kast-telling (kastcontrole of inventarisatie van één
-- kast, includes/telling.php::verwerkTelling()). Een telling van de hele
-- locatie (locatie_instellingen/locaties_extra.laatst_geteld_op) geldt voor
-- al haar kasten, zie getKastcontroleTaken() in includes/taken.php.
-- =====================================================================

CREATE TABLE IF NOT EXISTS kast_tellingen (
  id INT PRIMARY KEY AUTO_INCREMENT,
  locatie_sleutel VARCHAR(30) NOT NULL,
  kastlocatie VARCHAR(100) NOT NULL,
  laatst_geteld_op DATETIME NOT NULL,
  UNIQUE KEY uniq_locatie_kast (locatie_sleutel, kastlocatie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO schema_migrations (migratie) VALUES ('046_kast_tellingen.sql');
