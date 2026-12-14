<?php
/**
 * Verzamelpagina per merk/productlijn (v1.1.9), bijv. alles rond de Supera
 * stents of de Armada ballonnen: producten (met maattabel), voorraad per
 * locatie en kast, loten, verbruik, bestellingen en historie, opgeteld over
 * alle producten met hetzelfde merk (artikelen.merk, hoofdletters maken niet uit).
 * Zie api/productlijn.php en showProductlijn() in assets/js/app.js.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/plekken.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/locaties.php';

function getProductlijnDetail(string $merk, bool $verbergPatient = false): array {
    $merk = trim($merk);
    if ($merk === '') return ['error' => 'Geen merk opgegeven'];
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM artikelen WHERE merk = :m ORDER BY productnaam');
    $st->execute([':m' => $merk]);
    $artikelen = $st->fetchAll();
    if (!$artikelen) return ['error' => "Geen producten gevonden voor \"$merk\""];

    $eans = array_map(fn($a) => (string) $a['ean'], $artikelen);
    $eanSet = array_flip($eans);
    $in = implode(',', array_fill(0, count($eans), '?'));
    $actieveLocaties = actieveLocatieNamen();

    // Voorraad per product per locatie (zelfde bron als de voorraadlijsten).
    $perProductLoc = [];
    foreach (voorraadStatus() as $r) {
        if (!isset($eanSet[(string) $r['ean']])) continue;
        $perProductLoc[(string) $r['ean']][$r['locatie']] = $r;
    }

    // Verbruik per maand (12 maanden) en per product.
    $eersteMaand = (new DateTime('first day of this month'))->modify('-11 months')->format('Y-m-01');
    $st = $pdo->prepare("SELECT ean, DATE_FORMAT(tijdstempel, '%Y-%m') AS maand, SUM(hoeveelheid) AS n
                         FROM transactielog WHERE transactietype = 'Verbruik' AND tijdstempel >= ? AND ean IN ($in)
                         GROUP BY ean, maand");
    $st->execute(array_merge([$eersteMaand], $eans));
    $verbruikPerMaand = [];
    $verbruikPerProduct = [];
    foreach ($st->fetchAll() as $r) {
        $verbruikPerMaand[$r['maand']] = ($verbruikPerMaand[$r['maand']] ?? 0) + (int) $r['n'];
        $verbruikPerProduct[(string) $r['ean']] = ($verbruikPerProduct[(string) $r['ean']] ?? 0) + (int) $r['n'];
    }
    $maanden = [];
    for ($i = 11; $i >= 0; $i--) {
        $m = (new DateTime('first day of this month'))->modify("-$i months")->format('Y-m');
        $maanden[] = ['maand' => $m, 'aantal' => $verbruikPerMaand[$m] ?? 0];
    }

    // Open bestellingen per product.
    $nogBesteld = openOrderResterendPerEan();
    // v1.1.10: ook wat in een open patiëntgebonden bestelling nog binnen moet komen.
    $pst = $pdo->prepare("SELECT e.ean, SUM(GREATEST(COALESCE(e.aantal_aangevraagd, e.hoeveelheid)
                                   - (SELECT COUNT(*) FROM eenmalige_bestelling_items i WHERE i.eenmalige_bestelling_id = e.id AND i.onbekend = 0), 0)) AS n
                          FROM eenmalige_bestellingen e WHERE e.ean IN ($in) AND e.status IN ('Aangevraagd', 'Besteld', 'Ontvangen') GROUP BY e.ean");
    $pst->execute($eans);
    foreach ($pst->fetchAll() as $r) $nogBesteld[$r['ean']] = ($nogBesteld[$r['ean']] ?? 0) + (int) $r['n'];

    // Producten.
    $producten = [];
    $kpi = ['producten' => count($artikelen), 'stuks' => 0, 'waarde' => 0.0, 'verbruik12m' => 0, 'verbruikWaarde12m' => 0.0,
        'inBestelling' => 0, 'tekort' => 0, 'vervaltBinnen90' => 0, 'verlopen' => 0];
    foreach ($artikelen as $a) {
        $ean = (string) $a['ean'];
        $specs = $a['specs'] ? (json_decode((string) $a['specs'], true) ?: []) : [];
        $locs = [];
        $totaal = 0;
        $status = 'OK';
        foreach ($actieveLocaties as $loc) {
            $r = $perProductLoc[$ean][$loc] ?? null;
            $plek = plekVan($a, $loc);
            if (!$r && $plek['max'] === 0 && $plek['kast'] === '') continue;
            $huidig = (int) ($r['huidig'] ?? 0);
            $locs[] = ['locatie' => $loc, 'huidig' => $huidig, 'min' => $plek['min'], 'max' => $plek['max'], 'kast' => $plek['kast'],
                'status' => $r['voorraadStatus'] ?? ''];
            $totaal += $huidig;
            // Slechtste status over de locaties: LEEG > LAAG > OK.
            $rs = $r['voorraadStatus'] ?? '';
            if ($rs === 'LEEG') $status = 'LEEG';
            elseif ($rs === 'LAAG' && $status !== 'LEEG') $status = 'LAAG';
        }
        $prijs = (float) $a['prijs'];
        $verbruik = $verbruikPerProduct[$ean] ?? 0;
        $besteld = (int) ($nogBesteld[$ean] ?? 0);
        $producten[] = [
            'ean' => $ean, 'naam' => $a['productnaam'], 'artikelref' => (string) ($a['artikelref'] ?? ''),
            'besteltype' => $a['besteltype'], 'status' => $a['status'] ?? 'Actief',
            'diameter' => isset($specs['diameter_mm']) && is_numeric($specs['diameter_mm']) ? (float) $specs['diameter_mm'] : null,
            'lengte' => isset($specs['lengte_mm']) && is_numeric($specs['lengte_mm']) ? (float) $specs['lengte_mm'] : null,
            'schacht' => isset($specs['schacht_cm']) && is_numeric($specs['schacht_cm']) ? (float) $specs['schacht_cm'] : null,
            'specs' => array_map(fn($v) => is_numeric($v) ? (float) $v : null, $specs),
            'locaties' => $locs, 'totaal' => $totaal, 'voorraadStatus' => $status,
            'verbruik12m' => $verbruik, 'inBestelling' => $besteld,
        ];
        $kpi['stuks'] += $totaal;
        $kpi['waarde'] += $totaal * $prijs;
        $kpi['verbruik12m'] += $verbruik;
        $kpi['verbruikWaarde12m'] += $verbruik * $prijs;
        $kpi['inBestelling'] += $besteld;
        if ($status !== 'OK') $kpi['tekort']++;
    }
    usort($producten, fn($x, $y) => strnatcasecmp($x['naam'], $y['naam'])); // 4.5 x 60 vóór 4.5 x 120
    $kpi['waarde'] = round($kpi['waarde'], 2);
    $kpi['verbruikWaarde12m'] = round($kpi['verbruikWaarde12m'], 2);

    // Maattabel: de eerste maatcombinatie die minstens 3 producten van deze
    // lijn hebben (diameter x lengte voor stents/ballonnen, French x lengte
    // voor sheaths, dikte x lengte voor voerdraden).
    $maattabel = null;
    $paren = [
        ['diameter_mm', 'lengte_mm', 'Diameter', 'Lengte', 'mm', 'mm'],
        // Vóór de sheathmaten: bij gelijke stand (stentgrafts hebben beide) wint diameter x lengte.
        ['diameter_mm', 'lengte_cm', 'Diameter', 'Lengte', 'mm', 'cm'],
        ['french_size', 'lengte_cm', 'French', 'Lengte', 'F', 'cm'],
        ['sheath_fr', 'lengte_cm', 'French', 'Lengte', 'F', 'cm'],
        ['diameter_inch', 'lengte_cm', 'Dikte', 'Lengte', '"', 'cm'],
    ];
    // De combinatie die de meeste producten dekt.
    usort($paren, function ($x, $y) use ($producten) {
        $tel = fn($pr) => count(array_filter($producten, fn($p) => ($p['specs'][$pr[0]] ?? null) !== null && ($p['specs'][$pr[1]] ?? null) !== null));
        return $tel($y) <=> $tel($x);
    });
    foreach (array_slice($paren, 0, 1) as [$rk, $kk, $rl, $kl, $re, $ke]) {
        $metMaten = array_values(array_filter($producten, fn($p) => ($p['specs'][$rk] ?? null) !== null && ($p['specs'][$kk] ?? null) !== null));
        if (count($metMaten) < 3) continue;
        $rijen = array_values(array_unique(array_map(fn($p) => $p['specs'][$rk], $metMaten)));
        $kolommen = array_values(array_unique(array_map(fn($p) => $p['specs'][$kk], $metMaten)));
        sort($rijen); sort($kolommen);
        $cellen = [];
        foreach ($metMaten as $p) {
            $cellen[(string) $p['specs'][$rk] . 'x' . (string) $p['specs'][$kk]][] = ['ean' => $p['ean'], 'naam' => $p['naam'], 'totaal' => $p['totaal'], 'status' => $p['voorraadStatus'], 'schacht' => $p['schacht']];
        }
        $maattabel = ['rijen' => $rijen, 'kolommen' => $kolommen, 'cellen' => $cellen,
            'rijLabel' => $rl, 'kolomLabel' => $kl, 'rijEenheid' => $re, 'kolomEenheid' => $ke, 'buiten' => count($producten) - count($metMaten)];
        break;
    }
    foreach ($producten as &$p) unset($p['specs']);
    unset($p);

    // Voorraad per locatie en kast.
    $kasten = [];
    $kastInfo = [];
    foreach ($pdo->query('SELECT id, naam, noodvoorraad FROM kasten') as $k) $kastInfo[(int) $k['id']] = $k;
    $inT = sqlInList(TRANSACTIETYPES_INKOMEND);
    $uitT = sqlInList(TRANSACTIETYPES_UITGAAND);
    $st = $pdo->prepare("SELECT locatie, kast_id,
                                SUM(CASE WHEN transactietype IN ($inT) THEN hoeveelheid ELSE 0 END)
                                - SUM(CASE WHEN transactietype IN ($uitT) THEN hoeveelheid ELSE 0 END) AS huidig,
                                COUNT(DISTINCT ean) AS producten
                         FROM transactielog WHERE ean IN ($in) GROUP BY locatie, kast_id HAVING huidig <> 0");
    $st->execute($eans);
    foreach ($st->fetchAll() as $r) {
        if (!in_array($r['locatie'], $actieveLocaties, true)) continue;
        $k = $r['kast_id'] !== null ? ($kastInfo[(int) $r['kast_id']] ?? null) : null;
        $kasten[$r['locatie']][] = ['kast' => $k['naam'] ?? '', 'nood' => (bool) ($k['noodvoorraad'] ?? false), 'huidig' => (int) $r['huidig'], 'producten' => (int) $r['producten']];
    }
    $perLocatie = [];
    foreach ($kasten as $loc => $lijst) {
        usort($lijst, fn($x, $y) => $y['huidig'] <=> $x['huidig']);
        $perLocatie[] = ['locatie' => $loc, 'huidig' => array_sum(array_column($lijst, 'huidig')), 'kasten' => $lijst];
    }

    // Loten (op voorraad), met de kast(en) waar ze liggen.
    $naamPerEan = array_column($artikelen, 'productnaam', 'ean');
    $loten = [];
    foreach (voorraadLot() as $l) {
        if (!isset($eanSet[(string) $l['ean']]) || (int) $l['huidig'] <= 0) continue;
        $kastenLot = plekLotKasten((string) $l['ean'])[$l['locatie'] . '|' . $l['lot'] . '|' . $l['vervaldatum_sql']] ?? [];
        $loten[] = ['ean' => (string) $l['ean'], 'naam' => $naamPerEan[$l['ean']] ?? $l['product'], 'lot' => $l['lot'],
            'vervaldatum' => $l['vervaldatum'], 'vervaldatumSql' => $l['vervaldatum_sql'], 'dagen' => $l['daysLeft'],
            'locatie' => $l['locatie'], 'huidig' => (int) $l['huidig'], 'status' => $l['status'], 'kasten' => $kastenLot];
        if ($l['daysLeft'] !== null) {
            if ($l['daysLeft'] < 0) $kpi['verlopen'] += (int) $l['huidig'];
            elseif ($l['daysLeft'] <= 90) $kpi['vervaltBinnen90'] += (int) $l['huidig'];
        }
    }
    usort($loten, fn($x, $y) => [$x['vervaldatumSql'] ?? '9999', $x['naam']] <=> [$y['vervaldatumSql'] ?? '9999', $y['naam']]);

    // Transacties (laatste 40) en bestellingen (laatste 30).
    $st = $pdo->prepare("SELECT t.tijdstempel, t.ean, t.transactietype, t.hoeveelheid, t.lot, t.locatie, k.naam AS kast, t.aangemaakt_door, t.specialist
                         FROM transactielog t LEFT JOIN kasten k ON k.id = t.kast_id WHERE t.ean IN ($in) ORDER BY t.tijdstempel DESC, t.id DESC LIMIT 40");
    $st->execute($eans);
    $transacties = array_map(fn($r) => $r + ['naam' => $naamPerEan[$r['ean']] ?? $r['ean']], $st->fetchAll());
    $st = $pdo->prepare("SELECT id, tijdstempel, ean, hoeveelheid_besteld, hoeveelheid_ontvangen, besteller FROM orders WHERE ean IN ($in) ORDER BY tijdstempel DESC LIMIT 30");
    $st->execute($eans);
    $bestellingen = array_map(fn($r) => $r + ['naam' => $naamPerEan[$r['ean']] ?? $r['ean'], 'soort' => 'order',
        'status' => orderStatus((int) $r['hoeveelheid_besteld'], (int) $r['hoeveelheid_ontvangen'])], $st->fetchAll());
    // Patiëntgebonden bestellingen van deze lijn (v1.1.10).
    $st = $pdo->prepare("SELECT e.id, e.aanvraag_id, e.tijdstempel, e.ean, e.besteller, e.status, e.procedure_type, e.specialist, e.ordernummer, e.patientnummer,
                                COALESCE(e.aantal_aangevraagd, e.hoeveelheid) AS hoeveelheid_besteld,
                                (SELECT COUNT(*) FROM eenmalige_bestelling_items i WHERE i.eenmalige_bestelling_id = e.id AND i.onbekend = 0) AS hoeveelheid_ontvangen
                         FROM eenmalige_bestellingen e WHERE e.ean IN ($in) ORDER BY e.tijdstempel DESC LIMIT 30");
    $st->execute($eans);
    foreach ($st->fetchAll() as $r) {
        // Let op: array_merge (niet +), anders blijft het echte patiëntnummer staan.
        $bestellingen[] = array_merge($r, ['naam' => $naamPerEan[$r['ean']] ?? $r['ean'], 'soort' => 'patient',
            'patientnummer' => ($r['patientnummer'] ?? '') === '' ? null : ($verbergPatient ? '••••' : $r['patientnummer'])]);
    }
    usort($bestellingen, fn($x, $y) => strcmp((string) $y['tijdstempel'], (string) $x['tijdstempel']));
    $bestellingen = array_slice($bestellingen, 0, 40);

    // Producent(en) van de lijn.
    $producenten = array_values(array_unique(array_filter(array_map(fn($a) => (string) ($a['producent'] ?? ''), $artikelen))));
    $producentInfo = [];
    foreach ($producenten as $p) {
        $q = $pdo->prepare('SELECT id FROM producenten WHERE naam = :n');
        $q->execute([':n' => $p]);
        $producentInfo[] = ['naam' => $p, 'id' => ($id = $q->fetchColumn()) !== false ? (int) $id : null];
    }
    $categorieen = array_values(array_unique(array_filter(array_map(fn($a) => (string) ($a['categorie'] ?? ''), $artikelen))));

    return [
        'merk' => $artikelen[0]['merk'], 'producenten' => $producentInfo, 'categorieen' => $categorieen,
        'kpi' => $kpi, 'producten' => $producten, 'maattabel' => $maattabel, 'perLocatie' => $perLocatie,
        'loten' => $loten, 'verbruikPerMaand' => $maanden, 'transacties' => $transacties, 'bestellingen' => $bestellingen,
    ];
}
