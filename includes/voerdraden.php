<?php
/**
 * Voerdradengids (v1.1.9): alle voerdraden uit de categorie "Voerdraad",
 * gegroepeerd per familie, met eigenschappen, inzet en de actuele voorraad.
 *
 * De vakinhoud (VOERDRAAD_FAMILIES) is een oriëntatie voor het team en
 * vervangt nooit de gebruiksaanwijzing (IFU) of de keuze van de behandelaar.
 * De schalen (ondersteuning, tip, glijden) zijn relatief: 1 = laag, 5 = hoog.
 * Een product hoort bij de eerste familie waarvan 'match' (regex op
 * productnaam + merk) past; nieuwe voerdraden zonder familie komen onder
 * "Overige voerdraden" en zijn dus nooit onzichtbaar.
 * Zie api/voerdraden.php en showVoerdraden() in assets/js/app.js.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/plekken.php';
require_once __DIR__ . '/locaties.php';

const VOERDRAAD_GROEPEN = [
    'start'    => ['icoon' => '🚪', 'titel' => 'Start- en standaarddraden', 'uitleg' => 'Voor de punctie, het inbrengen van een sheath en het opvoeren of wisselen van diagnostische katheters. Glad door PTFE, gemiddelde steun.'],
    'hydrofiel' => ['icoon' => '💧', 'titel' => 'Hydrofiele navigatiedraden', 'uitleg' => 'Zeer glad als ze nat zijn. Ze vinden hun weg door bochtige vaten en passeren stenoses. Om een vat selectief op te zoeken.'],
    'steun'    => ['icoon' => '🏗️', 'titel' => 'Ondersteunende (stijve) draden', 'uitleg' => 'Een stijve schacht als rails voor grote sheaths, stents, stentgrafts en drains. Niet om mee te navigeren: eerst positie met een andere draad, dan wisselen via een katheter.'],
    'p018'     => ['icoon' => '🦵', 'titel' => '0,018" werkdraden', 'uitleg' => 'Voor PTA en stents in kleinere vaten (onderbeen, nier, viscerale takken), op 0,018"-ballonnen en -stents.'],
    'p014'     => ['icoon' => '🎯', 'titel' => '0,014" draden', 'uitleg' => 'Dunne draden voor de kleinste vaten en voor occlusies (onder de knie, voet). Van zachte werkdraad tot penetrerende occlusiedraad.'],
    'micro'    => ['icoon' => '🧠', 'titel' => 'Microdraden', 'uitleg' => 'Voor microkatheters bij embolisatie en coilen: zacht, vormbaar en goed stuurbaar.'],
    'overig'   => ['icoon' => '🧵', 'titel' => 'Overige voerdraden', 'uitleg' => 'Voerdraden waar (nog) geen beschrijving voor is.'],
];

const VOERDRAAD_FAMILIES = [
    [
        'id' => 'starter', 'groep' => 'start', 'naam' => 'STARTER', 'match' => '/starter/i',
        'kern' => 'RVS, PTFE-coating', 'steun' => 2, 'tip' => 2, 'glad' => 2,
        'kort' => 'Korte, eenvoudige draad om een sheath in te brengen na de punctie.',
        'inzet' => ['Sheath of introducer inbrengen (40 cm)', 'Korte toegang en wissel (80 cm)'],
        'sterk' => ['Kort en hanteerbaar: geen lange draad op het steriele veld', 'Voorspelbaar en goedkoop'],
        'letop' => ['Te kort om een katheter over te wisselen'],
    ],
    [
        'id' => 'emerald', 'groep' => 'start', 'naam' => 'EMERALD', 'match' => '/emerald/i',
        'kern' => 'RVS, PTFE-coating', 'steun' => 2, 'tip' => 2, 'glad' => 2,
        'kort' => 'De klassieke "werkpaard"-draad voor diagnostiek: katheters opvoeren en wisselen.',
        'inzet' => ['Diagnostische katheter opvoeren (175 cm)', 'Katheter wisselen (260 cm, wissellengte)'],
        'sterk' => ['Betrouwbaar, goed zichtbaar, niet glibberig', 'Prima steun voor diagnostische katheters'],
        'letop' => ['Niet bedoeld om nauwe of bochtige stenoses te passeren: dan een hydrofiele draad'],
    ],
    [
        'id' => 'radifocus-stiff', 'groep' => 'hydrofiel', 'naam' => 'Radifocus M Stiff', 'match' => '/radifocus.*stiff/i',
        'kern' => 'Nitinol, polyurethaan mantel, hydrofiele M-coating', 'steun' => 3, 'tip' => 2, 'glad' => 5,
        'kort' => 'Hydrofiele draad met een stuggere schacht: navigeren én een katheter of sheath goed volgen.',
        'inzet' => ['Bochtige vaten waar een gewone Radifocus te weinig steun geeft', 'Katheter of kleine sheath laten volgen over een hydrofiele draad', 'Cross-over over de aortabifurcatie'],
        'sterk' => ['Combineert het glijden van de Radifocus met meer steun', 'Knikvast (nitinol)'],
        'letop' => ['Blijft glad: let op dat de draad niet doorschiet of subintimaal gaat', 'Niet terugtrekken door een metalen naald (mantel kan afschuren)', 'Nat houden'],
    ],
    [
        'id' => 'radifocus', 'groep' => 'hydrofiel', 'naam' => 'Radifocus Guidewire M', 'match' => '/radifocus|terumo/i',
        'kern' => 'Nitinol, polyurethaan mantel, hydrofiele M-coating', 'steun' => 1, 'tip' => 1, 'glad' => 5,
        'kort' => 'Dé "glidewire": glad, knikvast en stuurbaar. Vindt de weg waar een gewone draad vastloopt.',
        'inzet' => ['Selectief een vat opzoeken (met een gevormde katheter)', 'Stenose of bochtig traject passeren', '0,018" voor kleinere katheters en vaten'],
        'sterk' => ['Zeer glad en knikvast (nitinol keert terug naar zijn vorm)', 'Goede torsie: de gebogen tip is te sturen', 'Goed zichtbaar door wolfraam in de mantel'],
        'letop' => ['Kan makkelijk subintimaal gaan of een dissectie maken: tip in beeld houden', 'Niet terugtrekken door een metalen naald (mantel kan afschuren)', 'Nat houden, anders wordt hij stroef', 'Weinig steun: voor grote sheaths of stents wisselen naar een stijve draad'],
    ],
    [
        'id' => 'amplatz-extra', 'groep' => 'steun', 'naam' => 'Amplatz Extra Stiff (Cook)', 'match' => '/amplatz extra stiff/i',
        'kern' => 'RVS, PTFE-coating', 'steun' => 4, 'tip' => 2, 'glad' => 2,
        'kort' => 'Stijve schacht met een flexibele tip: de standaard steundraad voor sheaths, stents en drains.',
        'inzet' => ['Grote sheath opvoeren', 'Stent of stentgraft plaatsen', 'Drain of nefrostomie inbrengen (80 cm)'],
        'sterk' => ['Veel steun, rechte "rails" door bochten', 'Zachte tip beperkt het risico op vaatschade'],
        'letop' => ['Niet om mee te navigeren: via een katheter op zijn plek brengen', 'Tip altijd in beeld: de stijve schacht kan bij doorschuiven schade geven'],
    ],
    [
        'id' => 'amplatz-super', 'groep' => 'steun', 'naam' => 'Amplatz Super Stiff (Boston)', 'match' => '/amplatz super stiff/i',
        'kern' => 'RVS, PTFE-coating', 'steun' => 4, 'tip' => 2, 'glad' => 2,
        'kort' => 'Vergelijkbaar met de Amplatz Extra Stiff van Cook: stijve steundraad met flexibele tip.',
        'inzet' => ['Sheath, stent of drain opvoeren', 'Korte versie (75 cm) voor drainage en korte trajecten'],
        'sterk' => ['Veel steun bij een korte lengte'],
        'letop' => ['Niet om mee te navigeren', 'Kort: niet geschikt om lange katheters over te wisselen'],
    ],
    [
        'id' => 'meier', 'groep' => 'steun', 'naam' => 'Back-Up Meier', 'match' => '/meier/i',
        'kern' => 'RVS, PTFE-coating', 'steun' => 5, 'tip' => 2, 'glad' => 2,
        'kort' => 'Zeer stijve steundraad met een J-tip, voor grote devices in de aorta.',
        'inzet' => ['Stentgraft (EVAR) opvoeren', 'Grote sheaths en devices door bochtige iliacale vaten'],
        'sterk' => ['Maximale steun, rekt bochtige vaten recht', 'J-tip is atraumatisch'],
        'letop' => ['Alleen via een katheter positioneren', 'Kan vaten zo rechtrekken dat de beeldvorming verandert'],
    ],
    [
        'id' => 'lunderquist', 'groep' => 'steun', 'naam' => 'Lunderquist Extra Stiff', 'match' => '/lunderquist/i',
        'kern' => 'RVS, PTFE-coating', 'steun' => 5, 'tip' => 2, 'glad' => 2,
        'kort' => 'De stijfste steundraad in de kast, voor (thoracale) stentgrafts.',
        'inzet' => ['EVAR en TEVAR: grote stentgraft-delivery systems', 'Zeer bochtige of verkalkte iliacale toegang'],
        'sterk' => ['Uiterst stijf: devices volgen ook door lastige bochten'],
        'letop' => ['Alleen via een katheter positioneren en de tip continu bewaken', 'Ongeschikt voor kleine of fragiele vaten'],
    ],
    [
        'id' => 'v18', 'groep' => 'p018', 'naam' => 'V-18 Control Wire', 'match' => '/v-18|control ?wire/i',
        'kern' => 'RVS, hydrofiel distaal', 'steun' => 3, 'tip' => 2, 'glad' => 3,
        'kort' => 'Veelzijdige 0,018"-werkdraad met goede steun, torsie en een vormbare tip.',
        'inzet' => ['PTA en stent in onderbeen, nier of viscerale takken', 'Ballon of stent op 0,018" opvoeren'],
        'sterk' => ['Goede balans tussen stuurbaarheid en steun', 'Tip naar wens te vormen'],
        'letop' => ['Bij een harde occlusie eventueel eerst een occlusiedraad'],
    ],
    [
        'id' => 'thruway', 'groep' => 'p018', 'naam' => 'Thruway', 'match' => '/thruway/i',
        'kern' => 'RVS, siliconen-coating', 'steun' => 3, 'tip' => 2, 'glad' => 2,
        'kort' => 'Ondersteunende 0,018"-draad met een taps toelopende tip, in wissellengte (300 cm).',
        'inzet' => ['Steun bij PTA en stent in kleinere vaten', 'Ballonnen en stents wisselen (300 cm)'],
        'sterk' => ['Stabiele rails op een lange lengte'],
        'letop' => ['Minder glad dan een hydrofiele draad: niet de eerste keus om te passeren'],
    ],
    [
        'id' => 'command18', 'groep' => 'p018', 'naam' => 'Command 18', 'match' => '/command 18/i',
        'kern' => 'Hydrofiele coating', 'steun' => 3, 'tip' => 3, 'glad' => 4,
        'kort' => 'Hydrofiele 0,018"-draad om laesies te passeren én ballon of stent op te voeren.',
        'inzet' => ['Stenoses en occlusies in onderbeen en femoropopliteaal passeren', 'Daarna ballon of stent op dezelfde draad'],
        'sterk' => ['Glad, met meer steun dan een pure navigatiedraad'],
        'letop' => ['Hydrofiel: let op subintimaal verloop'],
    ],
    [
        'id' => 'sion', 'groep' => 'p014', 'naam' => 'SION black', 'match' => '/sion/i',
        'kern' => 'Polymeer-mantel, hydrofiele coating', 'steun' => 1, 'tip' => 1, 'glad' => 5,
        'kort' => 'Zachte, gladde 0,014"-werkdraad die soepel door bochtige kleine vaten gaat.',
        'inzet' => ['Kleine of bochtige vaten (onder de knie, voet)', 'Eerste draad in een lastig klein traject'],
        'sterk' => ['Zeer zacht en atraumatisch', 'Goede torsie voor zo\'n zachte draad'],
        'letop' => ['Weinig steun: bij het opvoeren van ballon of stent eventueel wisselen'],
    ],
    [
        'id' => 'command-es', 'groep' => 'p014', 'naam' => 'Command ES', 'match' => '/command es/i',
        'kern' => 'Hydrofiele coating', 'steun' => 3, 'tip' => 2, 'glad' => 4,
        'kort' => '0,014"-draad met extra steun (ES = Extra Support), in wissellengte.',
        'inzet' => ['Ballon en stent onder de knie opvoeren', 'Als steundraad na passeren met een zachtere draad'],
        'sterk' => ['Meer steun dan een gewone 0,014"-werkdraad'],
        'letop' => ['Hydrofiel: tip in beeld houden'],
    ],
    [
        'id' => 'winn', 'groep' => 'p014', 'naam' => 'Winn 80', 'match' => '/winn/i',
        'kern' => 'Hydrofiele coating (Turbocoat)', 'steun' => 2, 'tip' => 3, 'glad' => 4,
        'kort' => 'Hydrofiele 0,014"-draad met een stuggere tip, voor het passeren van occlusies.',
        'inzet' => ['(Chronische) occlusie passeren als een zachte draad niet lukt'],
        'sterk' => ['Glad en toch genoeg tipkracht om door een occlusie te gaan'],
        'letop' => ['Hogere kans op perforatie of subintimaal verloop dan een zachte draad'],
    ],
    [
        'id' => 'astato', 'groep' => 'p014', 'naam' => 'Astato XS 40', 'match' => '/astato/i',
        'kern' => 'Hydrofiele coating, zeer stijve tip', 'steun' => 3, 'tip' => 5, 'glad' => 3,
        'kort' => 'Penetrerende occlusiedraad: zeer stijve tip voor harde, verkalkte occlusies.',
        'inzet' => ['Harde, verkalkte occlusie die met andere draden niet te passeren is'],
        'sterk' => ['Maximale tipkracht in de kast'],
        'letop' => ['Hoog risico op perforatie: alleen gericht en met ondersteunende katheter', 'Na passeren meestal wisselen naar een zachtere werkdraad'],
    ],
    [
        'id' => 'transend', 'groep' => 'micro', 'naam' => 'Transend', 'match' => '/transend/i',
        'kern' => 'Hydrofiele ICE-coating, vormbare tip', 'steun' => 1, 'tip' => 1, 'glad' => 5,
        'kort' => 'Microdraad met een vormbare tip, om een microkatheter selectief te plaatsen.',
        'inzet' => ['Microkatheter navigeren voor embolisatie', 'Kleine, bochtige takken'],
        'sterk' => ['Zacht, goed stuurbaar, tip zelf te vormen'],
        'letop' => ['Zeer weinig steun; past alleen in microkatheters'],
    ],
    [
        'id' => 'traxcess-dock', 'groep' => 'micro', 'naam' => 'Traxcess Docking Wire', 'match' => '/docking/i',
        'kern' => 'Verlengdraad', 'steun' => null, 'tip' => null, 'glad' => null,
        'kort' => 'Verlengstuk dat op de Traxcess-draad klikt, zodat je een microkatheter kunt wisselen.',
        'inzet' => ['Traxcess verlengen tot wissellengte'],
        'sterk' => ['Geen nieuwe draad nodig om te wisselen'],
        'letop' => ['Past alleen op Traxcess-draden die daarvoor gemaakt zijn'],
    ],
    [
        'id' => 'traxcess', 'groep' => 'micro', 'naam' => 'Traxcess 14EX', 'match' => '/traxcess/i',
        'kern' => 'Hydrofiele coating', 'steun' => 1, 'tip' => 1, 'glad' => 5,
        'kort' => 'Microdraad voor microkatheters: zacht, vormbaar en te verlengen met de Docking Wire.',
        'inzet' => ['Microkatheter navigeren bij embolisatie en coilen'],
        'sterk' => ['Zeer goede torsie en een zachte tip', 'Te verlengen voor een wissel'],
        'letop' => ['Weinig steun; alleen voor microkatheters'],
    ],
];

function voerdraadFamilieVan(string $naam, string $merk): ?array {
    foreach (VOERDRAAD_FAMILIES as $f) {
        if (preg_match($f['match'], $naam . ' ' . $merk)) return $f;
    }
    return null;
}

function getVoerdradenGids(): array {
    $pdo = db();
    $artikelen = $pdo->query("SELECT * FROM artikelen WHERE categorie = 'Voerdraad' ORDER BY productnaam")->fetchAll();
    $actieveLocaties = actieveLocatieNamen();
    $perEanLoc = [];
    foreach (voorraadStatus() as $r) $perEanLoc[(string) $r['ean']][$r['locatie']] = $r;

    $verbruik = [];
    $eersteMaand = (new DateTime('first day of this month'))->modify('-11 months')->format('Y-m-01');
    $st = $pdo->prepare("SELECT t.ean, SUM(t.hoeveelheid) n FROM transactielog t JOIN artikelen a ON a.ean = t.ean
                         WHERE a.categorie = 'Voerdraad' AND t.transactietype = 'Verbruik' AND t.tijdstempel >= ? GROUP BY t.ean");
    $st->execute([$eersteMaand]);
    foreach ($st->fetchAll() as $r) $verbruik[(string) $r['ean']] = (int) $r['n'];

    $families = [];
    $matrix = [];
    $totaalStuks = 0;
    foreach ($artikelen as $a) {
        $ean = (string) $a['ean'];
        $specs = $a['specs'] ? (json_decode((string) $a['specs'], true) ?: []) : [];
        // Maten uit de specs, anders uit de naam (bijv. "0.035 x 80cm").
        $dia = is_numeric($specs['diameter_inch'] ?? null) ? (float) $specs['diameter_inch'] : null;
        $len = is_numeric($specs['lengte_cm'] ?? null) ? (int) $specs['lengte_cm'] : null;
        if ($dia === null && preg_match('/0[.,]0(1[0-9]|2[0-9]|3[0-9])/', $a['productnaam'], $m)) $dia = (float) ('0.0' . $m[1]);
        if ($len === null && preg_match('/(\d{2,3}) ?cm/i', $a['productnaam'], $m)) $len = (int) $m[1];
        $locs = [];
        $totaal = 0;
        $status = 'OK';
        foreach ($actieveLocaties as $loc) {
            $r = $perEanLoc[$ean][$loc] ?? null;
            $plek = plekVan($a, $loc);
            if (!$r && $plek['max'] === 0 && $plek['kast'] === '') continue;
            $h = (int) ($r['huidig'] ?? 0);
            $locs[] = ['locatie' => $loc, 'kast' => $plek['kast'], 'huidig' => $h, 'max' => $plek['max']];
            $totaal += $h;
            $rs = $r['voorraadStatus'] ?? '';
            if ($rs === 'LEEG') $status = 'LEEG';
            elseif ($rs === 'LAAG' && $status !== 'LEEG') $status = 'LAAG';
        }
        $actief = ($a['status'] ?? 'Actief') !== 'Niet meer in gebruik';
        $f = voerdraadFamilieVan((string) $a['productnaam'], (string) ($a['merk'] ?? ''));
        $fid = $f['id'] ?? 'overig-' . strtolower((string) ($a['merk'] ?: 'onbekend'));
        if (!isset($families[$fid])) {
            $families[$fid] = ($f ?? ['id' => $fid, 'groep' => 'overig', 'naam' => (string) ($a['merk'] ?: $a['productnaam']),
                'kern' => '', 'steun' => null, 'tip' => null, 'glad' => null, 'kort' => '', 'inzet' => [], 'sterk' => [], 'letop' => []])
                + ['producten' => [], 'merk' => (string) ($a['merk'] ?? ''), 'producent' => (string) ($a['producent'] ?? '')];
            unset($families[$fid]['match']);
        }
        $families[$fid]['producten'][] = [
            'ean' => $ean, 'naam' => $a['productnaam'], 'artikelref' => (string) ($a['artikelref'] ?? ''),
            'diameter' => $dia, 'lengte' => $len, 'tip' => (string) ($specs['tip_type'] ?? ''), 'coating' => (string) ($specs['coating'] ?? ''),
            'totaal' => $totaal, 'status' => $status, 'locaties' => $locs, 'verbruik12m' => $verbruik[$ean] ?? 0, 'actief' => $actief,
        ];
        if ($actief) {
            $totaalStuks += $totaal;
            if ($dia !== null && $len !== null) {
                $k = number_format($dia, 3, '.', '') . '|' . $len;
                $matrix[$k] = ($matrix[$k] ?? ['diameter' => $dia, 'lengte' => $len, 'stuks' => 0, 'producten' => 0]);
                $matrix[$k]['stuks'] += $totaal;
                $matrix[$k]['producten']++;
            }
        }
    }
    foreach ($families as &$fam) {
        usort($fam['producten'], fn($x, $y) => [!$x['actief'], $x['diameter'] ?? 0, $x['lengte'] ?? 0] <=> [!$y['actief'], $y['diameter'] ?? 0, $y['lengte'] ?? 0]);
        $act = array_filter($fam['producten'], fn($p) => $p['actief']);
        $fam['diameters'] = array_values(array_unique(array_filter(array_map(fn($p) => $p['diameter'], $act), fn($v) => $v !== null)));
        $fam['lengtes'] = array_values(array_unique(array_filter(array_map(fn($p) => $p['lengte'], $act), fn($v) => $v !== null)));
        sort($fam['diameters']); sort($fam['lengtes']);
        $fam['stuks'] = array_sum(array_map(fn($p) => $p['totaal'], $act));
        $fam['verbruik12m'] = array_sum(array_map(fn($p) => $p['verbruik12m'], $fam['producten']));
        $fam['actief'] = count($act) > 0;
    }
    unset($fam);

    // Groepen in vaste volgorde, families binnen een groep in de volgorde van VOERDRAAD_FAMILIES.
    $volgorde = array_flip(array_column(VOERDRAAD_FAMILIES, 'id'));
    $groepen = [];
    foreach (VOERDRAAD_GROEPEN as $gid => $g) {
        $lijst = array_values(array_filter($families, fn($f) => $f['groep'] === $gid));
        if (!$lijst) continue;
        usort($lijst, fn($x, $y) => ($volgorde[$x['id']] ?? 999) <=> ($volgorde[$y['id']] ?? 999));
        $groepen[] = $g + ['id' => $gid, 'families' => $lijst];
    }
    $matrix = array_values($matrix);
    return [
        'groepen' => $groepen, 'matrix' => $matrix,
        'kpi' => ['producten' => count(array_filter($artikelen, fn($a) => ($a['status'] ?? 'Actief') !== 'Niet meer in gebruik')),
            'families' => count(array_filter($families, fn($f) => $f['actief'])), 'stuks' => $totaalStuks,
            'verbruik12m' => array_sum($verbruik)],
    ];
}
