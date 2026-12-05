<?php
/**
 * Rapportage (v1.0.77): alle cijfers voor de rapportagesectie in één
 * aanroep (api/rapportage.php). Combineert alleen bestaande, al geteste
 * berekeningen (voorraadStatus(), voorraadLot(), getVerbruiksTrends(),
 * getOpenOrders(), getBestellersData(), getOnvolledigeProducten(),
 * leaderboard) tot zeven onderdelen:
 *
 *   voorraad      waarde per locatie, categorie en besteltype; duurste
 *                 producten; aantal posities onder minimum.
 *   verbruik      de volledige getVerbruiksTrends()-set, plus verbruik per
 *                 procedure en per specialist (laatste 90 dagen).
 *   houdbaarheid  voorraadwaarde per vervaltermijn, loten die binnen 90
 *                 dagen vervallen (of al vervallen zijn), afgeboekt en
 *                 "net op tijd gebruikt" over de laatste 12 maanden.
 *   bestellingen  open orders, doorlooptijd van afgeronde orders, wat nog
 *                 handmatig besteld moet worden, open eenmalige bestellingen.
 *   datakwaliteit per controle hoeveel actieve producten in orde zijn, en de
 *                 producten met de meeste openstaande punten.
 *   team          scans en procedures deze maand, PICC-rotatie.
 *
 * Houdbaarheidsdata ("houdbaarheid" in getOnvolledigeProducten()) telt niet
 * mee in de datakwaliteitsscore: die vult zich vanzelf zodra een product
 * met een vervaldatum wordt ontvangen, daar valt niets aan te doen.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/dashboards.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/compleetheid.php';
require_once __DIR__ . '/leaderboard.php';
require_once __DIR__ . '/eenmalige_bestellingen.php';

/** Vervaltermijnen (dagen tot vervaldatum, bovengrens inclusief). */
const RAPPORTAGE_VERVAL_BUCKETS = [
    ['sleutel' => 'verlopen', 'tot' => -1],
    ['sleutel' => 'd30', 'tot' => 30],
    ['sleutel' => 'd90', 'tot' => 90],
    ['sleutel' => 'd180', 'tot' => 180],
    ['sleutel' => 'd365', 'tot' => 365],
    ['sleutel' => 'langer', 'tot' => PHP_INT_MAX],
];

function getRapportage(): array {
    $artikelen = artikelenMap();
    $status = voorraadStatus();

    return [
        'voorraad' => rapportageVoorraad($status, $artikelen),
        'verbruik' => rapportageVerbruik(),
        'houdbaarheid' => rapportageHoudbaarheid($artikelen),
        'bestellingen' => rapportageBestellingen($artikelen),
        'datakwaliteit' => rapportageDatakwaliteit($artikelen),
        'team' => [
            'leaderboard' => getLeaderboardData('maand', null),
            'picc' => getPiccRotatie(),
        ],
        'gegenereerdOp' => date('Y-m-d H:i'),
    ];
}

function rapportageVoorraad(array $status, array $artikelen): array {
    $perLocatie = [];
    $perCategorie = [];
    $perBesteltype = ['Automatisch' => 0.0, 'Handmatig' => 0.0, 'Eenmalig' => 0.0];
    $perEan = [];
    $onderMin = ['Automatisch' => 0, 'Handmatig' => 0, 'Eenmalig' => 0];
    $leeg = 0;
    $totaal = 0.0;
    $stuks = 0;

    foreach ($status as $r) {
        $ean = (string) $r['ean'];
        $a = $artikelen[$ean] ?? null;
        if ($a === null) continue;
        $huidig = max(0, (int) $r['huidig']);
        $waarde = $huidig * (float) $r['prijs'];
        $totaal += $waarde;
        $stuks += $huidig;
        $loc = (string) $r['locatie'];
        $perLocatie[$loc] ??= ['naam' => $loc, 'waarde' => 0.0, 'stuks' => 0];
        $perLocatie[$loc]['waarde'] += $waarde;
        $perLocatie[$loc]['stuks'] += $huidig;
        $cat = ($a['categorie'] ?? '') ?: 'Onbekend';
        $perCategorie[$cat] ??= ['naam' => $cat, 'waarde' => 0.0, 'stuks' => 0];
        $perCategorie[$cat]['waarde'] += $waarde;
        $perCategorie[$cat]['stuks'] += $huidig;
        $bt = (string) ($a['besteltype'] ?? 'Automatisch');
        $perBesteltype[$bt] = ($perBesteltype[$bt] ?? 0) + $waarde;
        $perEan[$ean] ??= ['ean' => $ean, 'naam' => $a['productnaam'], 'categorie' => $cat, 'besteltype' => $bt, 'stuks' => 0, 'waarde' => 0.0];
        $perEan[$ean]['stuks'] += $huidig;
        $perEan[$ean]['waarde'] += $waarde;
        if (($a['status'] ?? 'Actief') === 'Actief' && locatieSlotVoorNaam($loc) !== 'berging'
            && in_array($r['voorraadStatus'], ['LAAG', 'LEEG'], true)) {
            $onderMin[$bt] = ($onderMin[$bt] ?? 0) + 1;
            if ($r['voorraadStatus'] === 'LEEG') $leeg++;
        }
    }

    $sorteer = fn(array $lijst) => array_values(array_map(function ($x) {
        $x['waarde'] = round($x['waarde'], 2);
        return $x;
    }, (function ($l) { usort($l, fn($p, $q) => $q['waarde'] <=> $p['waarde']); return $l; })(array_values($lijst))));

    $producten = $sorteer($perEan);
    return [
        'totaal' => round($totaal, 2),
        'stuks' => $stuks,
        'producten' => count(array_filter($producten, fn($p) => $p['stuks'] > 0)),
        'perLocatie' => $sorteer($perLocatie),
        'perCategorie' => $sorteer($perCategorie),
        'perBesteltype' => array_map(fn($w) => round($w, 2), $perBesteltype),
        'topProducten' => array_slice($producten, 0, 10),
        'onderMinimum' => $onderMin,
        'leeg' => $leeg,
    ];
}

function rapportageVerbruik(): array {
    $trends = getVerbruiksTrends();
    // Per procedure en per specialist, laatste 90 dagen. Een procedure is
    // één scanronde (batch_id), zelfde definitie als getVerbruiksgebruik().
    $rows = db()->query(
        "SELECT batch_id, specialist, procedure_type, hoeveelheid, COALESCE(prijs_op_moment, 0) AS prijs, tijdstempel
         FROM transactielog
         WHERE transactietype = 'Verbruik' AND tijdstempel >= NOW() - INTERVAL 90 DAY"
    )->fetchAll();
    $perProcedure = [];
    $perSpecialist = [];
    $zonderProcedure = 0;
    foreach ($rows as $r) {
        $waarde = (int) $r['hoeveelheid'] * (float) $r['prijs'];
        $moment = $r['batch_id'] ?? ($r['specialist'] . '|' . $r['procedure_type'] . '|' . $r['tijdstempel']);
        $pt = trim((string) $r['procedure_type']);
        if ($pt === '') {
            $zonderProcedure += (int) $r['hoeveelheid'];
        } else {
            $perProcedure[$pt] ??= ['naam' => $pt, 'stuks' => 0, 'waarde' => 0.0, 'momenten' => []];
            $perProcedure[$pt]['stuks'] += (int) $r['hoeveelheid'];
            $perProcedure[$pt]['waarde'] += $waarde;
            $perProcedure[$pt]['momenten'][$moment] = true;
        }
        $sp = trim((string) $r['specialist']);
        if ($sp !== '') {
            $perSpecialist[$sp] ??= ['naam' => $sp, 'stuks' => 0, 'waarde' => 0.0, 'momenten' => []];
            $perSpecialist[$sp]['stuks'] += (int) $r['hoeveelheid'];
            $perSpecialist[$sp]['waarde'] += $waarde;
            $perSpecialist[$sp]['momenten'][$moment] = true;
        }
    }
    $afronden = function (array $lijst): array {
        $uit = array_map(function ($x) {
            $n = count($x['momenten']);
            return ['naam' => $x['naam'], 'stuks' => $x['stuks'], 'waarde' => round($x['waarde'], 2),
                'procedures' => $n, 'perProcedure' => $n ? round($x['waarde'] / $n, 2) : 0];
        }, array_values($lijst));
        usort($uit, fn($a, $b) => $b['waarde'] <=> $a['waarde']);
        return $uit;
    };
    return $trends + [
        'perProcedure' => $afronden($perProcedure),
        'perSpecialist' => $afronden($perSpecialist),
        'zonderProcedure' => $zonderProcedure,
    ];
}

function rapportageHoudbaarheid(array $artikelen): array {
    $buckets = [];
    foreach (RAPPORTAGE_VERVAL_BUCKETS as $b) $buckets[$b['sleutel']] = ['sleutel' => $b['sleutel'], 'stuks' => 0, 'waarde' => 0.0, 'loten' => 0];
    $zonderDatum = ['stuks' => 0, 'waarde' => 0.0];
    $binnenkort = [];
    foreach (voorraadLot() as $l) {
        $huidig = (int) $l['huidig'];
        if ($huidig <= 0) continue;
        $ean = (string) $l['ean'];
        $prijs = (float) ($artikelen[$ean]['prijs'] ?? 0);
        $waarde = $huidig * $prijs;
        $dagen = $l['daysLeft'];
        if ($dagen === null || $dagen === '') {
            $zonderDatum['stuks'] += $huidig;
            $zonderDatum['waarde'] += $waarde;
            continue;
        }
        $dagen = (int) $dagen;
        foreach (RAPPORTAGE_VERVAL_BUCKETS as $b) {
            if ($dagen <= $b['tot']) {
                $buckets[$b['sleutel']]['stuks'] += $huidig;
                $buckets[$b['sleutel']]['waarde'] += $waarde;
                $buckets[$b['sleutel']]['loten']++;
                break;
            }
        }
        if ($dagen <= 90) {
            $binnenkort[] = [
                'ean' => $ean, 'naam' => $artikelen[$ean]['productnaam'] ?? $l['product'], 'lot' => $l['lot'],
                'locatie' => $l['locatie'], 'vervaldatum' => $l['vervaldatum'], 'dagen' => $dagen,
                'stuks' => $huidig, 'waarde' => round($waarde, 2), 'status' => $l['status'],
            ];
        }
    }
    usort($binnenkort, fn($a, $b) => [$a['dagen'], -$a['waarde']] <=> [$b['dagen'], -$b['waarde']]);

    $afgeboekt = db()->query(
        "SELECT COALESCE(SUM(hoeveelheid), 0) AS stuks, COALESCE(SUM(hoeveelheid * COALESCE(prijs_op_moment, 0)), 0) AS waarde
         FROM transactielog WHERE transactietype = 'Vervallen' AND tijdstempel >= NOW() - INTERVAL 365 DAY"
    )->fetch(PDO::FETCH_ASSOC);

    return [
        'buckets' => array_values(array_map(function ($b) { $b['waarde'] = round($b['waarde'], 2); return $b; }, $buckets)),
        'zonderDatum' => ['stuks' => $zonderDatum['stuks'], 'waarde' => round($zonderDatum['waarde'], 2)],
        'binnenkort' => $binnenkort,
        'afgeboekt12m' => ['stuks' => (int) $afgeboekt['stuks'], 'waarde' => round((float) $afgeboekt['waarde'], 2)],
        'verplaatsadviezen' => count(getVerplaatsAdviesOverzichtVeilig()),
    ];
}

/** Verplaatsadvies-telling zonder dat een fout de hele rapportage breekt. */
function getVerplaatsAdviesOverzichtVeilig(): array {
    try {
        if (!function_exists('getVerplaatsAdviesOverzicht')) require_once __DIR__ . '/verplaatsadvies.php';
        return getVerplaatsAdviesOverzicht();
    } catch (Throwable $e) {
        return [];
    }
}

function rapportageBestellingen(array $artikelen): array {
    $open = getOpenOrders();
    $openWaarde = 0.0;
    $teOntvangen = 0;
    foreach ($open as &$o) {
        $o['waarde'] = round((int) $o['nog'] * (float) ($artikelen[(string) $o['ean']]['prijs'] ?? 0), 2);
        $openWaarde += $o['waarde'];
        $teOntvangen += (int) $o['nog'];
    }
    unset($o);

    $doorloop = db()->query(
        "SELECT COUNT(*) AS n, AVG(DATEDIFF(laatst_ontvangen_op, tijdstempel)) AS gem,
                MAX(DATEDIFF(laatst_ontvangen_op, tijdstempel)) AS max_dagen
         FROM orders
         WHERE hoeveelheid_ontvangen >= hoeveelheid_besteld AND laatst_ontvangen_op IS NOT NULL
           AND laatst_ontvangen_op >= NOW() - INTERVAL 365 DAY"
    )->fetch(PDO::FETCH_ASSOC);

    $teBestellen = array_map(fn($r) => [
        'ean' => $r['ean'], 'naam' => $r['naam'], 'aantal' => (int) $r['totaalNodig'],
        'dozen' => $r['dozenNodig'] ?? null, 'bestelStatus' => $r['bestelStatus'] ?? '',
    ], getBestellersData());

    $eenmalig = getOpenEenmaligeBestellingen();

    return [
        'open' => $open,
        'openAantal' => count($open),
        'openWaarde' => round($openWaarde, 2),
        'teOntvangen' => $teOntvangen,
        'langOpen' => count(array_filter($open, fn($o) => (int) $o['dagenOpen'] > 14)),
        'doorlooptijd' => [
            'orders' => (int) $doorloop['n'],
            'gemiddeld' => $doorloop['gem'] !== null ? round((float) $doorloop['gem'], 1) : null,
            'max' => $doorloop['max_dagen'] !== null ? (int) $doorloop['max_dagen'] : null,
        ],
        'teBestellen' => $teBestellen,
        'eenmaligOpen' => count($eenmalig),
    ];
}

function rapportageDatakwaliteit(array $artikelen): array {
    $actief = array_filter($artikelen, fn($a) => ($a['status'] ?? 'Actief') === 'Actief');
    $totaal = count($actief);
    $perPunt = [];
    $producten = [];
    $zonderPunten = 0;
    foreach (getOnvolledigeProducten() as $p) {
        $ean = (string) $p['ean'];
        if (!isset($actief[$ean]) && !isset($actief[(int) $ean])) continue;
        $punten = array_values(array_filter($p['ontbrekend'], fn($o) => $o !== 'houdbaarheid'));
        foreach ($p['ontbrekend'] as $o) $perPunt[$o] = ($perPunt[$o] ?? 0) + 1;
        if ($punten) $producten[] = ['ean' => $ean, 'naam' => $p['naam'], 'punten' => $punten];
    }
    $zonderPunten = $totaal - count($producten);
    usort($producten, fn($a, $b) => [count($b['punten']), $a['naam']] <=> [count($a['punten']), $b['naam']]);
    arsort($perPunt);
    $lijst = [];
    foreach ($perPunt as $punt => $n) $lijst[] = ['punt' => $punt, 'aantal' => $n, 'inOrde' => $totaal - $n];

    return [
        'totaal' => $totaal,
        'compleet' => $zonderPunten,
        'score' => $totaal ? (int) round($zonderPunten / $totaal * 100) : 100,
        'perPunt' => $lijst,
        'teVerbeteren' => array_slice($producten, 0, 25),
        'teVerbeterenAantal' => count($producten),
    ];
}
