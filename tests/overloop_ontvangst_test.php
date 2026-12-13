<?php
/**
 * Test (v1.1.25): het magazijn is overloop. Ontvangst vult eerst de locatie
 * tot haar max, de rest gaat naar het magazijn; Bijvullen toont ook
 * handmatige producten, met wat er nog besteld moet worden. Alles in één
 * transactie die wordt teruggedraaid.
 *   docker exec stocuro-app-1 php tests/overloop_ontvangst_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'plekken', 'voorraad', 'locaties'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$tabellen = ['transactielog', 'artikelen', 'product_plek', 'kasten', 'audit_log'];
$engines = $pdo->query("SELECT table_name, engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('" . implode("','", $tabellen) . "')")->fetchAll(PDO::FETCH_KEY_PAIR);
if (count($engines) !== count($tabellen) || array_diff(array_map('strtolower', $engines), ['innodb'])) { echo "Overgeslagen: niet alle tabellen zijn InnoDB\n"; exit(0); }
$kamer = locatieNaamVoorSlot('ik');
$magazijn = locatieNaamVoorSlot('berging');
$actief = actieveLocatieNamen();
if (!$kamer || !$magazijn || !in_array($kamer, $actief, true) || !in_array($magazijn, $actief, true)) { echo "Overgeslagen: kamer of magazijn niet actief\n"; exit(0); }

function gtin(string $b13): string { $s = 0; for ($i = 0; $i < 13; $i++) $s += (int) $b13[$i] * ($i % 2 === 0 ? 3 : 1); return $b13 . ((10 - $s % 10) % 10); }
[$A, $B, $C, $D] = [gtin('0999999000061'), gtin('0999999000062'), gtin('0999999000063'), gtin('0999999000064')];
$IN = sqlInList(TRANSACTIETYPES_INKOMEND); $UIT = sqlInList(TRANSACTIETYPES_UITGAAND);
$stand = function (string $ean, string $loc) use ($pdo, $IN, $UIT): int {
    $st = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN transactietype IN ($IN) THEN hoeveelheid ELSE 0 END)-SUM(CASE WHEN transactietype IN ($UIT) THEN hoeveelheid ELSE 0 END), 0) FROM transactielog WHERE ean = ? AND locatie = ?");
    $st->execute([$ean, $loc]);
    return (int) $st->fetchColumn();
};
$scan = fn(string $ean, array $lots) => implode("\n", array_map(fn($l) => "01{$ean}17300131" . "10$l", $lots));

$pdo->beginTransaction();
try {
    // A: handmatig, max 2 in de kamer, er ligt er al 1. B: geen max in de kamer. C: Eenmalig (patiëntgebonden), max 1. D: bijvullen.
    foreach ([[$A, 'Handmatig'], [$B, 'Handmatig'], [$C, 'Eenmalig'], [$D, 'Handmatig']] as $i => [$e, $bt]) {
        $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, lot_tracking, prijs, status) VALUES (?, ?, 'Overig', ?, 'met_lot', 1, 'Actief')")->execute([$e, "TEST overloop $i", $bt]);
    }
    plekCacheLegen();
    zetKastPlek($A, $kamer, 'Testkast overloop', null, 2);
    zetKastPlek($C, $kamer, 'Testkast overloop', null, 1);
    zetKastPlek($D, $kamer, 'Testkast overloop', null, 3);
    zetKastPlek($A, $magazijn, 'Testkast magazijn', null, null);
    plekCacheLegen();
    $t = date('Y-m-d H:i:s');
    insertTransactieRegel($t, $A, 'L0', '2030-01-31', $kamer, 'Ontvangst', 1, 1.0, null, null, null, null, 'TEST');
    plekCacheLegen();

    $r = verwerkScan('Ontvangst', $kamer, $scan($A, ['L1', 'L2', 'L3']) . "\n" . $scan($B, ['M1', 'M2']) . "\n" . $scan($C, ['N1', 'N2']), ['gebruikerNaam' => 'Test overloop']);
    check('ontvangst gelukt', ($r['success'] ?? false) === true && $r['verwerkt'] === 7);
    check('A: kamer tot max (2), 2 naar het magazijn', $stand($A, $kamer) === 2 && $stand($A, $magazijn) === 2);
    check('A: overloop gemeld met aantal en kast', ($r['overloop'][0]['ean'] ?? '') === $A && $r['overloop'][0]['aantal'] === 2 && $r['overloop'][0]['kast'] === 'Testkast magazijn');
    check('B (geen max): alles in de kamer', $stand($B, $kamer) === 2 && $stand($B, $magazijn) === 0);
    check('C (patiëntgebonden): alles in de kamer', $stand($C, $kamer) === 2 && $stand($C, $magazijn) === 0);
    check('alleen A in de overloop', count($r['overloop']) === 1);
    $wl = []; foreach ($r['wegleggen'] as $w) $wl[$w['ean'] . '@' . $w['locatie']] = $w;
    check('wegleglijst: A 1× kamer (testkast), 2× magazijn als overloop',
        ($wl["$A@$kamer"]['aantal'] ?? 0) === 1 && $wl["$A@$kamer"]['kast'] === 'Testkast overloop' && $wl["$A@$kamer"]['overloop'] === false
        && ($wl["$A@$magazijn"]['aantal'] ?? 0) === 2 && $wl["$A@$magazijn"]['overloop'] === true && $wl["$A@$magazijn"]['kast'] === 'Testkast magazijn');
    check('wegleglijst: B en C elk 2× in de kamer', ($wl["$B@$kamer"]['aantal'] ?? 0) === 2 && ($wl["$C@$kamer"]['aantal'] ?? 0) === 2);
    check('overloop-melding niet meer dubbel als tekst', !array_filter($r['meldingen'], fn($m) => str_contains($m, 'zat op maximum')));
    $opm = $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$A' AND locatie = " . $pdo->quote($magazijn) . " AND opmerking LIKE '%overloop%'")->fetchColumn();
    check('magazijnboekingen hebben de opmerking "overloop"', (int) $opm === 2);

    // Ontvangst rechtstreeks in het magazijn: geen overloop.
    $r2 = verwerkScan('Ontvangst', $magazijn, $scan($A, ['L4']), ['gebruikerNaam' => 'Test overloop']);
    check('ontvangst in het magazijn: geen overloop', ($r2['overloop'] ?? null) === [] && $stand($A, $magazijn) === 3);

    // Bijvullen: D staat op 0 van 3 in de kamer, 1 in het magazijn.
    insertTransactieRegel($t, $D, 'P1', '2030-01-31', $magazijn, 'Ontvangst', 1, 1.0, null, null, null, null, 'TEST');
    $bij = array_values(array_filter(getBoodschappenData()[$kamer] ?? [], fn($x) => (string) $x['ean'] === $D));
    check('bijvullen toont ook handmatig product D', count($bij) === 1);
    check('D: 1 uit het magazijn, nog 2 bestellen', ($bij[0]['hoeveel'] ?? null) === 1 && ($bij[0]['nogBestellen'] ?? null) === 2 && ($bij[0]['kastHier'] ?? '') === 'Testkast overloop');
    $bijA = array_filter(getBoodschappenData()[$kamer] ?? [], fn($x) => (string) $x['ean'] === $A);
    check('A (kamer op max) niet bij bijvullen', !$bijA);
} finally {
    $pdo->rollBack();
    plekCacheLegen();
}
$rest = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM artikelen WHERE ean IN ('$A','$B','$C','$D')) + (SELECT COUNT(*) FROM transactielog WHERE ean IN ('$A','$B','$C','$D')) + (SELECT COUNT(*) FROM kasten WHERE naam LIKE 'Testkast %')")->fetchColumn();
check('teruggedraaid: niets achtergebleven', $rest === 0);
echo $fout ? "$fout fout(en)\n" : "Alles ok\n";
exit($fout ? 1 : 0);
