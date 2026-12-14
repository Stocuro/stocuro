<?php
/**
 * Retour van patiëntorders (v1.1.10), bij Verplaatsing & Retouren.
 * Een patiëntorder = alle regels met hetzelfde aanvraag_id, of één losse
 * patiëntgebonden bestelling ('los-<id>'). Per ontvangen stuk (lot) zie je of
 * het verbruikt is (gescand bij Materiaalverbruik), al retour is, of nog
 * aanwezig. Alleen nog aanwezige stukken van DEZE order kunnen retour; een
 * scan die daar niet bij past, wordt niet geboekt (alles of niets).
 * "Rest blijft op voorraad": nog aanwezige stukken worden gewone voorraad
 * (status 'voorraad', migratie 066) en de order sluit.
 * Zie api/patientorder_retour.php en de Retour-modus in assets/js/app.js.
 */

declare(strict_types=1);

require_once __DIR__ . '/transacties.php';
require_once __DIR__ . '/eenmalige_bestellingen.php';
require_once __DIR__ . '/audit.php';

function patientorderBestellingIds(string $sleutel): array {
    if (preg_match('/^los-(\d+)$/', $sleutel, $m)) {
        $st = db()->prepare('SELECT id FROM eenmalige_bestellingen WHERE id = ? AND aanvraag_id IS NULL');
        $st->execute([(int) $m[1]]);
    } else {
        $st = db()->prepare('SELECT id FROM eenmalige_bestellingen WHERE aanvraag_id = ?');
        $st->execute([$sleutel]);
    }
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Waar is deze patiëntorder ontvangen (v1.1.11)? De Ontvangst-boekingen van de
 * order (opmerking "Patiëntgebonden bestelling #<id>"); bij meerdere locaties
 * die met de meeste stuks. Niets gevonden: het Magazijn. Een retour gaat altijd
 * vanaf deze locatie; de gebruiker hoeft niets te kiezen.
 */
function patientorderOntvangstLocatie(array $ids): string {
    if ($ids) {
        $opm = array_map(fn($id) => 'Patiëntgebonden bestelling #' . (int) $id, $ids);
        $st = db()->prepare("SELECT locatie, SUM(hoeveelheid) n FROM transactielog WHERE transactietype = 'Ontvangst' AND opmerking IN ("
            . implode(',', array_fill(0, count($opm), '?')) . ') GROUP BY locatie ORDER BY n DESC LIMIT 1');
        $st->execute($opm);
        $loc = $st->fetchColumn();
        if ($loc !== false && $loc !== null && $loc !== '') return (string) $loc;
    }
    return locatieNaamVoorSlot('berging') ?? 'Magazijn';
}

/** Patiëntorders waarvan nog stukken aanwezig zijn (ontvangen, niet verbruikt/retour/voorraad). */
function getPatientordersVoorRetour(): array {
    $rijen = db()->query("SELECT COALESCE(e.aanvraag_id, CONCAT('los-', e.id)) AS sleutel, e.aanvraag_id, MIN(e.ordernummer) AS ordernummer, MIN(e.patientnummer) AS patientnummer, e.procedure_type, e.specialist,
                                 MIN(e.tijdstempel) AS datum, COUNT(i.id) AS stuks,
                                 SUM(i.status = 'ontvangen') AS aanwezig, SUM(i.status = 'verbruikt') AS verbruikt, SUM(i.status = 'retour') AS retour,
                                 GROUP_CONCAT(DISTINCT COALESCE(a.artikelref, i.productnaam) ORDER BY i.id SEPARATOR ', ') AS inhoud
                          FROM eenmalige_bestellingen e JOIN eenmalige_bestelling_items i ON i.eenmalige_bestelling_id = e.id AND i.onbekend = 0
                          LEFT JOIN artikelen a ON a.ean = i.ean
                          GROUP BY sleutel HAVING aanwezig > 0 ORDER BY datum DESC")->fetchAll();
    return array_map(fn($r) => ['sleutel' => $r['sleutel'], 'aanvraagId' => $r['aanvraag_id'], 'ordernummer' => $r['ordernummer'], 'patientnummer' => $r['patientnummer'] ?: null,
        'procedure' => $r['procedure_type'], 'specialist' => $r['specialist'], 'datum' => $r['datum'], 'stuks' => (int) $r['stuks'],
        'aanwezig' => (int) $r['aanwezig'], 'verbruikt' => (int) $r['verbruikt'], 'retour' => (int) $r['retour'], 'inhoud' => (string) $r['inhoud']], $rijen);
}

function getPatientorderRetourDetail(string $sleutel): array {
    $ids = patientorderBestellingIds($sleutel);
    if (!$ids) return ['error' => 'Patiëntorder niet gevonden'];
    $in = implode(',', $ids);
    $kop = db()->query("SELECT MIN(ordernummer) ordernummer, MIN(patientnummer) patientnummer, procedure_type, specialist, besteller, MIN(tijdstempel) datum FROM eenmalige_bestellingen WHERE id IN ($in)")->fetch();
    $items = db()->query("SELECT i.id, i.ean, COALESCE(a.productnaam, i.productnaam) AS naam, a.artikelref, i.lot, i.vervaldatum, i.status, i.afgehandeld_op, i.afgehandeld_door,
                                 t.specialist AS verbruikt_specialist, t.locatie AS verbruikt_locatie
                          FROM eenmalige_bestelling_items i LEFT JOIN artikelen a ON a.ean = i.ean LEFT JOIN transactielog t ON t.id = i.transactielog_id
                          WHERE i.eenmalige_bestelling_id IN ($in) AND i.onbekend = 0 ORDER BY naam, i.lot, i.id")->fetchAll();
    $telling = ['ontvangen' => 0, 'verbruikt' => 0, 'retour' => 0, 'voorraad' => 0];
    foreach ($items as $it) $telling[$it['status']] = ($telling[$it['status']] ?? 0) + 1;
    return ['sleutel' => $sleutel, 'ordernummer' => $kop['ordernummer'], 'patientnummer' => $kop['patientnummer'] ?: null, 'procedure' => $kop['procedure_type'], 'specialist' => $kop['specialist'],
        'besteller' => $kop['besteller'], 'datum' => $kop['datum'], 'telling' => $telling,
        'locatie' => patientorderOntvangstLocatie($ids),
        'items' => array_map(fn($i) => ['id' => (int) $i['id'], 'ean' => $i['ean'], 'naam' => $i['naam'], 'ref' => (string) ($i['artikelref'] ?? ''), 'lot' => $i['lot'],
            'vervaldatum' => $i['vervaldatum'], 'status' => $i['status'], 'op' => $i['afgehandeld_op'], 'door' => $i['afgehandeld_door'],
            'specialist' => $i['verbruikt_specialist']], $items)];
}

/** Scans retour boeken op deze order (alles of niets). */
function verwerkPatientorderRetour(string $sleutel, string $gs1RawBlock, string $vanLocatie, string $reden, string $opmerking, string $door): array {
    $ids = patientorderBestellingIds($sleutel);
    if (!$ids) return ['success' => false, 'error' => 'Patiëntorder niet gevonden'];
    // v1.1.11: altijd vanaf de locatie waar de order is ontvangen (meestal het
    // Magazijn), niet wat er in het formulier gekozen stond.
    $vanLocatie = patientorderOntvangstLocatie($ids);
    $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $gs1RawBlock)), fn($l) => $l !== ''));
    if (!$lines) return ['success' => false, 'error' => 'Scan wat retour gaat.'];
    $split = splitsBekendOnbekend($lines, false); // alleen controleren; het boeken doet retournering()
    // Pool van nog aanwezige stukken van deze order.
    $pool = db()->query("SELECT ean, lot FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id IN (" . implode(',', $ids) . ") AND status = 'ontvangen' AND onbekend = 0")->fetchAll();
    $fouten = [];
    foreach ($split['onbekend'] as $it) $fouten[] = 'onbekende barcode ' . substr($it['line'], 0, 40);
    foreach ($split['bekend'] as $it) {
        $ean = $it['artikel']['ean'];
        $lot = trim((string) ($it['parsed']['lot'] ?? ''));
        $gevonden = null;
        foreach ($pool as $k => $p) {
            if ($p['ean'] === $ean && ($lot === '' || (string) $p['lot'] === $lot)) { $gevonden = $k; break; }
        }
        if ($gevonden === null) { $fouten[] = $it['artikel']['naam'] . ($lot !== '' ? " (lot $lot)" : '') . ' is niet (meer) aanwezig in deze order'; continue; }
        unset($pool[$gevonden]);
    }
    if ($fouten) return ['success' => false, 'error' => 'Niets geboekt: ' . implode('; ', array_unique($fouten)) . '. Al verbruikt, al retour, of niet van deze order.'];
    $kop = getPatientorderRetourDetail($sleutel);
    $notitie = trim($opmerking . ' (patiëntorder ' . ($kop['procedure'] ?? '') . ', ' . substr((string) $kop['datum'], 0, 10) . ')');
    $r = retournering(implode("\n", $lines), $vanLocatie, $reden !== '' ? $reden : 'Patiëntorder retour', $notitie, $door, [], [], $ids);
    if (empty($r['success'])) return $r;
    logAudit($door, 'patientorder_retour', 'eenmalige_aanvraag', $sleutel, ($r['verwerkt'] ?? 0) . " stuk(s) retour vanuit $vanLocatie");
    return $r + ['detail' => getPatientorderRetourDetail($sleutel)];
}

/** Nog aanwezige stukken worden gewone voorraad; de order sluit. */
function patientorderRestNaarVoorraad(string $sleutel, string $door): array {
    $ids = patientorderBestellingIds($sleutel);
    if (!$ids) return ['success' => false, 'error' => 'Patiëntorder niet gevonden'];
    $st = db()->prepare("UPDATE eenmalige_bestelling_items SET status = 'voorraad', afgehandeld_op = NOW(), afgehandeld_door = ?
                         WHERE eenmalige_bestelling_id IN (" . implode(',', $ids) . ") AND status = 'ontvangen' AND onbekend = 0");
    $st->execute([$door]);
    $n = $st->rowCount();
    foreach ($ids as $id) herbereekenEenmaligeBestellingStatusNaScan($id);
    logAudit($door, 'patientorder_rest_voorraad', 'eenmalige_aanvraag', $sleutel, "$n stuk(s) blijven als gewone voorraad");
    return ['success' => true, 'aantal' => $n, 'detail' => getPatientorderRetourDetail($sleutel)];
}
