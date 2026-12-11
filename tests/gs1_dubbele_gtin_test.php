<?php
/**
 * Test (v1.1.16): een barcode waarin hetzelfde GTIN twee keer staat (losse
 * EAN-barcode + volledige GS1-barcode van hetzelfde etiket, zonder Enter
 * ertussen) levert het juiste lot en de vervaldatum op. Raakt de database niet.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/gs1_dubbele_gtin_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/gs1_parser.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }

$p = parseGS1Raw('010088445032400401008844503240041729032910H3554035');
check('dubbel GTIN: ean', ($p['ean'] ?? '') === '00884450324004');
check('dubbel GTIN: lot H3554035', ($p['lot'] ?? null) === 'H3554035');
check('dubbel GTIN: vervaldatum 29-03-2029', gs1ExpiryToSqlDate($p['expiry'] ?? null) === '2029-03-29');

$q = parseGS1Raw('01008844503240041729032910H3554035');
check('enkele barcode: zelfde uitkomst', ($q['lot'] ?? null) === 'H3554035' && gs1ExpiryToSqlDate($q['expiry'] ?? null) === '2029-03-29');

$r = parseGS1Raw('0100884450324004');
check('alleen GTIN: geen lot, geen datum', ($r['ean'] ?? '') === '00884450324004' && empty($r['lot']) && empty($r['expiry']));

// Aan elkaar geplakte scans (geen Enter ertussen), zie gs1SplitsGeplakteScans().
$L = '0104030539124850'; // lidocaïne, alleen EAN
check('2x kale EAN -> 2 regels (2 stuks)', gs1SplitsGeplakteScans($L . $L) === [$L, $L]);
check('3x kale EAN -> 3 regels (3 stuks)', gs1SplitsGeplakteScans($L . $L . $L) === [$L, $L, $L]);
check('kale EAN + volledige barcode zelfde product -> 1 regel', gs1SplitsGeplakteScans('010088445032400401008844503240041729032910H3554035') === ['01008844503240041729032910H3554035']);
check('twee verschillende producten -> 2 regels', gs1SplitsGeplakteScans($L . '01008844503240041729032910H3554035') === [$L, '01008844503240041729032910H3554035']);
check('gewone barcode ongewijzigd', gs1SplitsGeplakteScans('01008844503240041729032910H3554035') === ['01008844503240041729032910H3554035']);
check('niet-GS1 ongewijzigd', gs1SplitsGeplakteScans('4030539124850') === ['4030539124850']);

// QR-code (GS1 Digital Link): vervaldatum in het querydeel volgens de standaard.
$E = '00884450324004';
foreach ([
    'pad 01/10/17' => "https://id.gs1.org/01/$E/10/H3554035/17/290329",
    'pad 01/17/10' => "https://id.gs1.org/01/$E/17/290329/10/H3554035",
    'datum in query' => "https://id.gs1.org/01/$E/10/H3554035?17=290329",
    'eigen domein + voorvoegsel + extra parameter' => "https://qr.leverancier.example/dl/01/$E/10/H3554035?17=290329&utm=x",
] as $wat => $url) {
    $d = parseGS1Raw($url);
    check("QR $wat: ean, lot en datum", ($d['ean'] ?? '') === $E && ($d['lot'] ?? null) === 'H3554035' && gs1ExpiryToSqlDate($d['expiry'] ?? null) === '2029-03-29');
}
$d = parseGS1Raw("https://id.gs1.org/01/$E");
check('QR alleen GTIN: geen lot/datum', ($d['ean'] ?? '') === $E && empty($d['lot']) && empty($d['expiry']));
check('gewone website blijft onbekend', (parseGS1Raw('https://www.example.com/product/123')['ean'] ?? '') === '');

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
