<?php
/**
 * Hertellen (v1.0.79): één product op één locatie opnieuw tellen, bv.
 * omdat er in het werkproces iets niet gescand is. De laborant scant alle
 * exemplaren van dat product die op die locatie liggen; Stocuro vergelijkt
 * per lot met de systeemvoorraad en boekt het verschil als 'Telling: tekort'
 * (mist) of 'Telling: overschot' (meer gevonden), met opmerking
 * "Hertelling door ...". Twee stappen, zelfde scanblok:
 *   1. hertellingVoorbeeld(): niets opslaan, alleen per lot tonen wat er
 *      zou veranderen;
 *   2. verwerkHertelling(): opnieuw berekenen en boeken in één transactie.
 *
 * Verschil met de kastcontrole (includes/telling.php): daar telt alles wat
 * in een kast hoort. Hier telt alleen dit ene product, over de HELE locatie
 * (de voorraad wordt per locatie bijgehouden, niet per kast -- een product
 * dat in twee kasten van dezelfde ruimte ligt, scan je in beide kasten).
 * Barcodes van andere producten en onbekende barcodes tellen niet mee en
 * worden teruggemeld; er worden geen producten aangemaakt.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/transacties.php';
require_once __DIR__ . '/telling.php';
require_once __DIR__ . '/audit.php';

/**
 * Gedeelde berekening voor voorbeeld en verwerken.
 * @return array success/lotOntbrekend + regels per lot
 */
function hertellingBereken(string $ean, string $locatie, string $gs1RawBlock, array $lotInvoer = []): array {
    if (!in_array($locatie, actieveLocatieNamen(), true)) throw new RuntimeException('Onbekende of inactieve locatie');
    $artikelen = artikelenMap();
    $artikel = $artikelen[$ean] ?? null;
    if ($artikel === null) throw new RuntimeException('Product niet gevonden');
    if (magazijnOnbeperktOp($ean, $locatie, (string) $artikel['besteltype'])) {
        throw new RuntimeException('Deze voorraad wordt door Logistiek beheerd en hoeft niet geteld te worden');
    }

    $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
    $split = splitsBekendOnbekend($lines);
    $eigen = [];
    $andere = [];
    foreach ($split['bekend'] as $item) {
        if ((string) $item['artikel']['ean'] === $ean) {
            $eigen[] = $item + ['effectieveLocatie' => $locatie];
        } else {
            $n = (string) $item['artikel']['naam'];
            $andere[$n] = ($andere[$n] ?? 0) + 1;
        }
    }
    $onbekend = count($split['onbekend']);

    $lotUitkomst = losLottenOp($eigen, true, $lotInvoer);
    if (!empty($lotUitkomst['lotProblemen'])) {
        return ['success' => false, 'lotOntbrekend' => true, 'lotProblemen' => $lotUitkomst['lotProblemen']];
    }

    $geteldPerLot = [];
    foreach ($lotUitkomst['resolved'] as $item) {
        $sleutel = tellingLotSleutel($ean, $item['lot'], $item['expirySql']);
        $geteldPerLot[$sleutel] ??= ['lot' => $item['lot'], 'vervaldatumSql' => $item['expirySql'], 'aantal' => 0,
            'gs1Raw' => trim((string) ($item['line'] ?? '')) ?: null];
        $geteldPerLot[$sleutel]['aantal'] += (int) $item['artikel']['hoeveelheid'];
    }
    $systeemPerLot = [];
    foreach (voorraadLot() as $r) {
        if ((string) $r['ean'] !== $ean || $r['locatie'] !== $locatie || (int) $r['huidig'] === 0) continue;
        $sleutel = tellingLotSleutel($ean, $r['lot'], $r['vervaldatum_sql']);
        $systeemPerLot[$sleutel] = ['lot' => $r['lot'], 'vervaldatumSql' => $r['vervaldatum_sql'], 'aantal' => (int) $r['huidig']];
    }

    $regels = [];
    foreach (array_unique(array_merge(array_keys($systeemPerLot), array_keys($geteldPerLot))) as $sleutel) {
        $bron = $systeemPerLot[$sleutel] ?? $geteldPerLot[$sleutel];
        $systeem = $systeemPerLot[$sleutel]['aantal'] ?? 0;
        $geteld = $geteldPerLot[$sleutel]['aantal'] ?? 0;
        $regels[] = [
            'lot' => $bron['lot'], 'vervaldatumSql' => $bron['vervaldatumSql'],
            'vervaldatum' => $bron['vervaldatumSql'] ? date('d-m-Y', strtotime($bron['vervaldatumSql'])) : null,
            'systeem' => $systeem, 'geteld' => $geteld, 'verschil' => $geteld - $systeem,
            'gs1Raw' => $geteldPerLot[$sleutel]['gs1Raw'] ?? null,
        ];
    }
    usort($regels, fn($a, $b) => [$a['vervaldatumSql'] ?? '9999', $a['lot'] ?? ''] <=> [$b['vervaldatumSql'] ?? '9999', $b['lot'] ?? '']);

    $andereLijst = [];
    foreach ($andere as $naam => $n) $andereLijst[] = ['naam' => $naam, 'aantal' => $n];

    return [
        'success' => true,
        'ean' => $ean, 'naam' => $artikel['productnaam'], 'locatie' => $locatie,
        'kastlocatie' => artikelKastlocatie($artikel, $locatie),
        'regels' => $regels,
        'systeemTotaal' => array_sum(array_column($regels, 'systeem')),
        'geteldTotaal' => array_sum(array_column($regels, 'geteld')),
        'andereProducten' => $andereLijst,
        'onbekend' => $onbekend,
        'prijs' => (float) $artikel['prijs'],
    ];
}

/** Stap 1: niets opslaan. Telt niet als scanronde (geen pasScanrondeToe() in het voorbeeld). */
function hertellingVoorbeeld(string $ean, string $locatie, string $gs1RawBlock, array $lotInvoer = []): array {
    return hertellingBereken($ean, $locatie, $gs1RawBlock, $lotInvoer);
}

function verwerkHertelling(string $ean, string $locatie, string $gs1RawBlock, string $gebruikerNaam, array $lotInvoer = []): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = hertellingBereken($ean, $locatie, $gs1RawBlock, $lotInvoer);
        if (empty($r['success'])) { $pdo->rollBack(); return $r; }
        $tijdstempel = date('Y-m-d H:i:s');
        $batchId = nieuweBatchId(); // één scanactie in Recente transacties
        $verwerkt = 0;
        foreach ($r['regels'] as $l) {
            if ($l['verschil'] === 0) continue;
            $type = $l['verschil'] > 0 ? 'Telling: overschot' : 'Telling: tekort';
            $lotTekst = ($l['lot'] !== null || $l['vervaldatumSql'] !== null)
                ? ' (lot: ' . ($l['lot'] ?? '-') . ', vervaldatum: ' . ($l['vervaldatumSql'] ?? '-') . ')' : '';
            insertTransactieRegel($tijdstempel, $ean, $l['lot'], $l['vervaldatumSql'], $locatie, $type, abs($l['verschil']),
                $r['prijs'], null, null, "Hertelling door $gebruikerNaam: systeem {$l['systeem']}, geteld {$l['geteld']}$lotTekst.",
                $l['verschil'] > 0 ? $l['gs1Raw'] : null, $r['naam'], $gebruikerNaam, $batchId);
            $verwerkt++;
        }
        logControle([$ean], $locatie, $gebruikerNaam, 'hertelling', $tijdstempel);
        logAudit($gebruikerNaam, 'Hertelling', 'artikel', $ean,
            "Locatie $locatie: systeem {$r['systeemTotaal']}, geteld {$r['geteldTotaal']}, $verwerkt correctie(s)");
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return $r + ['verwerkt' => $verwerkt];
}
