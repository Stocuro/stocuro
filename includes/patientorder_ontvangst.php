<?php
/**
 * Patiëntgebonden bestellingen ontvangen bij Goederenontvangst (v1.1.10).
 * Een patiëntorder = alle regels met hetzelfde aanvraag_id, of één losse
 * patiëntgebonden bestelling ('los-<id>'). De lijst toont orders waarvan nog
 * iets binnen moet komen; kies je er een, dan gaat elke scan naar de regel met
 * hetzelfde product (alles of niets) en wordt geboekt op de locatie die bij
 * Goederenontvangst is gekozen. Zie api/patientorder_ontvangst.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/procedure_catalogus.php';
require_once __DIR__ . '/patientorder_retour.php';

/** Orders met nog openstaande regels (aangevraagd/besteld, of nog niet alles binnen). */
function getPatientordersVoorOntvangst(): array {
    $rijen = db()->query("SELECT e.id, COALESCE(e.aanvraag_id, CONCAT('los-', e.id)) AS sleutel, e.aanvraag_id, e.ordernummer, e.behandeling_op, e.patientnummer, e.procedure_type, e.specialist, e.tijdstempel,
                                 e.status, e.ean, COALESCE(e.aantal_aangevraagd, e.hoeveelheid) AS gevraagd, COALESCE(a.artikelref, e.artikelomschrijving) AS label,
                                 (SELECT COUNT(*) FROM eenmalige_bestelling_items i WHERE i.eenmalige_bestelling_id = e.id AND i.onbekend = 0) AS binnen
                          FROM eenmalige_bestellingen e LEFT JOIN artikelen a ON a.ean = e.ean
                          WHERE e.status IN ('Aangevraagd', 'Besteld', 'Ontvangen') ORDER BY e.tijdstempel DESC, e.id")->fetchAll();
    $orders = [];
    foreach ($rijen as $r) {
        $open = in_array($r['status'], ['Aangevraagd', 'Besteld'], true) || (int) $r['binnen'] < (int) $r['gevraagd'];
        $k = $r['sleutel'];
        $orders[$k] ??= ['sleutel' => $k, 'aanvraagId' => $r['aanvraag_id'], 'ordernummer' => $r['ordernummer'], 'behandelingOp' => $r['behandeling_op'], 'patientnummer' => $r['patientnummer'] ?: null, 'procedure' => $r['procedure_type'],
            'specialist' => $r['specialist'], 'datum' => $r['tijdstempel'], 'regels' => 0, 'openRegels' => 0, 'gevraagd' => 0, 'binnen' => 0, 'inhoud' => []];
        $o = &$orders[$k];
        $o['regels']++;
        if ($open) $o['openRegels']++;
        $o['gevraagd'] += (int) $r['gevraagd'];
        $o['binnen'] += min((int) $r['binnen'], (int) $r['gevraagd']);
        $o['inhoud'][] = (string) $r['label'];
        if ($r['tijdstempel'] < $o['datum']) $o['datum'] = $r['tijdstempel'];
        unset($o);
    }
    $uit = array_values(array_filter($orders, fn($o) => $o['openRegels'] > 0));
    foreach ($uit as &$o) $o['inhoud'] = implode(', ', $o['inhoud']);
    return $uit;
}

/** Regels van de order: [omschrijving, ref, ean, aangevraagd, ontvangen, compleet]. */
function getPatientorderOntvangstDetail(string $sleutel): array {
    if (!str_starts_with($sleutel, 'los-')) return getEenmaligeAanvraag($sleutel);
    $ids = patientorderBestellingIds($sleutel);
    if (!$ids) return ['error' => 'Patiëntorder niet gevonden'];
    $st = db()->prepare('SELECT e.*, a.artikelref, a.productnaam FROM eenmalige_bestellingen e LEFT JOIN artikelen a ON a.ean = e.ean WHERE e.id = ?');
    $st->execute([$ids[0]]);
    $r = $st->fetch();
    $binnen = aanvraagOntvangenPerRegel([$ids[0]])[$ids[0]] ?? 0;
    $gevraagd = (int) ($r['aantal_aangevraagd'] ?? $r['hoeveelheid']);
    $regel = ['id' => (int) $r['id'], 'omschrijving' => $r['productnaam'] ?: $r['artikelomschrijving'], 'ref' => (string) ($r['artikelref'] ?? ''),
        'ean' => $r['ean'], 'tijdelijkeEan' => $r['ean'] !== null && isTijdelijkeEan((string) $r['ean']), 'aangevraagd' => $gevraagd,
        'ontvangen' => $binnen, 'status' => $r['status'], 'compleet' => $binnen >= $gevraagd && $binnen > 0];
    return ['aanvraag_id' => null, 'sleutel' => $sleutel, 'ordernummer' => $r['ordernummer'] ?? null, 'patientnummer' => ($r['patientnummer'] ?? '') ?: null, 'procedure' => $r['procedure_type'], 'specialist' => $r['specialist'],
        'besteller' => $r['besteller'], 'opmerking' => $r['opmerking'], 'tijdstempel' => $r['tijdstempel'], 'regels' => [$regel],
        'aangevraagd' => $gevraagd, 'ontvangen' => min($binnen, $gevraagd), 'compleet' => $regel['compleet'], 'besteld' => $r['status'] !== 'Aangevraagd' ? 1 : 0];
}

/** Scans ontvangen op deze order, geboekt op $locatie. */
function verwerkPatientorderOntvangst(string $sleutel, string $gs1RawBlock, string $locatie, string $door, array $omschrijvingen = [], array $lotloos = []): array {
    if (trim($locatie) === '') return ['success' => false, 'error' => 'Kies de locatie waar het binnenkomt.'];
    // v1.1.21: onbekende barcodes zoals bij Ontvangst. Eerst een omschrijving
    // vragen; daarna krijgen ze een product (besteltype Eenmalig) en worden
    // ze gewoon ontvangen. Alles of niets: wordt de ontvangst geweigerd
    // (bijv. product hoort niet bij de order), dan ook geen nieuw product.
    $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $gs1RawBlock)), fn($l) => $l !== ''));
    $onbekend = $lines ? splitsBekendOnbekend($lines, false)['onbekend'] : [];
    if (!$onbekend) return verwerkPatientorderOntvangstRegels($sleutel, $gs1RawBlock, $locatie, $door);
    $ontbrekend = ontbrekendeOmschrijvingen($onbekend, $omschrijvingen);
    if ($ontbrekend) return ['success' => false, 'onbekend' => true, 'onbekendeRegels' => $ontbrekend, 'verwerkt' => 0];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $gemaakt = maakPatientorderArtikelen($onbekend, $omschrijvingen, $door, $lotloos);
        if ($gemaakt['nogOnbekend']) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Niets geboekt: geen bruikbare barcode in ' . implode('; ', array_map(fn($i) => substr($i['line'], 0, 40), $gemaakt['nogOnbekend'])) . '.'];
        }
        $r = verwerkPatientorderOntvangstRegels($sleutel, $gs1RawBlock, $locatie, $door, array_values(array_unique(array_map(fn($b) => $b['artikel']['ean'], $gemaakt['nieuwBekend']))));
        if (empty($r['success'])) { $pdo->rollBack(); return $r; }
        loggeOnbekendeScans($onbekend, $omschrijvingen, $locatie, 'Patiëntgebonden bestelling', $door);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError('PATIENTORDER_ONTVANGST', $sleutel, $e->getMessage());
        return ['success' => false, 'error' => 'Ontvangen mislukt, er is niets geboekt: ' . $e->getMessage()];
    }
    if (function_exists('plekCacheLegen')) plekCacheLegen();
    return $r + ['nieuweProducten' => count($gemaakt['nieuwBekend'])];
}

/** De ontvangst zelf, als alle barcodes bekend zijn (zie hierboven). */
function verwerkPatientorderOntvangstRegels(string $sleutel, string $gs1RawBlock, string $locatie, string $door, array $nieuweEans = []): array {
    if (!str_starts_with($sleutel, 'los-')) {
        $r = verwerkAanvraagOntvangst($sleutel, $gs1RawBlock, $door, $locatie, $nieuweEans);
        if (!empty($r['success'])) $r['detail'] = $r['aanvraag'];
        return $r;
    }
    // Losse bestelling (één regel, vaak vrije tekst zoals "Gore").
    $d = getPatientorderOntvangstDetail($sleutel);
    if (isset($d['error'])) return ['success' => false, 'error' => $d['error']];
    $regel = $d['regels'][0];
    $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $gs1RawBlock)), fn($l) => $l !== ''));
    if (!$lines) return ['success' => false, 'error' => 'Scan minstens één product.'];
    $split = splitsBekendOnbekend($lines, false);
    $fout = [];
    foreach ($split['onbekend'] as $it) $fout[] = 'onbekende barcode ' . substr($it['line'], 0, 40);
    if ($regel['ean'] !== null && !isTijdelijkeEan((string) $regel['ean'])) {
        foreach ($split['bekend'] as $it) if ($it['artikel']['ean'] !== $regel['ean']) $fout[] = $it['artikel']['naam'] . ' staat niet in deze bestelling';
    }
    if ($fout) return ['success' => false, 'error' => 'Niets geboekt: ' . implode('; ', array_unique($fout)) . '.'];
    $pdo = db();
    // Het gevraagde aantal vastleggen voordat het scannen 'hoeveelheid' overschrijft.
    $pdo->prepare('UPDATE eenmalige_bestellingen SET aantal_aangevraagd = COALESCE(aantal_aangevraagd, hoeveelheid) WHERE id = ?')->execute([$regel['id']]);
    $r = verwerkEenmaligeBestellingGs1Regels($regel['id'], implode("\n", $lines), [], $door, $locatie);
    if (empty($r['success'])) return $r;
    // Verschillende producten gescand: de regel is opgesplitst en nu een aanvraag.
    $st = $pdo->prepare('SELECT aanvraag_id FROM eenmalige_bestellingen WHERE id = ?');
    $st->execute([$regel['id']]);
    $nieuweAanvraag = $st->fetchColumn();
    if ($nieuweAanvraag) {
        logAudit($door, 'patientorder_ontvangen', 'eenmalige_bestelling', (string) $regel['id'], count($lines) . " stuk(s) ontvangen in $locatie");
        return ['success' => true, 'verwerkt' => count($lines), 'detail' => getEenmaligeAanvraag((string) $nieuweAanvraag) + ['sleutel' => (string) $nieuweAanvraag]];
    }
    $na = getPatientorderOntvangstDetail($sleutel);
    if ($na['regels'][0]['compleet']) {
        $pdo->prepare("UPDATE eenmalige_bestellingen SET status = 'Ontvangen' WHERE id = ? AND status IN ('Aangevraagd', 'Besteld')")->execute([$regel['id']]);
        $na = getPatientorderOntvangstDetail($sleutel);
    }
    logAudit($door, 'patientorder_ontvangen', 'eenmalige_bestelling', (string) $regel['id'], count($lines) . " stuk(s) ontvangen in $locatie");
    return ['success' => true, 'verwerkt' => count($lines), 'detail' => $na];
}
