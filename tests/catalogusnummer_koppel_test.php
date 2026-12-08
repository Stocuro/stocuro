<?php
/**
 * Test (v1.1.10): product met tijdelijke EAN ("TIJD" + catalogusnummer)
 * krijgt bij de eerste echte scan de barcode, via het catalogusnummer in de
 * scan (GS1 AI 240). Het voorbeeld (scan_preview) legt niets vast.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/catalogusnummer_koppel_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transacties.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$TIJD = 'TIJDTESTREF01X'; $GTIN = '09999990000055'; $REF = 'TESTREF01X';
$opruimen = function () use ($pdo, $TIJD, $GTIN) {
    $pdo->prepare('DELETE FROM product_plek WHERE ean IN (?, ?)')->execute([$TIJD, $GTIN]);
    $pdo->prepare('DELETE FROM artikelen WHERE ean IN (?, ?)')->execute([$TIJD, $GTIN]);
    $pdo->exec("DELETE FROM audit_log WHERE actie = 'barcode_gekoppeld_via_catalogusnummer' AND details LIKE '%TESTREF01X%'");
};
$opruimen();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, artikelref) VALUES (?, 'TEST zonder barcode', 'Overig', 'Eenmalig', ?)")->execute([$TIJD, $REF]);
$pdo->prepare("INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (?, 'kar', NULL, 1, 1, 2)")->execute([$TIJD]);
$scan = '01' . $GTIN . '17301231' . '10LOT1' . "\x1D" . '240' . $REF;
$p = parseGS1Raw($scan);
check('parser haalt catalogusnummer uit de scan', $p['interneRef'] === $REF && $p['ean'] === $GTIN);

$v = splitsBekendOnbekend([$scan], false);
check('voorbeeld: herkend als het product', count($v['bekend']) === 1 && $v['bekend'][0]['artikel']['ean'] === $TIJD);
check('voorbeeld: tijdelijke EAN nog ongewijzigd', (bool) $pdo->query("SELECT 1 FROM artikelen WHERE ean = '$TIJD'")->fetchColumn());

$b = splitsBekendOnbekend([$scan]);
check('echte scan: herkend', count($b['bekend']) === 1 && $b['bekend'][0]['artikel']['ean'] === $GTIN);
check('product heeft nu de echte barcode', (bool) $pdo->query("SELECT 1 FROM artikelen WHERE ean = '$GTIN' AND artikelref = '$REF'")->fetchColumn());
check('plek is mee naar de echte barcode', (bool) $pdo->query("SELECT 1 FROM product_plek WHERE ean = '$GTIN' AND locatie_sleutel = 'kar'")->fetchColumn());
check('volgende scan: gewoon bekend via de barcode', (lookupArtikelen($GTIN)['ean'] ?? '') === $GTIN);
$ander = '01' . '09999990000062' . "\x1D" . '240' . $REF;
check('andere onbekende barcode met hetzelfde nummer: niet meer gekoppeld (product heeft al een barcode)', count(splitsBekendOnbekend([$ander], false)['onbekend']) === 1);

$opruimen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
