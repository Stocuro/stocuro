<?php
/**
 * Test (v1.1.11): verplaatsen met kastkeuze.
 *   1. Container (kast A) -> Interventiekamer, kast K, plek verhuist mee:
 *      voorraad in K, K is de vaste plek met de min/max van A, A vervalt.
 *   2. Binnen de Interventiekamer van K naar kast L, deels: K blijft (er
 *      ligt nog iets), L wordt vast.
 *   3. "Nog geen kast": voorraad zonder kast op de naar-locatie.
 *   4. Gekozen van-kast waar het niet ligt: niets geboekt.
 *   5. Zelfde locatie zonder andere kast: geweigerd.
 * Alles in één transactie die aan het eind wordt teruggedraaid.
 *   docker exec -u www-data stocuro-app-1 php tests/verplaatsen_kast_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['artikelen', 'transacties', 'locaties', 'plekken'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$cont = locatieNaamVoorSlot('ik');
$kamer = locatieNaamVoorSlot('hybok');
if ($cont === null || $kamer === null) { echo "Overgeslagen: locaties ontbreken\n"; exit(0); }
$pdo->beginTransaction();
try {
    $ean = '09999990000406';
    addArtikel(['productnaam' => 'TEST Verplaatsen kast', 'ean' => $ean], 'test');
    zetPlek($ean, $cont, 2, 6, 'TEST VK A', 'test');
    $sK = (string) plekSleutel($kamer);
    $K = plekKastId($sK, 'TEST VK K');
    $L = plekKastId($sK, 'TEST VK L');
    $A = plekKastId((string) plekSleutel($cont), 'TEST VK A');
    $scan = fn($lot, $n = 1) => implode("\n", array_fill(0, $n, '01' . $ean . '17301231' . '10' . $lot));
    insertTransactieRegel(date('Y-m-d H:i:s'), $ean, 'L1', '2030-12-31', $cont, 'Ontvangst', 4, 0.0, null, null, null, null, 'TEST Verplaatsen kast', 'test');
    check('start: 4 in Container – A', (plekVoorraadPerKast($ean, $cont)[$A] ?? 0) === 4);

    // 1. Alles naar de kamer, kast K, plek mee.
    $r = verplaatsing($scan('L1', 4), $cont, $kamer, 'Herindeling', '', 'test', [], [], ['naar_kast' => 'TEST VK K', 'plek_mee' => true]);
    check('1. geboekt', !empty($r['success']) && $r['verwerkt'] === 4);
    check('1. 4 stuks in kamer – K', (plekVoorraadPerKast($ean, $kamer)[$K] ?? 0) === 4);
    $kk = plekKastenVan($ean, $kamer);
    check('1. K is de vaste plek met min/max 2/6', count($kk) === 1 && $kk[0]['kastId'] === $K && $kk[0]['vast'] && $kk[0]['min'] === 2 && $kk[0]['max'] === 6);
    check('1. Container – A vervalt (leeg)', plekKastenVan($ean, $cont) === []);
    check('1. melding plek verhuisd', count($r['plekVerhuisd'] ?? []) === 1);

    // 2. Binnen de kamer: 1 stuk van K naar L, plek mee.
    $r = verplaatsing($scan('L1'), $kamer, $kamer, 'Herindeling', '', 'test', [], [], ['van_kast' => 'TEST VK K', 'naar_kast' => 'TEST VK L', 'plek_mee' => true]);
    $pk = plekVoorraadPerKast($ean, $kamer);
    check('2. 3 in K, 1 in L', !empty($r['success']) && ($pk[$K] ?? 0) === 3 && ($pk[$L] ?? 0) === 1);
    $vast = array_values(array_filter(plekKastenVan($ean, $kamer), fn($k) => $k['vast']));
    check('2. L is vast, K blijft (er ligt nog iets)', count(plekKastenVan($ean, $kamer)) === 2 && $vast[0]['kastId'] === $L);

    // 3. Nog geen kast: 1 stuk terug naar de Container zonder kast.
    $r = verplaatsing($scan('L1'), $kamer, $cont, 'Herindeling', '', 'test', [], [], ['van_kast' => 'TEST VK K', 'naar_kast' => '']);
    check('3. 1 stuk in Container zonder kast', !empty($r['success']) && (plekVoorraadPerKast($ean, $cont)[0] ?? 0) === 1);

    // 4. Van-kast waar het niet (genoeg) ligt.
    $r = verplaatsing($scan('L1', 3), $kamer, $cont, 'Herindeling', '', 'test', [], [], ['van_kast' => 'TEST VK L']);
    check('4. geweigerd, niets geboekt', empty($r['success']) && str_contains((string) ($r['error'] ?? ''), 'niet (genoeg)') && (plekVoorraadPerKast($ean, $kamer)[$L] ?? 0) === 1);

    // 5. Zelfde locatie zonder kastkeuze.
    $r = verplaatsing($scan('L1'), $kamer, $kamer, 'Herindeling', '', 'test');
    check('5. zelfde locatie zonder kast: geweigerd', empty($r['success']) && ($r['verwerkt'] ?? -1) === 0);
    $r = verplaatsing($scan('L1'), $kamer, $kamer, 'Herindeling', '', 'test', [], [], ['naar_kast' => 'Bestaat niet']);
    check('5. onbekende kast: geweigerd', empty($r['success']) && str_contains((string) $r['error'], 'bestaat niet'));
} finally {
    $pdo->rollBack();
}
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
