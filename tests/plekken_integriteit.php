<?php
/**
 * Klopt de opslag van plekken, kasten en voorraad per kast (V2)?
 *   - per product per locatie precies één vaste kast (als er plekken zijn);
 *   - hooguit één plek zonder kast per product per locatie;
 *   - elke kast van een plek hoort bij dezelfde locatie;
 *   - elke plek hoort bij een bestaand product en een bestaande locatie;
 *   - elke boeking met een kast: de kast hoort bij de locatie van de boeking;
 *   - kasten onder een kar: de kar ligt op dezelfde locatie en hangt zelf nergens onder.
 *
 *   docker exec stocuro-app-1 php tests/plekken_integriteit.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

/** @return list<string> problemen */
function plekIntegriteitProblemen(): array {
    $pdo = db();
    $controles = [
        'geen of meer dan één vaste kast' => "SELECT ean, locatie_sleutel, SUM(is_vast) v FROM product_plek GROUP BY ean, locatie_sleutel HAVING v <> 1",
        'meer dan één plek zonder kast' => "SELECT ean, locatie_sleutel, COUNT(*) n FROM product_plek WHERE kast_id IS NULL GROUP BY ean, locatie_sleutel HAVING n > 1",
        'kast op een andere locatie dan de plek' => "SELECT p.ean, p.locatie_sleutel, k.locatie_sleutel FROM product_plek p JOIN kasten k ON k.id = p.kast_id WHERE k.locatie_sleutel <> p.locatie_sleutel",
        'plek van een onbekend product' => "SELECT p.ean FROM product_plek p LEFT JOIN artikelen a ON a.ean = p.ean WHERE a.ean IS NULL",
        'plek op een onbekende locatie' => "SELECT p.ean, p.locatie_sleutel FROM product_plek p LEFT JOIN locaties l ON l.sleutel = p.locatie_sleutel WHERE l.id IS NULL",
        'boeking in een kast van een andere locatie' => "SELECT t.id FROM transactielog t JOIN kasten k ON k.id = t.kast_id JOIN locaties l ON l.naam = t.locatie WHERE k.locatie_sleutel <> l.sleutel",
        'kar op een andere locatie of zelf onder een kar' => "SELECT k.naam FROM kasten k JOIN kasten o ON o.id = k.ouder_id WHERE o.locatie_sleutel <> k.locatie_sleutel OR o.ouder_id IS NOT NULL",
    ];
    $problemen = [];
    foreach ($controles as $naam => $sql) {
        $rijen = $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
        if ($rijen) $problemen[] = "$naam: " . count($rijen) . ' (bijv. ' . implode(' / ', $rijen[0]) . ')';
    }
    return $problemen;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $p = plekIntegriteitProblemen();
    echo $p ? count($p) . " probleem/problemen:\n" . implode("\n", $p) . "\n" : "IN ORDE: plekken, kasten en voorraad per kast kloppen\n";
    exit($p ? 1 : 0);
}
