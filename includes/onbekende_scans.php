<?php
/**
 * Beheer van onbekende_scans: het scherm "Onbekende
 * Producten" onder Admin. De ruwe rijen worden weggeschreven door
 * loggeOnbekendeScans() in includes/transacties.php, hier alleen de
 * leeskant (gegroepeerd per EAN, voor het overzicht) en het afronden
 * (zodra een beheerder er daadwerkelijk een artikel van heeft gemaakt).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Open meldingen, gegroepeerd per EAN -- dezelfde onbekende barcode kan
 * meerdere keren gescand zijn voordat een beheerder het artikel afrondt
 * (elke poging staat als losse rij in onbekende_scans, puur een logboek).
 * Per groep: alle omschrijvingen (nieuwste eerst, voor context), het
 * aantal keer gezien, en de locaties waar het is opgedoken.
 *
 * Sinds
 * maakArtikelenVoorOnbekendeRegels() (includes/transacties.php) bestaat
 * er voor zo'n regel vrijwel altijd al een echt artikel (met de
 * omschrijving als tijdelijke naam) -- 'heeftArtikel' laat de frontend
 * weten of dat zo is, zodat de knop hier naar BEWERKEN van dat bestaande
 * artikel linkt i.p.v. naar het aanmaakformulier (dat zou stuklopen op de
 * UNIQUE-constraint op artikelen.ean). Alleen bij een oudere, nog niet
 * afgeronde melding van vóór deze migratie kan dit nog false zijn.
 */
function getOpenOnbekendeScans(): array {
    $rows = db()->query(
        "SELECT id, ean, gs1_raw, omschrijving, locatie, transactietype, gebruiker_naam, aangemaakt_op
         FROM onbekende_scans
         WHERE status = 'open'
         ORDER BY aangemaakt_op DESC"
    )->fetchAll();

    $groepen = [];
    $volgorde = [];

    foreach ($rows as $r) {
        $ean = $r['ean'];
        if (!isset($groepen[$ean])) {
            $groepen[$ean] = [
                'ean' => $ean,
                'omschrijvingen' => [],
                'locaties' => [],
                'aantalKeerGezien' => 0,
                // v1.1.21: binnengekomen via een patiëntgebonden bestelling?
                // Dan stelt "Maak dit artikel aan" besteltype Eenmalig voor.
                'patientgebonden' => false,
                'eerstGezien' => $r['aangemaakt_op'],
                'laatstGezien' => $r['aangemaakt_op'],
            ];
            $volgorde[] = $ean;
        }

        $g = &$groepen[$ean];
        $g['aantalKeerGezien']++;
        if (($r['transactietype'] ?? '') === 'Patiëntgebonden bestelling') $g['patientgebonden'] = true;
        if ($r['omschrijving'] !== '' && !in_array($r['omschrijving'], $g['omschrijvingen'], true)) {
            $g['omschrijvingen'][] = $r['omschrijving'];
        }
        if ($r['locatie'] && !in_array($r['locatie'], $g['locaties'], true)) {
            $g['locaties'][] = $r['locatie'];
        }
        if ($r['aangemaakt_op'] < $g['eerstGezien']) $g['eerstGezien'] = $r['aangemaakt_op'];
        if ($r['aangemaakt_op'] > $g['laatstGezien']) $g['laatstGezien'] = $r['aangemaakt_op'];
        unset($g);
    }

    if (!empty($groepen)) {
        $eans = array_keys($groepen);
        $placeholders = implode(',', array_fill(0, count($eans), '?'));
        $stmt = db()->prepare("SELECT ean FROM artikelen WHERE ean IN ($placeholders)");
        $stmt->execute($eans);
        $bestaandeEans = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
        foreach ($groepen as $ean => &$g) {
            $g['heeftArtikel'] = isset($bestaandeEans[$ean]);
        }
        unset($g);
    }

    // Meest recent gezien eerst -- dat is waarschijnlijk waar op dit
    // moment de meeste behoefte aan is (net gebeurd, nog vers).
    usort($volgorde, fn($a, $b) => $groepen[$b]['laatstGezien'] <=> $groepen[$a]['laatstGezien']);

    return array_map(fn($ean) => $groepen[$ean], $volgorde);
}

/** Voor de Taken-badge: alleen het aantal unieke openstaande EANs. */
function aantalOpenOnbekendeScans(): int {
    return (int) db()->query(
        "SELECT COUNT(DISTINCT ean) FROM onbekende_scans WHERE status = 'open'"
    )->fetchColumn();
}

/**
 * Markeert alle open meldingen voor dit EAN als 'verwerkt' -- aangeroepen
 * zodra een beheerder het bijbehorende artikel daadwerkelijk heeft
 * aangemaakt (frontend roept dit aan direct na een succesvolle
 * addArtikel()-aanroep voor ditzelfde EAN, zie api/onbekende_scans.php).
 */
function markeerOnbekendeScanVerwerkt(string $ean): array {
    $stmt = db()->prepare(
        "UPDATE onbekende_scans SET status = 'verwerkt', verwerkt_op = NOW() WHERE ean = :ean AND status = 'open'"
    );
    $stmt->execute([':ean' => $ean]);
    return ['success' => true, 'aantal' => $stmt->rowCount()];
}

/**
 * v1.1.21: "Koppel aan bestaand product" voor een melding zonder product
 * (een oudere scan uit een patiëntgebonden bestelling). Koppelen is
 * samenvoegen en daarvoor is een product nodig: maak het daarom eerst aan
 * met de omschrijving uit de scan (besteltype Eenmalig bij een
 * patiëntorder) en boek de uitgestelde ontvangst(en), net als na "Maak dit
 * artikel aan". De meldingen blijven open; het samenvoegen sluit ze af.
 */
function maakProductVoorOnbekendeScan(string $ean, string $gebruikerNaam): array {
    require_once __DIR__ . '/artikelen.php';
    require_once __DIR__ . '/eenmalige_bestellingen.php';
    $ean = normalizeEAN($ean);
    $st = db()->prepare("SELECT omschrijving, transactietype FROM onbekende_scans WHERE ean = ? AND status = 'open' ORDER BY aangemaakt_op DESC");
    $st->execute([$ean]);
    $rijen = $st->fetchAll();
    if (!$rijen) return ['success' => false, 'error' => 'Deze melding staat niet meer open.'];
    $bestaat = db()->prepare('SELECT productnaam FROM artikelen WHERE ean = ?');
    $bestaat->execute([$ean]);
    if (($naam = $bestaat->fetchColumn()) !== false) return ['success' => true, 'ean' => $ean, 'naam' => $naam];
    $naam = '';
    foreach ($rijen as $r) if (trim((string) $r['omschrijving']) !== '') { $naam = trim((string) $r['omschrijving']); break; }
    if ($naam === '') $naam = 'Onbekend product ' . $ean;
    $patient = (bool) array_filter($rijen, fn($r) => $r['transactietype'] === 'Patiëntgebonden bestelling');
    $r = addArtikel(['productnaam' => $naam, 'ean' => $ean, 'lot_tracking' => 'automatisch'] + ($patient ? ['besteltype' => 'Eenmalig'] : []), $gebruikerNaam);
    if (empty($r['success'])) return $r;
    verwerkAchterstalligeEenmaligeBestellingOntvangsten($ean, $gebruikerNaam);
    return ['success' => true, 'ean' => $ean, 'naam' => $naam];
}
