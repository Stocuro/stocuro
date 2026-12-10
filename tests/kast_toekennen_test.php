<?php
/**
 * Test (v1.1.11): een product dat op een locatie voorraad "zonder kast" heeft
 * (aangemaakt tijdens een scan, of geboekt waar het niet lag) en daar later
 * een kast krijgt: die voorraad gaat mee naar de kast. Eerder bleef hij los
 * achter ("zonder kast"), zie Fixomull op 9 december 2026.
 * Alles in één transactie die aan het eind wordt teruggedraaid.
 *   docker exec -u www-data stocuro-app-1 php tests/kast_toekennen_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['artikelen', 'transacties', 'locaties', 'plekken'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$kamer = locatieNaamVoorSlot('ik');
if ($kamer === null) { echo "Overgeslagen: geen kamer\n"; exit(0); }
$pdo->beginTransaction();
try {
    $ean = '09999990000307';
    // Zoals bij een onbekende scan: alleen naam en EAN, geen plek.
    $r = addArtikel(['productnaam' => 'TEST Kast toekennen', 'ean' => $ean], 'test');
    check('product aangemaakt zonder plek', !empty($r['success']) && plekKastenVan($ean, $kamer) === []);
    $t = date('Y-m-d H:i:s');
    insertTransactieRegel($t, $ean, 'L1', null, $kamer, 'Ontvangst', 3, 0.0, null, null, null, null, 'TEST Kast toekennen', 'test');
    check('ontvangst zonder plek: 3 stuks "zonder kast"', (plekVoorraadPerKast($ean, $kamer)[0] ?? 0) === 3);
    // Kast toekennen via het bewerkformulier.
    zetPlek($ean, $kamer, 1, 4, 'TEST kast toekennen', 'test');
    $perKast = plekVoorraadPerKast($ean, $kamer);
    $kastId = plekKastId((string) plekSleutel($kamer), 'TEST kast toekennen');
    check('na kast toekennen: 3 stuks in de kast, 0 zonder kast', ($perKast[$kastId] ?? 0) === 3 && ($perKast[0] ?? 0) === 0);
    $kasten = plekKastenVan($ean, $kamer);
    check('één vaste plek met min/max 1/4', count($kasten) === 1 && $kasten[0]['vast'] && $kasten[0]['min'] === 1 && $kasten[0]['max'] === 4 && $kasten[0]['voorraad'] === 3);
    // Nog een keer dezelfde kast: niets verandert.
    zetPlek($ean, $kamer, null, null, 'TEST kast toekennen', 'test');
    check('zelfde kast opnieuw: voorraad blijft 3 in de kast', (plekVoorraadPerKast($ean, $kamer)[$kastId] ?? 0) === 3);
} finally {
    $pdo->rollBack();
}
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
