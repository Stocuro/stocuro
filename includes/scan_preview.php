<?php
/** Live scanlijst (v1.0.80), zie api/scan_preview.php. */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/transacties.php';
require_once __DIR__ . '/voorraad.php';

function scanPreview(array $regels, string $locatie): array {
    $passen = array_flip(array_map('strval', db()->query('SELECT personeelsnummer FROM users WHERE personeelsnummer IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)));
    $vandaag = new DateTime('today');
    $voorraadCache = [];
    $verwachtCache = [];
    $uit = [];
    foreach ($regels as $i => $ruw) {
        $line = trim($ruw, "\" \t\r\0\x0B");
        if ($line === '') continue;
        if (isset($passen[$line])) { $uit[] = ['i' => $i, 'line' => $line, 'type' => 'pas']; continue; }
        $split = splitsBekendOnbekend([$line], false); // voorbeeld: niets vastleggen
        if (!$split['bekend']) {
            $p = $split['onbekend'][0]['parsed'] ?? ['ean' => ''];
            $uit[] = ['i' => $i, 'line' => $line, 'type' => 'onbekend', 'ean' => $p['ean'] ?? ''];
            continue;
        }
        $item = $split['bekend'][0];
        $a = $item['artikel'];
        $ean = (string) $a['ean'];
        $vervalSql = gs1ExpiryToSqlDate($item['parsed']['expiry'] ?? null);
        $dagen = null;
        if ($vervalSql) $dagen = (int) $vandaag->diff(new DateTime($vervalSql))->format('%r%a');
        if ($locatie !== '' && !array_key_exists($ean, $voorraadCache)) {
            // Magazijn beheerd door Logistiek (migratie 048): voorraad van
            // Automatisch-producten wordt daar niet bijgehouden -> geen melding.
            $voorraadCache[$ean] = magazijnOnbeperktOp($ean, $locatie) ? null : scanLocatieVoorraad($ean, $locatie, huidigeVoorraadPerLocatie($ean));
        }
        // Onvolledige scan (v1.1.8): lot of vervaldatum ontbreekt terwijl dit
        // product die normaal wel heeft. Lot: zie isLotVerwacht(). Vervaldatum:
        // als het product ooit met een vervaldatum is geboekt. Zo piept een
        // product zonder datum (bijv. handschoenen) nooit.
        if (!isset($verwachtCache[$ean])) {
            $st = db()->prepare('SELECT 1 FROM transactielog WHERE ean = :ean AND vervaldatum IS NOT NULL LIMIT 1');
            $st->execute([':ean' => $ean]);
            $verwachtCache[$ean] = ['lot' => isLotVerwacht($ean), 'vervaldatum' => (bool) $st->fetchColumn(), 'viaDoos' => lotViaDoos($ean)];
        }
        $zonderLot = trim((string) ($item['parsed']['lot'] ?? '')) === '';
        // v1.1.17: lot via de doos -> een los stuk (1 stuk per scan) zonder
        // lot/datum is normaal, geen foutsignaal. Een doosscan zonder lot
        // (hoeveelheid > 1) blijft wel onvolledig.
        $losStukViaDoos = $verwachtCache[$ean]['viaDoos'] && (int) $a['hoeveelheid'] === 1;
        $mist = [];
        if (!$losStukViaDoos) {
            if ($verwachtCache[$ean]['lot'] && $zonderLot) $mist[] = 'lot';
            // v1.1.34: alleen het jaar gescand: de maand wordt bij indienen gevraagd.
            if ($verwachtCache[$ean]['vervaldatum'] && !$vervalSql && empty($item['parsed']['vervalJaar'])) $mist[] = 'vervaldatum';
        }
        $uit[] = [
            'i' => $i, 'line' => $line, 'type' => 'product', 'ean' => $ean, 'naam' => $a['naam'], 'mist' => $mist,
            // v1.1.13: lot verplicht (bijv. implantaat) -> geen "oudste lot"-label, blijft rood.
            'lotVerplicht' => in_array('lot', $mist, true) && lotAltijdVerplicht($ean),
            // v1.1.17: los stuk van een product met lot via de doos, zonder lot.
            'lotViaDoos' => $losStukViaDoos && $zonderLot,
            'hoeveelheid' => (int) $a['hoeveelheid'], 'lot' => $item['parsed']['lot'] ?? null,
            'vervaldatum' => $vervalSql ? date('d-m-Y', strtotime($vervalSql)) : null, 'dagen' => $dagen,
            'vervalJaar' => $item['parsed']['vervalJaar'] ?? null,
            'opLocatie' => ($locatie !== '' && $voorraadCache[$ean] !== null) ? (int) $voorraadCache[$ean] : null,
        ];
    }
    return ['regels' => $uit];
}
