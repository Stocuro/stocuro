-- =====================================================================
-- 052_order_ontvangsten.sql
-- Welke Ontvangst-scan (transactielog-regel) hoeveel stuks op welke order
-- heeft afgeboekt (updateOrdersWithFIFO() in includes/orders.php). Nodig
-- om een verwijderde of verlaagde ontvangst precies terug te draaien:
-- anders bleef een order op "Volledig ontvangen" staan terwijl de scan
-- niet meer bestaat. Geen foreign keys: de transactielog-regel wordt
-- verwijderd door verwijderTransactieRegel(), die ook deze rijen opruimt.
-- =====================================================================

CREATE TABLE IF NOT EXISTS order_ontvangsten (
  id INT PRIMARY KEY AUTO_INCREMENT,
  transactielog_id INT NOT NULL,
  order_id INT NOT NULL,
  aantal INT NOT NULL,
  aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_transactielog (transactielog_id),
  INDEX idx_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO schema_migrations (migratie) VALUES ('052_order_ontvangsten.sql');
