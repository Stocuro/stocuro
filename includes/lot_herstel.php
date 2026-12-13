<?php
/**
 * v1.1.22: lotnummers herstellen die vóór deze versie verkeerd uit de
 * barcode zijn gelezen (Beheer -> Back-ups -> Lotnummers herstellen).
 *
 * Achtergrond: de scanners stuurden geen GS1-scheidingsteken mee, waardoor
 * bij een deel van de barcodes de velden achter het lot (vervaldatum,
 * productiedatum, interne code) in het lotnummer terechtkwamen, of het
 * serienummer als lot werd gebruikt. De parser leest dat nu goed (zie
 * includes/gs1_parser.php); dit bestand zet de bestaande boekingen recht.
 *
 * Veiligheid, bewust:
 *  - Draait NOOIT vanzelf (niet bij de migraties): een beheerder bekijkt eerst
 *    het voorbeeld (lotHerstelVoorstel) en start het zelf (voerLotHerstelUit).
 *  - Vooraf een volledige back-up (soort 'voor-herstel', wordt nooit
 *    automatisch opgeruimd). Mislukt die, dan gebeurt er niets.
 *  - Alleen lotten waarvan het opgeslagen lot letterlijk in de ruwe scan staat
 *    (dus door de oude parser gelezen, niet met de hand ingevuld) en
 *    waarvan de ruwe scan geen handmatige correctie heeft (gs1_correcties).
 *  - Alleen als alle scans van dat lot hetzelfde nieuwe lot opleveren; bij
 *    twijfel komt het lot op de lijst "zelf controleren" en blijft het staan.
 *  - Er komen geen boekingen bij of af: aantallen, datums en locaties blijven
 *    gelijk; alleen lot (en een ontbrekende vervaldatum) verandert. Een
 *    bestaande vervaldatum wordt nooit overschreven.
 *  - Per boeking wordt de oude waarde vastgelegd (transactielog_wijzigingen,
 *    'lot_gecorrigeerd'), via corrigeerLot(). Alles in één transactie.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/gs1_parser.php';
require_once __DIR__ . '/transacties.php';
require_once __DIR__ . '/lot_correcties.php';
require_once __DIR__ . '/audit.php';

/**
 * Het voorbeeld: wat er zou veranderen, zonder iets te wijzigen.
 * @return array{herstel: list<array>, controleren: list<array>, boekingen: int}
 */
function lotHerstelVoorstel(): array {
    $pdo = db();
    $handmatig = array_flip($pdo->query('SELECT gs1_raw FROM gs1_correcties')->fetchAll(PDO::FETCH_COLUMN));
    $rijen = $pdo->query(
        "SELECT t.ean, t.lot, t.vervaldatum, t.gs1_raw, COALESCE(a.productnaam, t.ean) naam
         FROM transactielog t LEFT JOIN artikelen a ON a.ean = t.ean
         WHERE t.lot IS NOT NULL AND t.gs1_raw IS NOT NULL AND t.gs1_raw <> ''
         GROUP BY t.ean, t.lot, t.vervaldatum, t.gs1_raw, a.productnaam"
    )->fetchAll(PDO::FETCH_ASSOC);

    // Per lot (ean + lot + vervaldatum, zoals corrigeerLot() het aanpakt) de uitkomsten verzamelen.
    $groepen = [];
    foreach ($rijen as $r) {
        $raw = trim((string) $r['gs1_raw']);
        $sleutel = $r['ean'] . "\x1F" . $r['lot'] . "\x1F" . ($r['vervaldatum'] ?? '');
        $g = $groepen[$sleutel] ?? ['ean' => $r['ean'], 'naam' => $r['naam'], 'oudLot' => $r['lot'], 'oudVerval' => $r['vervaldatum'], 'uitkomsten' => [], 'overslaan' => false, 'tweedeProduct' => false, 'dubbel' => false];
        if (isset($handmatig[$raw])) {
            $g['overslaan'] = true; // met de hand gecorrigeerd: dat gaat altijd voor, niet aankomen
        } elseif (str_contains($raw, (string) $r['lot'])) {
            // Alleen scans waarin het opgeslagen lot letterlijk staat (door de
            // oude parser gelezen) bepalen het nieuwe lot. Een boeking met een
            // met de hand ingevuld lot telt niet mee (en blokkeert ook niet);
            // heeft die hetzelfde lot, dan gaat hij wel mee in het herstel.
            $p = pasGs1CorrectieToe($raw, parseGS1Raw($raw));
            // De productcode in de scan kan afwijken van het geboekte artikel
            // (doos-EAN of andere verpakking, bijv. geneesmiddelen); het lot
            // in die scan hoort wel bij deze boeking.
            if (($p['ean'] ?? '') !== '') {
                $g['uitkomsten'][($p['lot'] ?? '') . "\x1F" . (gs1ExpiryToSqlDate($p['expiry']) ?? '')] = [$p['lot'], gs1ExpiryToSqlDate($p['expiry'])];
                if (!empty($p['tweedeProduct'])) $g['tweedeProduct'] = true;
                if (preg_match('/^01(\d{14})01\1$/', $raw)) $g['dubbel'] = true;
            }
        }
        $groepen[$sleutel] = $g;
    }

    $telStmt = $pdo->prepare('SELECT COUNT(*) FROM transactielog WHERE ean = :ean AND lot = :lot AND vervaldatum <=> :v');
    // v1.1.22: regels uit "zelf controleren" die een beheerder heeft afgevinkt.
    // Bestaat de tabel nog niet (migratie 072 niet gedraaid), dan werkt het
    // voorbeeld gewoon en meldt het scherm dat de migraties nog moeten draaien.
    $afgevinkt = []; $migratieNodig = false;
    try {
        foreach ($pdo->query('SELECT ean, lot FROM lot_herstel_gecontroleerd')->fetchAll(PDO::FETCH_ASSOC) as $a) $afgevinkt[$a['ean'] . "\x1F" . $a['lot']] = true;
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
        $migratieNodig = true;
    }
    $herstel = []; $controleren = []; $boekingen = 0; $verborgen = 0;
    foreach ($groepen as $g) {
        if ($g['overslaan'] || !$g['uitkomsten']) continue;
        $nieuw = array_values($g['uitkomsten']);
        $ongewijzigd = count($nieuw) === 1 && $nieuw[0][0] === $g['oudLot'] && ($g['oudVerval'] !== null || $nieuw[0][1] === null);
        if ($ongewijzigd) continue;
        $telStmt->execute([':ean' => $g['ean'], ':lot' => $g['oudLot'], ':v' => $g['oudVerval']]);
        $regel = [
            'ean' => $g['ean'], 'naam' => $g['naam'], 'oudLot' => $g['oudLot'], 'oudVervaldatum' => $g['oudVerval'],
            'boekingen' => (int) $telStmt->fetchColumn(), 'tweedeProduct' => $g['tweedeProduct'],
        ];
        $isAfgevinkt = isset($afgevinkt[$g['ean'] . "\x1F" . $g['oudLot']]);
        if (count($nieuw) > 1) {
            if ($isAfgevinkt) { $verborgen++; continue; }
            $controleren[] = $regel + ['reden' => 'verschillend'];
            continue;
        }
        [$nieuwLot, $nieuwVerval] = $nieuw[0];
        if ($nieuwLot === null || $nieuwLot === '') {
            if ($isAfgevinkt) { $verborgen++; continue; }
            // Bijv. twee producten aan elkaar gescand: dit product had géén lot in de scan.
            $controleren[] = $regel + ['reden' => $g['dubbel'] ? 'dubbel' : 'geenLot'];
            continue;
        }
        $regel['nieuwLot'] = $nieuwLot;
        // Een bestaande vervaldatum nooit overschrijven; alleen een ontbrekende aanvullen.
        $regel['nieuweVervaldatum'] = $g['oudVerval'] ?? $nieuwVerval;
        $regel['soort'] = $nieuwLot === $g['oudLot'] ? 'datum' : (str_starts_with((string) $g['oudLot'], $nieuwLot) ? 'korter' : 'anders');
        $herstel[] = $regel;
        $boekingen += $regel['boekingen'];
    }
    $sorteer = fn($a, $b) => strcasecmp((string) $a['naam'], (string) $b['naam']) ?: strcmp((string) $a['oudLot'], (string) $b['oudLot']);
    usort($herstel, $sorteer);
    usort($controleren, $sorteer);
    return ['herstel' => $herstel, 'controleren' => $controleren, 'boekingen' => $boekingen, 'gecontroleerd' => $verborgen, 'migratieNodig' => $migratieNodig];
}

/** v1.1.22: een regel uit "zelf controleren" afvinken (verdwijnt daarna uit de lijst). */
function markeerLotGecontroleerd(string $ean, string $lot, string $gebruikerNaam): array {
    $ean = normalizeEAN($ean);
    $lot = trim($lot);
    if ($ean === '' || $lot === '' || strlen($lot) > 100) return ['success' => false, 'error' => 'Onbekende regel'];
    try {
        db()->prepare('INSERT IGNORE INTO lot_herstel_gecontroleerd (ean, lot, gecontroleerd_door) VALUES (:ean, :lot, :door)')
            ->execute([':ean' => $ean, ':lot' => $lot, ':door' => $gebruikerNaam]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
        return ['success' => false, 'error' => 'Draai eerst de migraties (install.php): migratie 072 ontbreekt nog.'];
    }
    logAudit($gebruikerNaam, 'lotherstel_gecontroleerd', 'artikel', $ean, "Lot \"$lot\" gecontroleerd (lijst zelf controleren)");
    return ['success' => true];
}

/**
 * Voert het herstel uit: eerst een back-up, dan alles in één transactie.
 * Berekent het voorstel zelf opnieuw (vertrouwt niet op wat de browser stuurt).
 */
function voerLotHerstelUit(string $gebruikerNaam): array {
    $voorstel = lotHerstelVoorstel();
    if (!$voorstel['herstel']) return ['success' => true, 'lotten' => 0, 'boekingen' => 0, 'backup' => null];

    require_once __DIR__ . '/backup.php';
    $backup = maakBackup('voor-herstel', $gebruikerNaam); // gooit een fout als het niet lukt: dan gebeurt er niets

    $r = herstelLotten($voorstel['herstel'], $gebruikerNaam, "back-up vooraf: {$backup['naam']}");
    return ['success' => true, 'lotten' => count($voorstel['herstel']), 'boekingen' => $r['boekingen'], 'backup' => $backup['naam']];
}

/**
 * Het eigenlijke herstel, alles-of-niets. Draait mee in een transactie van
 * de aanroeper als die er is (de test draait het zo en rolt daarna terug).
 * @param list<array> $herstel  de 'herstel'-regels uit lotHerstelVoorstel()
 */
function herstelLotten(array $herstel, string $gebruikerNaam, string $opmerking = ''): array {
    $pdo = db();
    $eigen = !$pdo->inTransaction();
    if ($eigen) $pdo->beginTransaction();
    try {
        $boekingen = 0;
        $items = $pdo->prepare('UPDATE eenmalige_bestelling_items SET lot = :nieuw, vervaldatum = COALESCE(vervaldatum, :v) WHERE ean = :ean AND lot = :oud');
        $bestellingen = $pdo->prepare('SELECT id, lot FROM eenmalige_bestellingen WHERE ean = :ean AND lot IS NOT NULL');
        $bestellingBij = $pdo->prepare('UPDATE eenmalige_bestellingen SET lot = :lot WHERE id = :id');
        foreach ($herstel as $h) {
            $r = corrigeerLot($h['ean'], $h['oudLot'], $h['oudVervaldatum'], $h['nieuwLot'], $h['nieuweVervaldatum'], $gebruikerNaam, false);
            $boekingen += (int) $r['aantalRegels'];
            // Patiëntorders: dezelfde lotnummers meenemen.
            $items->execute([':nieuw' => $h['nieuwLot'], ':v' => $h['nieuweVervaldatum'], ':ean' => $h['ean'], ':oud' => $h['oudLot']]);
            $bestellingen->execute([':ean' => $h['ean']]);
            foreach ($bestellingen->fetchAll(PDO::FETCH_ASSOC) as $b) {
                $delen = array_map('trim', explode(',', (string) $b['lot']));
                if (!in_array($h['oudLot'], $delen, true)) continue;
                $delen = array_map(fn($d) => $d === $h['oudLot'] ? $h['nieuwLot'] : $d, $delen);
                $bestellingBij->execute([':lot' => implode(', ', array_unique($delen)), ':id' => $b['id']]);
            }
        }
        logAudit($gebruikerNaam, 'lotherstel', 'transactielog', null,
            count($herstel) . " lotten, $boekingen boekingen hersteld" . ($opmerking !== '' ? "; $opmerking" : ''));
        if ($eigen) $pdo->commit();
    } catch (Throwable $e) {
        if ($eigen) $pdo->rollBack();
        throw $e;
    }
    return ['boekingen' => $boekingen];
}
