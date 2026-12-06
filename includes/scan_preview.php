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
    $uit = [];
    foreach ($regels as $i => $ruw) {
        $line = trim($ruw, "\" \t\r\0\x0B");
        if ($line === '') continue;
        if (isset($passen[$line])) { $uit[] = ['i' => $i, 'line' => $line, 'type' => 'pas']; continue; }
        $split = splitsBekendOnbekend([$line]);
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
        $uit[] = [
            'i' => $i, 'line' => $line, 'type' => 'product', 'ean' => $ean, 'naam' => $a['naam'],
            'hoeveelheid' => (int) $a['hoeveelheid'], 'lot' => $item['parsed']['lot'] ?? null,
            'vervaldatum' => $vervalSql ? date('d-m-Y', strtotime($vervalSql)) : null, 'dagen' => $dagen,
            'opLocatie' => ($locatie !== '' && $voorraadCache[$ean] !== null) ? (int) $voorraadCache[$ean] : null,
        ];
    }
    return ['regels' => $uit];
}
