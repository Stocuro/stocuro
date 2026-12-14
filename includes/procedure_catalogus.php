<?php
/**
 * Productcatalogus per procedure en patiëntgebonden aanvragen met meerdere
 * regels (v1.1.10, migratie 065).
 *
 * - Per procedure (procedure_typen) staan in procedure_catalogus de
 *   productlijnen (artikelen.merk), bijv. EVAR Gore: EXCLUDER, DRYSEAL, MOB.
 * - Een aanvraag = een patiëntgebonden bestelling met meerdere regels: alle
 *   regels delen aanvraag_id en zijn gewone rijen in eenmalige_bestellingen,
 *   zodat Bestellingen ze gewoon blijft tonen. aantal_aangevraagd = wat er
 *   besteld moet worden; het ontvangen aantal komt uit de gescande items.
 * - Ontvangen gaat per aanvraag: elke scan gaat naar de regel met hetzelfde
 *   product (via de barcode, of het catalogusnummer in de barcode voor
 *   producten met een tijdelijke EAN). Wat niet in de aanvraag staat, wordt
 *   niet geboekt.
 * Zie api/eenmalige_bestelling.php en renderEenmaligeBestellingForm()/
 * showEenmaligeAanvraag() in assets/js/app.js.
 */

declare(strict_types=1);

require_once __DIR__ . '/eenmalige_bestellingen.php';
require_once __DIR__ . '/transacties.php';
require_once __DIR__ . '/audit.php';

/** procedureNaam => [merken] */
function procedureCatalogusMerken(): array {
    $uit = [];
    foreach (db()->query('SELECT p.naam, c.merk FROM procedure_catalogus c JOIN procedure_typen p ON p.id = c.procedure_type_id ORDER BY c.merk') as $r) {
        $uit[$r['naam']][] = $r['merk'];
    }
    return $uit;
}

/** Onderdeel uit de productnaam: "GORE EXCLUDER Conformable Aortic Extender 20mm x 4.5cm" -> "Aortic Extender". */
function catalogusOnderdeel(string $naam, string $merk, string $producent): array {
    $rest = $naam;
    foreach (array_filter([$producent, 'GORE', 'Endologix', $merk, 'Conformable', 'Flex', 'Ovation iX']) as $w) {
        $rest = preg_replace('/\b' . preg_quote($w, '/') . '\b/i', '', $rest);
    }
    $rest = trim(preg_replace('/\s+/', ' ', $rest));
    // Alleen splitsen bij een echte maat ("20mm", "14-10mm", "10Fr"), niet bij "Autoinjector 2".
    if (preg_match('/^(.*?)\s+(\d[\d.,]*(?:\s*-\s*\d[\d.,]*)?\s*(?:mm|cm|Fr|F)\b.*)$/i', $rest, $m)) return [trim($m[1]), trim($m[2])];
    return [$rest, ''];
}

/** Volgorde waarin je een EVAR opbouwt: hoofddeel, poten, verlengstukken, sheaths, ballon, toebehoren. */
function catalogusOnderdeelVolgorde(string $onderdeel): int {
    $o = strtolower($onderdeel);
    foreach (['/trunk|aortic body|main body/' => 1, '/contralateral|limb|leg/' => 2, '/aortic extender|aortic extension|cuff/' => 3,
              '/iliac extender|iliac extension|extension|extender/' => 4, '/sheath/' => 5, '/balloon|ballon/' => 6] as $re => $n) {
        if (preg_match($re, $o)) return $n;
    }
    return 7;
}

function getProcedureCatalogus(string $procedure): array {
    $merken = procedureCatalogusMerken()[$procedure] ?? [];
    if (!$merken) return ['procedure' => $procedure, 'merken' => [], 'producten' => []];
    $in = implode(',', array_fill(0, count($merken), '?'));
    $st = db()->prepare("SELECT ean, productnaam, artikelref, merk, producent, categorie, specs FROM artikelen
                         WHERE merk IN ($in) AND COALESCE(status, 'Actief') <> 'Niet meer in gebruik' ORDER BY merk, productnaam");
    $st->execute($merken);
    $rijen = $st->fetchAll();
    // Voorraad (alle locaties samen), zodat je ziet wat er al ligt.
    $voorraad = [];
    if ($rijen) {
        $eans = array_column($rijen, 'ean');
        $q = db()->prepare('SELECT ean, SUM(CASE WHEN transactietype IN (' . sqlInList(TRANSACTIETYPES_INKOMEND) . ') THEN hoeveelheid ELSE 0 END)
                                     - SUM(CASE WHEN transactietype IN (' . sqlInList(TRANSACTIETYPES_UITGAAND) . ') THEN hoeveelheid ELSE 0 END) AS n
                            FROM transactielog WHERE ean IN (' . implode(',', array_fill(0, count($eans), '?')) . ') GROUP BY ean');
        $q->execute($eans);
        foreach ($q->fetchAll() as $r) $voorraad[$r['ean']] = (int) $r['n'];
    }
    $producten = [];
    foreach ($rijen as $r) {
        [$onderdeel, $maat] = catalogusOnderdeel((string) $r['productnaam'], (string) $r['merk'], (string) $r['producent']);
        $specs = $r['specs'] ? (json_decode((string) $r['specs'], true) ?: []) : [];
        $producten[] = ['ean' => $r['ean'], 'naam' => $r['productnaam'], 'ref' => (string) $r['artikelref'], 'merk' => $r['merk'],
            'onderdeel' => $onderdeel, 'maat' => $maat, 'voorraad' => max(0, $voorraad[$r['ean']] ?? 0),
            'volgorde' => catalogusOnderdeelVolgorde($onderdeel),
            'diameter' => is_numeric($specs['diameter_mm'] ?? null) ? (float) $specs['diameter_mm'] : (is_numeric($specs['french_size'] ?? null) ? (float) $specs['french_size'] : null),
            'lengte' => is_numeric($specs['lengte_cm'] ?? null) ? (float) $specs['lengte_cm'] : (is_numeric($specs['lengte_mm'] ?? null) ? (float) $specs['lengte_mm'] / 10 : null)];
    }
    // Op maat sorteren binnen een onderdeel.
    usort($producten, fn($a, $b) => [$a['volgorde'], $a['onderdeel'], $a['diameter'] ?? 0, $a['lengte'] ?? 0, $a['naam']] <=> [$b['volgorde'], $b['onderdeel'], $b['diameter'] ?? 0, $b['lengte'] ?? 0, $b['naam']]);
    return ['procedure' => $procedure, 'merken' => $merken, 'producten' => $producten];
}

function zetProcedureCatalogus(int $procedureId, array $merken, string $door): array {
    $merken = array_values(array_unique(array_filter(array_map(fn($m) => trim((string) $m), $merken))));
    $pdo = db();
    $st = $pdo->prepare('SELECT naam FROM procedure_typen WHERE id = ?');
    $st->execute([$procedureId]);
    $naam = $st->fetchColumn();
    if ($naam === false) return ['success' => false, 'error' => 'Procedure niet gevonden'];
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM procedure_catalogus WHERE procedure_type_id = ?')->execute([$procedureId]);
    $ins = $pdo->prepare('INSERT INTO procedure_catalogus (procedure_type_id, merk) VALUES (?, ?)');
    foreach ($merken as $m) $ins->execute([$procedureId, $m]);
    $pdo->commit();
    logAudit($door, 'procedure_catalogus_gewijzigd', 'procedure_type', (string) $procedureId, "$naam: " . ($merken ? implode(', ', $merken) : '(geen)'));
    return ['success' => true];
}

/**
 * Nieuwe aanvraag: $data als bij addEenmaligeBestelling() plus
 * 'regels' => [[ean, aantal], ...] en optioneel een vrije-tekstregel
 * ('artikelomschrijving'). Alles of niets.
 */
function addEenmaligeAanvraag(array $data, string $door): array {
    $regels = [];
    foreach ((array) ($data['regels'] ?? []) as $r) {
        $n = (int) ($r['aantal'] ?? 0);
        if ($n > 0 && trim((string) ($r['ean'] ?? '')) !== '') $regels[] = [normalizeEAN((string) $r['ean']), min($n, 99)];
    }
    $vrij = trim((string) ($data['artikelomschrijving'] ?? ''));
    if (behandelingOpUitInvoer($data['behandeling_op'] ?? null) === false) return ['success' => false, 'error' => 'Ongeldige behandeldatum'];
    if (!$regels && $vrij === '') return ['success' => false, 'error' => 'Kies minstens één product of omschrijf wat er besteld moet worden.'];
    $aanvraagId = bin2hex(random_bytes(16));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // v1.1.30: één ordernummer voor de hele aanvraag; een meegestuurd
        // patiëntnummer wordt genegeerd (Stocuro slaat het niet meer op).
        $data['ordernummer'] = nieuwOrdernummer();
        unset($data['patientnummer']);
        $samenvatting = [];
        foreach ($regels as [$ean, $n]) {
            $st = $pdo->prepare('SELECT productnaam, artikelref FROM artikelen WHERE ean = ?');
            $st->execute([$ean]);
            $a = $st->fetch();
            if (!$a) throw new RuntimeException("Product niet gevonden: $ean");
            $oms = $a['productnaam'] . ($a['artikelref'] ? ' (' . $a['artikelref'] . ')' : '');
            $r = addEenmaligeBestelling(['artikelomschrijving' => $oms, 'ean' => $ean, 'hoeveelheid' => $n, 'aantal_aangevraagd' => $n, 'aanvraag_id' => $aanvraagId] + $data, $door);
            if (empty($r['success'])) throw new RuntimeException($r['error'] ?? 'Aanvragen mislukt');
            $samenvatting[] = "{$n}× " . ($a['artikelref'] ?: $a['productnaam']);
        }
        if ($vrij !== '') {
            $r = addEenmaligeBestelling(['artikelomschrijving' => $vrij, 'hoeveelheid' => 1, 'aantal_aangevraagd' => 1, 'aanvraag_id' => $aanvraagId] + array_diff_key($data, ['ean' => 1]), $door);
            if (empty($r['success'])) throw new RuntimeException($r['error'] ?? 'Aanvragen mislukt');
            $samenvatting[] = $vrij;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
    logAudit($door, 'patientgebonden_aanvraag', 'eenmalige_aanvraag', $aanvraagId, $data['ordernummer'] . ' ' . ($data['procedure_type'] ?? '') . ': ' . implode(', ', $samenvatting));
    return ['success' => true, 'aanvraag_id' => $aanvraagId, 'ordernummer' => $data['ordernummer'], 'message' => 'Patiëntgebonden bestelling aangevraagd'];
}

/** Ontvangen stuks per regel (bekende gescande items). */
function aanvraagOntvangenPerRegel(array $ids): array {
    if (!$ids) return [];
    $st = db()->prepare('SELECT eenmalige_bestelling_id, COUNT(*) n FROM eenmalige_bestelling_items WHERE onbekend = 0 AND eenmalige_bestelling_id IN ('
        . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY eenmalige_bestelling_id');
    $st->execute($ids);
    return array_map('intval', array_column($st->fetchAll(), 'n', 'eenmalige_bestelling_id'));
}

function getEenmaligeAanvraag(string $aanvraagId): array {
    $st = db()->prepare('SELECT e.*, a.artikelref, a.productnaam, a.prijs AS artikel_prijs, (a.ean IS NOT NULL) AS artikel_bestaat FROM eenmalige_bestellingen e LEFT JOIN artikelen a ON a.ean = e.ean WHERE e.aanvraag_id = ? ORDER BY e.id');
    $st->execute([$aanvraagId]);
    $rijen = $st->fetchAll();
    if (!$rijen) return ['error' => 'Aanvraag niet gevonden'];
    $ontvangen = aanvraagOntvangenPerRegel(array_map(fn($r) => (int) $r['id'], $rijen));
    $stuks = aanvraagStuksPerRegel(array_map(fn($r) => (int) $r['id'], $rijen));
    $regels = [];
    $totaalNodig = 0; $totaalBinnen = 0;
    foreach ($rijen as $r) {
        $nodig = (int) ($r['aantal_aangevraagd'] ?? $r['hoeveelheid']);
        $binnen = $ontvangen[(int) $r['id']] ?? 0;
        $totaalNodig += $nodig; $totaalBinnen += min($binnen, $nodig);
        $regels[] = ['id' => (int) $r['id'], 'omschrijving' => $r['productnaam'] ?: $r['artikelomschrijving'], 'ref' => (string) ($r['artikelref'] ?? ''),
            'ean' => $r['ean'], 'tijdelijkeEan' => $r['ean'] !== null && isTijdelijkeEan((string) $r['ean']),
            'aangevraagd' => $nodig, 'ontvangen' => $binnen, 'status' => $r['status'], 'compleet' => $binnen >= $nodig,
            'stuks' => $stuks[(int) $r['id']] ?? [],
            // v1.1.24: prijs per stuk uit het artikel; null = nog geen prijs.
            'prijs' => $r['artikel_prijs'] !== null && (float) $r['artikel_prijs'] > 0 ? (float) $r['artikel_prijs'] : null,
            'artikelBestaat' => (bool) $r['artikel_bestaat']];
    }
    $k = $rijen[0];
    return ['aanvraag_id' => $aanvraagId, 'ordernummer' => $k['ordernummer'] ?? null, 'behandelingOp' => $k['behandeling_op'] ?? null,
        'patientnummer' => ($k['patientnummer'] ?? '') !== '' ? $k['patientnummer'] : null, 'procedure' => $k['procedure_type'], 'specialist' => $k['specialist'],
        'besteller' => $k['besteller'], 'opmerking' => $k['opmerking'], 'tijdstempel' => $k['tijdstempel'],
        'regels' => $regels, 'aangevraagd' => $totaalNodig, 'ontvangen' => $totaalBinnen, 'compleet' => $totaalBinnen >= $totaalNodig,
        'besteld' => count(array_filter($regels, fn($r) => $r['status'] !== 'Aangevraagd'))];
}

/**
 * v1.1.21: de ontvangen stuks per regel, voor de orderpagina: lot,
 * serienummer, vervaldatum, wanneer ontvangen (en door wie), en wat ermee
 * gebeurde (verbruikt: wanneer, waar en bij wie; retour; op voorraad).
 * Patiëntgebonden producten zijn vaak specials: dit is hun paspoort.
 */
function aanvraagStuksPerRegel(array $ids): array {
    if (!$ids) return [];
    $in = implode(',', array_map('intval', $ids));
    $rijen = db()->query("SELECT i.id, i.eenmalige_bestelling_id AS regel, i.lot, i.vervaldatum, i.status, i.gs1_raw, i.aangemaakt_op, i.aangemaakt_door,
                                 i.afgehandeld_op, i.afgehandeld_door, t.specialist, t.locatie
                          FROM eenmalige_bestelling_items i LEFT JOIN transactielog t ON t.id = i.transactielog_id
                          WHERE i.eenmalige_bestelling_id IN ($in) AND i.onbekend = 0 ORDER BY i.vervaldatum IS NULL, i.vervaldatum, i.id")->fetchAll();
    $uit = [];
    foreach ($rijen as $r) {
        $sn = $r['gs1_raw'] ? (parseGS1Raw((string) $r['gs1_raw'])['serienummer'] ?? null) : null;
        $uit[(int) $r['regel']][] = [
            // Geen AI 10 maar wel AI 21: het "lot" ís dan het serienummer.
            'lot' => ($sn !== null && $sn === $r['lot']) ? null : $r['lot'], 'serienummer' => $sn,
            'vervaldatum' => $r['vervaldatum'], 'status' => $r['status'],
            'ontvangenOp' => $r['aangemaakt_op'], 'ontvangenDoor' => $r['aangemaakt_door'],
            'afgehandeldOp' => $r['afgehandeld_op'], 'afgehandeldDoor' => $r['afgehandeld_door'],
            'specialist' => $r['specialist'], 'locatie' => $r['locatie'],
        ];
    }
    return $uit;
}

function markeerAanvraagBesteld(string $aanvraagId, ?array $ids, bool $besteld, string $door): array {
    $sql = $besteld ? "UPDATE eenmalige_bestellingen SET status = 'Besteld' WHERE aanvraag_id = ? AND status = 'Aangevraagd'"
                    : "UPDATE eenmalige_bestellingen SET status = 'Aangevraagd' WHERE aanvraag_id = ? AND status = 'Besteld'";
    $params = [$aanvraagId];
    if ($ids) { $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; $params = array_merge($params, array_map('intval', $ids)); }
    $st = db()->prepare($sql);
    $st->execute($params);
    logAudit($door, $besteld ? 'aanvraag_besteld' : 'aanvraag_niet_besteld', 'eenmalige_aanvraag', $aanvraagId, $st->rowCount() . ' regel(s)');
    return ['success' => true, 'gewijzigd' => $st->rowCount()];
}

/** Scans bij binnenkomst: elke scan naar de regel met hetzelfde product. Alles of niets. */
function verwerkAanvraagOntvangst(string $aanvraagId, string $gs1RawBlock, string $door, ?string $locatie = null, array $nieuweEans = []): array {
    $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $gs1RawBlock)), fn($l) => $l !== ''));
    if (!$lines) return ['success' => false, 'error' => 'Scan minstens één product.'];
    if (isset(getEenmaligeAanvraag($aanvraagId)['error'])) return ['success' => false, 'error' => 'Aanvraag niet gevonden'];
    $pdo = db();
    // v1.1.21: kan binnen de transactie van verwerkPatientorderOntvangst()
    // draaien (die maakt eerst producten voor onbekende barcodes).
    $eigen = !$pdo->inTransaction();
    if ($eigen) $pdo->beginTransaction();
    try {
        // Herkennen (koppelt zo nodig de barcode aan een product met tijdelijke EAN;
        // de regels van de aanvraag gaan via de EAN-cascade vanzelf mee).
        $split = splitsBekendOnbekend($lines);
        $aanvraag = getEenmaligeAanvraag($aanvraagId);
        $nogNodig = [];
        foreach ($aanvraag['regels'] as $r) $nogNodig[$r['id']] = $r['aangevraagd'] - $r['ontvangen'];
        $fout = [];
        foreach ($split['onbekend'] as $item) $fout[] = 'onbekende barcode ' . substr($item['line'], 0, 40);
        $toewijzing = [];
        foreach ($split['bekend'] as $item) {
            $kandidaten = array_values(array_filter($aanvraag['regels'], fn($r) => $r['ean'] === $item['artikel']['ean']));
            // v1.1.21: een product dat net is aangemaakt uit een onbekende
            // barcode ($nieuweEans) kan niet als product besteld zijn; heeft
            // de order een regel met vrije tekst (bijv. "Gore"), dan hoort
            // het daarbij. Een bestaand product dat niet besteld is blijft
            // geweigerd (vergissing voorkomen).
            if (!$kandidaten && in_array($item['artikel']['ean'], $nieuweEans, true)) $kandidaten = array_values(array_filter($aanvraag['regels'], fn($r) => trim((string) ($r['ean'] ?? '')) === ''));
            if (!$kandidaten) { $fout[] = $item['artikel']['naam'] . ' staat niet in deze bestelling'; continue; }
            $regel = null;
            foreach ($kandidaten as $k) if ($nogNodig[$k['id']] > 0) { $regel = $k; break; }
            $regel = $regel ?? $kandidaten[0];
            $nogNodig[$regel['id']]--;
            $toewijzing[] = [$regel['id'], $item['line']];
        }
        if ($fout) { if ($eigen) $pdo->rollBack(); return ['success' => false, 'error' => 'Niets geboekt: ' . implode('; ', array_unique($fout)) . '. Haal die scan(s) weg of voeg het product toe aan de bestelling.']; }
        foreach ($toewijzing as [$regelId, $line]) {
            $r = verwerkEenmaligeBestellingGs1Regels($regelId, $line, [], $door, $locatie);
            if (empty($r['success'])) throw new RuntimeException('Boeken mislukt');
        }
        // Regels die compleet zijn: status Ontvangen.
        $na = getEenmaligeAanvraag($aanvraagId);
        $upd = $pdo->prepare("UPDATE eenmalige_bestellingen SET status = 'Ontvangen' WHERE id = ? AND status IN ('Aangevraagd', 'Besteld')");
        foreach ($na['regels'] as $r) if ($r['compleet']) $upd->execute([$r['id']]);
        if ($eigen) $pdo->commit();
    } catch (Throwable $e) {
        if ($eigen && $pdo->inTransaction()) $pdo->rollBack();
        logError('AANVRAAG_ONTVANGST', $aanvraagId, $e->getMessage());
        return ['success' => false, 'error' => 'Ontvangen mislukt, er is niets geboekt: ' . $e->getMessage()];
    }
    logAudit($door, 'aanvraag_ontvangen', 'eenmalige_aanvraag', $aanvraagId, count($toewijzing) . ' stuk(s) ontvangen');
    return ['success' => true, 'verwerkt' => count($toewijzing), 'aanvraag' => getEenmaligeAanvraag($aanvraagId)];
}

/**
 * Producten uit een catalogus toevoegen aan een bestaande patiëntgebonden
 * bestelling (bewerkpagina, v1.1.10). Heeft de bestelling nog geen
 * aanvraag_id, dan wordt hij nu een aanvraag. $vervang: de bestaande regel
 * (bijv. vrije tekst "Gore") weghalen, alleen als er nog niets voor
 * ontvangen is. Nieuwe regels nemen patiënt, specialist, besteller en
 * opmerking over; procedure = de gekozen catalogus.
 */
function voegCatalogusRegelsToe(int $bestellingId, array $regels, bool $vervang, string $procedure, string $door): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM eenmalige_bestellingen WHERE id = ?');
    $st->execute([$bestellingId]);
    $rij = $st->fetch();
    if (!$rij) return ['success' => false, 'error' => 'Bestelling niet gevonden'];
    $schoon = [];
    foreach ($regels as $r) {
        $n = (int) ($r['aantal'] ?? 0);
        if ($n > 0 && trim((string) ($r['ean'] ?? '')) !== '') $schoon[] = [normalizeEAN((string) $r['ean']), min($n, 99)];
    }
    if (!$schoon) return ['success' => false, 'error' => 'Kies minstens één product.'];
    $st = $pdo->prepare('SELECT COUNT(*) FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id = ?');
    $st->execute([$bestellingId]);
    $heeftItems = (int) $st->fetchColumn() > 0;
    if ($vervang && ($heeftItems || in_array($rij['status'], ['Ontvangen', 'Gebruikt', 'Retourneren', 'Op voorraad'], true))) {
        return ['success' => false, 'error' => 'Deze regel kan niet vervangen worden: er is al iets voor ontvangen. Voeg de producten toe zonder te vervangen.'];
    }
    $aanvraagId = $rij['aanvraag_id'] ?: bin2hex(random_bytes(16));
    $pdo->beginTransaction();
    try {
        if (!$rij['aanvraag_id']) $pdo->prepare('UPDATE eenmalige_bestellingen SET aanvraag_id = ?, aantal_aangevraagd = COALESCE(aantal_aangevraagd, hoeveelheid) WHERE id = ?')->execute([$aanvraagId, $bestellingId]);
        $samenvatting = [];
        foreach ($schoon as [$ean, $n]) {
            $q = $pdo->prepare('SELECT productnaam, artikelref FROM artikelen WHERE ean = ?');
            $q->execute([$ean]);
            $a = $q->fetch();
            if (!$a) throw new RuntimeException("Product niet gevonden: $ean");
            // Besteller blijft wie de bestelling oorspronkelijk aanvroeg.
            $r = addEenmaligeBestelling(['ordernummer' => $rij['ordernummer'] ?? '', 'behandeling_op' => $rij['behandeling_op'] ?? null, 'artikelomschrijving' => $a['productnaam'] . ($a['artikelref'] ? ' (' . $a['artikelref'] . ')' : ''),
                'ean' => $ean, 'hoeveelheid' => $n, 'aantal_aangevraagd' => $n, 'aanvraag_id' => $aanvraagId,
                'procedure_type' => $procedure !== '' ? $procedure : $rij['procedure_type'], 'specialist' => $rij['specialist'] ?? '',
                'besteller' => $rij['besteller'], 'opmerking' => $rij['opmerking']], null);
            if (empty($r['success'])) throw new RuntimeException($r['error'] ?? 'Toevoegen mislukt');
            $samenvatting[] = "{$n}× " . ($a['artikelref'] ?: $a['productnaam']);
        }
        if ($vervang) $pdo->prepare('DELETE FROM eenmalige_bestellingen WHERE id = ?')->execute([$bestellingId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
    logAudit($door, 'aanvraag_regels_toegevoegd', 'eenmalige_aanvraag', $aanvraagId, implode(', ', $samenvatting)
        . ($vervang ? "; regel '{$rij['artikelomschrijving']}' (#$bestellingId) vervangen" : " bij bestelling #$bestellingId"));
    return ['success' => true, 'aanvraag_id' => $aanvraagId];
}

/**
 * Hele patiëntorder (aanvraag) bewerken (v1.1.10), alles of niets:
 * - gegevens voor alle regels: procedure, specialist, besteller, opmerking
 *   (v1.1.30: het patiëntnummer is niet meer te wijzigen);
 * - per regel: aantal (niet lager dan wat al ontvangen is) of verwijderen (alleen
 *   als er nog niets ontvangen is);
 * - nieuwe producten erbij ('nieuw' => [[ean, aantal]]).
 */
function updateEenmaligeAanvraag(string $aanvraagId, array $data, string $door): array {
    $a = getEenmaligeAanvraag($aanvraagId);
    if (isset($a['error'])) return ['success' => false, 'error' => $a['error']];
    $procedure = trim((string) ($data['procedure_type'] ?? ''));
    $specialist = trim((string) ($data['specialist'] ?? ''));
    $besteller = trim((string) ($data['besteller'] ?? '')) ?: $a['besteller'];
    $opmerking = (string) ($data['opmerking'] ?? '');
    // v1.1.30: behandeldatum; niet meegestuurd = ongewijzigd.
    $behandelingOp = array_key_exists('behandeling_op', $data) ? behandelingOpUitInvoer($data['behandeling_op']) : ($a['behandelingOp'] ?? null);
    if ($behandelingOp === false) return ['success' => false, 'error' => 'Ongeldige behandeldatum'];
    if ($fout = eenmaligeSpecialistFout($specialist, $procedure)) return ['success' => false, 'error' => $fout];
    if ($specialist !== '') {
        $st = db()->prepare("SELECT licentie_geblokkeerd FROM users WHERE naam = ? AND rol IN ('specialist', 'laborant')");
        $st->execute([$specialist]);
        if ((int) $st->fetchColumn() === 1) return ['success' => false, 'error' => "Voor '$specialist' ontbreekt een geldige licentie."];
    }
    $perId = [];
    foreach ($a['regels'] as $r) $perId[$r['id']] = $r;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE eenmalige_bestellingen SET procedure_type = ?, specialist = ?, besteller = ?, opmerking = ?, behandeling_op = ? WHERE aanvraag_id = ?')
            ->execute([$procedure ?: null, $specialist ?: null, $besteller, $opmerking !== '' ? $opmerking : null, $behandelingOp, $aanvraagId]);
        $log = [];
        foreach ((array) ($data['regels'] ?? []) as $w) {
            $id = (int) ($w['id'] ?? 0);
            if (!isset($perId[$id])) throw new RuntimeException('Regel hoort niet bij deze order');
            $r = $perId[$id];
            if (!empty($w['verwijder'])) {
                if ($r['ontvangen'] > 0) throw new RuntimeException("'{$r['omschrijving']}' kan niet weg: er is al iets van ontvangen.");
                $pdo->prepare('DELETE FROM eenmalige_bestellingen WHERE id = ?')->execute([$id]);
                $log[] = "verwijderd: " . ($r['ref'] ?: $r['omschrijving']);
                continue;
            }
            $n = max(1, min(99, (int) ($w['aantal'] ?? $r['aangevraagd'])));
            if ($n < $r['ontvangen']) throw new RuntimeException("'{$r['omschrijving']}': er zijn al {$r['ontvangen']} ontvangen, het aantal kan niet lager.");
            if ($n === $r['aangevraagd']) continue;
            $status = $r['status'];
            if ($r['ontvangen'] >= $n && in_array($status, ['Aangevraagd', 'Besteld'], true)) $status = 'Ontvangen';
            if ($r['ontvangen'] < $n && $status === 'Ontvangen') $status = 'Besteld';
            $pdo->prepare('UPDATE eenmalige_bestellingen SET aantal_aangevraagd = ?, hoeveelheid = IF(? = 0, ?, hoeveelheid), status = ? WHERE id = ?')
                ->execute([$n, $r['ontvangen'], $n, $status, $id]);
            $log[] = ($r['ref'] ?: $r['omschrijving']) . ": {$r['aangevraagd']} -> $n";
        }
        foreach ((array) ($data['nieuw'] ?? []) as $nw) {
            $n = (int) ($nw['aantal'] ?? 0);
            if ($n <= 0 || trim((string) ($nw['ean'] ?? '')) === '') continue;
            $ean = normalizeEAN((string) $nw['ean']);
            $q = $pdo->prepare('SELECT productnaam, artikelref FROM artikelen WHERE ean = ?');
            $q->execute([$ean]);
            $art = $q->fetch();
            if (!$art) throw new RuntimeException("Product niet gevonden: $ean");
            $res = addEenmaligeBestelling(['ordernummer' => $a['ordernummer'] ?? '', 'behandeling_op' => $behandelingOp, 'artikelomschrijving' => $art['productnaam'] . ($art['artikelref'] ? ' (' . $art['artikelref'] . ')' : ''),
                'ean' => $ean, 'hoeveelheid' => min($n, 99), 'aantal_aangevraagd' => min($n, 99), 'aanvraag_id' => $aanvraagId,
                'procedure_type' => $procedure, 'specialist' => $specialist, 'besteller' => $besteller, 'opmerking' => $opmerking], null);
            if (empty($res['success'])) throw new RuntimeException($res['error'] ?? 'Toevoegen mislukt');
            $log[] = "toegevoegd: {$n}× " . ($art['artikelref'] ?: $art['productnaam']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
    logAudit($door, 'aanvraag_bewerkt', 'eenmalige_aanvraag', $aanvraagId, ($log ? implode('; ', $log) . '; ' : '') . "gegevens: $procedure / $specialist / $besteller");
    $na = getEenmaligeAanvraag($aanvraagId);
    return ['success' => true, 'weg' => isset($na['error']), 'aanvraag' => isset($na['error']) ? null : $na];
}
