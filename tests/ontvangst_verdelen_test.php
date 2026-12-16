<?php
/**
 * Test (v1.1.39): ontvangst automatisch verdelen. Voorstel: eerst de
 * tekorten (grootste eerst), de rest naar het magazijn als het daar een
 * plek heeft, anders boven de max naar de locatie die het hardst nodig
 * had; nergens een plek: geen voorstel. Zonder verdeling wordt er niets
 * geboekt; een aangepaste verdeling (splitsen) wordt precies zo geboekt,
 * de vroegst vervallende stuks naar de eerste bestemming. Handmatige
 * locatie zonder plek: eerst een vraag. Alles in één transactie die wordt
 * teruggedraaid.
 *   docker exec -u www-data stocuro-app-1 php tests/ontvangst_verdelen_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'plekken', 'voorraad', 'locaties', 'ontvangst_verdelen'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$tabellen = ['transactielog', 'artikelen', 'product_plek', 'kasten', 'audit_log'];
$engines = $pdo->query("SELECT table_name, engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('" . implode("','", $tabellen) . "')")->fetchAll(PDO::FETCH_KEY_PAIR);
if (count($engines) !== count($tabellen) || array_diff(array_map('strtolower', $engines), ['innodb'])) { echo "Overgeslagen: niet alle tabellen zijn InnoDB\n"; exit(0); }
$kamer = locatieNaamVoorSlot('ik');
$magazijn = locatieNaamVoorSlot('berging');
$actief = actieveLocatieNamen();
$kamer2 = null;
foreach ($actief as $l) if ($l !== $kamer && $l !== $magazijn && plekSleutel($l) !== null) { $kamer2 = $l; break; }
if (!$kamer || !$magazijn || !$kamer2 || !in_array($kamer, $actief, true) || !in_array($magazijn, $actief, true)) { echo "Overgeslagen: kamer, tweede locatie of magazijn niet actief\n"; exit(0); }

function gtin(string $b13): string { $s = 0; for ($i = 0; $i < 13; $i++) $s += (int) $b13[$i] * ($i % 2 === 0 ? 3 : 1); return $b13 . ((10 - $s % 10) % 10); }
[$A, $B, $C, $D] = [gtin('0999999000071'), gtin('0999999000072'), gtin('0999999000073'), gtin('0999999000074')];
$IN = sqlInList(TRANSACTIETYPES_INKOMEND); $UIT = sqlInList(TRANSACTIETYPES_UITGAAND);
$stand = function (string $ean, string $loc, ?string $lot = null) use ($pdo, $IN, $UIT): int {
    $st = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN transactietype IN ($IN) THEN hoeveelheid ELSE 0 END)-SUM(CASE WHEN transactietype IN ($UIT) THEN hoeveelheid ELSE 0 END), 0) FROM transactielog WHERE ean = ? AND locatie = ?" . ($lot !== null ? ' AND lot = ?' : ''));
    $st->execute($lot !== null ? [$ean, $loc, $lot] : [$ean, $loc]);
    return (int) $st->fetchColumn();
};
$aantalBoekingen = fn() => (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean IN ('$A','$B','$C','$D')")->fetchColumn();
// $lots: lot => vervaldatum (JJMMDD)
$scan = fn(string $ean, array $lots) => implode("\n", array_map(fn($l, $d) => "01{$ean}17{$d}10$l", array_keys($lots), $lots));

$pdo->beginTransaction();
try {
    foreach ([$A, $B, $C, $D] as $i => $e) {
        $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, lot_tracking, prijs, status) VALUES (?, ?, 'Overig', 'Handmatig', 'met_lot', 1, 'Actief')")->execute([$e, "TEST verdelen $i"]);
    }
    plekCacheLegen();
    // A: kamer max 3 (ligt er 1: tekort 2), kamer2 max 4 (tekort 4), plek in het magazijn.
    zetKastPlek($A, $kamer, 'Testkast verdelen', null, 3);
    zetKastPlek($A, $kamer2, 'Testkast verdelen 2', null, 4);
    zetKastPlek($A, $magazijn, 'Testkast verdelen mag', null, null);
    // B: alleen kamer, max 2, geen plek in het magazijn. C: nergens. D: alleen magazijn.
    zetKastPlek($B, $kamer, 'Testkast verdelen', null, 2);
    zetKastPlek($D, $magazijn, 'Testkast verdelen mag', null, null);
    plekCacheLegen();
    insertTransactieRegel(date('Y-m-d H:i:s'), $A, 'A0', '2030-01-31', $kamer, 'Ontvangst', 1, 1.0, null, null, null, null, 'TEST');
    plekCacheLegen();

    // --- Het voorstel -------------------------------------------------
    $v = ontvangstVerdeelVoorstel([$A => ['naam' => 'A', 'aantal' => 9], $B => ['naam' => 'B', 'aantal' => 5], $C => ['naam' => 'C', 'aantal' => 2]]);
    $per = []; foreach ($v['producten'] as $p) $per[$p['ean']] = $p;
    $kort = fn(array $p) => array_map(fn($d) => [$d['locatie'], $d['aantal'], $d['reden']], $p['verdeling']);
    check('A: eerst het grootste tekort (kamer2 4), dan kamer (2), rest naar het magazijn (3)',
        $kort($per[$A]) === [[$kamer2, 4, 'tekort'], [$kamer, 2, 'tekort'], [$magazijn, 3, 'magazijn']]);
    check('A: vaste kast en stand bij het voorstel', $per[$A]['verdeling'][1]['kast'] === 'Testkast verdelen' && $per[$A]['verdeling'][1]['huidig'] === 1 && $per[$A]['verdeling'][1]['max'] === 3);
    check('B: geen plek in het magazijn -> alles naar de kamer, boven max', $kort($per[$B]) === [[$kamer, 5, 'bovenMax']]);
    check('C: nergens een plek -> geen voorstel', $per[$C]['verdeling'] === [] && $per[$C]['geenPlek'] === true);
    check('locaties voor de keuzelijst', $v['locaties'] === $actief);

    // --- Zonder verdeling: niets boeken ---------------------------------
    $voor = $aantalBoekingen();
    $blok = $scan($A, ['A1' => '300131', 'A2' => '290630', 'A3' => '300131']) . "\n" . $scan($C, ['C1' => '300131']);
    $r = verwerkScan('Ontvangst', '', $blok, ['gebruikerNaam' => 'Test verdelen', 'verdelen' => true]);
    check('zonder verdeling: voorstel terug', ($r['verdeelVoorstel'] ?? false) === true && count($r['voorstel']['producten']) === 2);
    check('zonder verdeling: niets geboekt', $aantalBoekingen() === $voor);

    // --- Verdeling klopt niet ---------------------------------------------
    $r = verwerkScan('Ontvangst', '', $blok, ['gebruikerNaam' => 'Test verdelen', 'verdelen' => true,
        'verdeling' => [$A => [['locatie' => $kamer2, 'aantal' => 2]], $C => [['locatie' => $magazijn, 'aantal' => 1]]]]);
    check('te weinig verdeeld: melding, niets geboekt', ($r['verdeelFout'] ?? '') !== '' && $aantalBoekingen() === $voor);
    $r = verwerkScan('Ontvangst', '', $blok, ['gebruikerNaam' => 'Test verdelen', 'verdelen' => true,
        'verdeling' => [$A => [['locatie' => $kamer2, 'aantal' => 3]], $C => [['locatie' => 'Bestaat niet', 'aantal' => 1]]]]);
    check('onbekende locatie: melding, niets geboekt', ($r['verdeelFout'] ?? '') !== '' && $aantalBoekingen() === $voor);

    // --- Aangepaste verdeling: A gesplitst, C naar het magazijn ---------
    $r = verwerkScan('Ontvangst', '', $blok, ['gebruikerNaam' => 'Test verdelen', 'verdelen' => true,
        'verdeling' => [$A => [['locatie' => $kamer2, 'aantal' => 1], ['locatie' => $magazijn, 'aantal' => 2]], $C => [['locatie' => $magazijn, 'aantal' => 1]]]]);
    check('geboekt', ($r['success'] ?? false) === true && $r['verwerkt'] === 4);
    check('A: 1 in kamer2, 2 in het magazijn, niets extra in de kamer', $stand($A, $kamer2) === 1 && $stand($A, $magazijn) === 2 && $stand($A, $kamer) === 1);
    check('A: het vroegst vervallende lot (A2) naar de eerste bestemming', $stand($A, $kamer2, 'A2') === 1);
    check('C: 1 in het magazijn', $stand($C, $magazijn) === 1);
    check('geen overloop bij automatisch verdelen', ($r['overloop'] ?? null) === []);
    $wl = []; foreach ($r['wegleggen'] as $w) $wl[$w['ean'] . '@' . $w['locatie']] = $w;
    check('wegleglijst: alle bestemmingen, gemarkeerd als verdeeld',
        count($wl) === 3 && !array_filter($wl, fn($w) => $w['verdeeld'] !== true)
        && ($wl["$A@$kamer2"]['kast'] ?? '') === 'Testkast verdelen 2' && ($wl["$A@$magazijn"]['aantal'] ?? 0) === 2);
    $opm = (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$A' AND opmerking LIKE '%automatisch verdeeld%'")->fetchColumn();
    check('boekingen hebben de opmerking "automatisch verdeeld"', $opm === 3);

    // --- Handmatige locatie zonder plek -----------------------------------
    $voor = $aantalBoekingen();
    $r = verwerkScan('Ontvangst', $kamer, $scan($D, ['D1' => '300131']), ['gebruikerNaam' => 'Test verdelen', 'controleerPlek' => true]);
    check('D in de kamer (plek alleen in het magazijn): eerst een vraag', ($r['geenPlekHier'] ?? false) === true
        && ($r['geenPlekRegels'][0]['ean'] ?? '') === $D && ($r['geenPlekRegels'][0]['elders'][0]['locatie'] ?? '') === $magazijn && $aantalBoekingen() === $voor);
    $r = verwerkScan('Ontvangst', $kamer, $scan($D, ['D1' => '300131']), ['gebruikerNaam' => 'Test verdelen', 'controleerPlek' => true, 'bevestigGeenPlek' => true]);
    check('toch hier boeken na bevestigen', ($r['success'] ?? false) === true && $stand($D, $kamer) === 1);
    $r = verwerkScan('Ontvangst', $kamer, $scan($A, ['A4' => '300131']), ['gebruikerNaam' => 'Test verdelen', 'controleerPlek' => true]);
    check('A heeft wel een plek in de kamer: geen vraag', ($r['success'] ?? false) === true);
    $r = verwerkScan('Ontvangst', $kamer, $scan($C, ['C2' => '300131']), ['gebruikerNaam' => 'Test verdelen', 'controleerPlek' => true]);
    check('C (nergens een plek): geen vraag', ($r['success'] ?? false) === true);
    $r = verwerkScan('Ontvangst', $kamer, $scan($D, ['D2' => '300131']), ['gebruikerNaam' => 'Test verdelen']);
    check('zonder controleerPlek (andere aanroepers): gewoon geboekt', ($r['success'] ?? false) === true && $stand($D, $kamer) === 2);
} finally {
    $pdo->rollBack();
    plekCacheLegen();
}
$rest = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM artikelen WHERE ean IN ('$A','$B','$C','$D')) + (SELECT COUNT(*) FROM transactielog WHERE ean IN ('$A','$B','$C','$D')) + (SELECT COUNT(*) FROM kasten WHERE naam LIKE 'Testkast verdelen%')")->fetchColumn();
check('teruggedraaid: niets achtergebleven', $rest === 0);
echo $fout ? "$fout fout(en)\n" : "Alles ok\n";
exit($fout ? 1 : 0);
