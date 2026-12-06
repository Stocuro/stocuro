<?php
/**
 * Overgangsfase V2 (stap 1b t/m 1d): klopt product_plek (gelezen via
 * plekVan()) nog met de V1-opslag (kolommen min_/max_/locatie_<slot> op
 * artikelen en artikel_locatie_extra)? Elke schrijfactie gaat naar beide;
 * een verschil betekent dat iets buiten includes/plekken.php om schrijft.
 *
 *   docker exec stocuro-app-1 php tests/plekken_sync.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/plekken.php';

/** @return list<string> verschillen */
function plekSyncVerschillen(): array {
    plekCacheLegen();
    $verschillen = [];
    $pdo = db();
    foreach (PLEK_VASTE_SLOTS as $slot) {
        $locatie = locatieNaamVoorSlot($slot);
        if ($locatie === null) continue;
        foreach ($pdo->query("SELECT ean, min_$slot AS mi, max_$slot AS ma, locatie_$slot AS k FROM artikelen") as $r) {
            $v1 = ['min' => (int) $r['mi'], 'max' => (int) $r['ma'], 'kast' => (string) ($r['k'] ?? '')];
            $v2 = plekVanEan((string) $r['ean'], $locatie);
            if ($v1 != $v2) $verschillen[] = "{$r['ean']} @ $locatie: V1 " . json_encode($v1, JSON_UNESCAPED_UNICODE) . ' V2 ' . json_encode($v2, JSON_UNESCAPED_UNICODE);
        }
    }
    foreach ($pdo->query('SELECT ale.ean, le.naam, ale.min_aantal, ale.max_aantal, ale.kastlocatie FROM artikel_locatie_extra ale JOIN locaties_extra le ON le.id = ale.locatie_extra_id') as $r) {
        $v1 = ['min' => (int) $r['min_aantal'], 'max' => (int) $r['max_aantal'], 'kast' => (string) ($r['kastlocatie'] ?? '')];
        $v2 = plekVanEan((string) $r['ean'], (string) $r['naam']);
        if ($v1 != $v2) $verschillen[] = "{$r['ean']} @ {$r['naam']}: V1 " . json_encode($v1, JSON_UNESCAPED_UNICODE) . ' V2 ' . json_encode($v2, JSON_UNESCAPED_UNICODE);
    }
    // Plekken op extra locaties zonder V1-rij.
    foreach ($pdo->query("SELECT p.ean, p.locatie_sleutel FROM product_plek p WHERE p.locatie_sleutel LIKE 'extra\\_%'
                          AND NOT EXISTS (SELECT 1 FROM artikel_locatie_extra ale WHERE ale.ean = p.ean AND CONCAT('extra_', ale.locatie_extra_id) = p.locatie_sleutel)") as $r) {
        $verschillen[] = "{$r['ean']} @ {$r['locatie_sleutel']}: alleen in product_plek";
    }
    return $verschillen;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $v = plekSyncVerschillen();
    echo $v ? count($v) . " verschil(len):\n" . implode("\n", array_slice($v, 0, 40)) . "\n" : "GELIJK: product_plek klopt met de V1-opslag\n";
    exit($v ? 1 : 0);
}
