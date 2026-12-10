<?php
/**
 * Test (v1.1.11): opmerkingen bij een product plaatsen, als taak (Coördinatie) tonen,
 * afhandelen, weghalen; meegaan bij een EAN-wijziging.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/product_opmerkingen_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/product_opmerkingen.php';
require_once __DIR__ . '/../includes/artikelen.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$A = '09999990000208'; $B = '09999990000215';
$opruimen = function () use ($pdo, $A, $B) {
    foreach ([$A, $B] as $e) { $pdo->prepare('DELETE FROM product_opmerkingen WHERE ean = ?')->execute([$e]); $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]); }
    $pdo->exec("DELETE FROM audit_log WHERE gebruiker_naam IN ('test-lab', 'test-al')");
};
$opruimen();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST Opmerking', 'Overig', 'Eenmalig')")->execute([$A]);

check('lege opmerking geweigerd', empty(plaatsProductOpmerking($A, 'minmax', '   ', 'test-lab')['success']));
check('onbekend product geweigerd', empty(plaatsProductOpmerking('09999990009999', 'minmax', 'x', 'test-lab')['success']));
$r1 = plaatsProductOpmerking($A, 'minmax', 'min/max mag naar 2/4', 'test-lab');
$r2 = plaatsProductOpmerking($A, 'raar', 'naam klopt niet', 'test-lab');
check('twee opmerkingen geplaatst', !empty($r1['success']) && !empty($r2['success']));
$lijst = productOpmerkingenVoorProduct($A);
check('onbekende soort wordt "overig"', count($lijst) === 2 && in_array('overig', array_column($lijst, 'soort'), true));
$taken = productOpmerkingenTaken();
$mijn = array_values(array_filter($taken['open'], fn($o) => $o['ean'] === $A));
check('beide staan open bij Taken (Coördinatie), met productnaam', count($mijn) === 2 && $mijn[0]['productnaam'] === 'TEST Opmerking');
check('afhandelen met reactie', !empty(handelProductOpmerkingAf($r1['id'], 'aangepast naar 2/4', 'test-al')['success']));
check('nog een keer afhandelen: geweigerd', empty(handelProductOpmerkingAf($r1['id'], '', 'test-al')['success']));
$lijst = productOpmerkingenVoorProduct($A);
check('productpagina: open eerst, afgehandelde met reactie en naam', $lijst[0]['status'] === 'open' && $lijst[1]['reactie'] === 'aangepast naar 2/4' && $lijst[1]['afgehandeldDoor'] === 'test-al');
check('andermans opmerking weghalen: geweigerd', empty(verwijderProductOpmerking($r2['id'], 'iemand-anders')['success']));
check('afgehandelde opmerking weghalen: geweigerd', empty(verwijderProductOpmerking($r1['id'], 'test-lab')['success']));
check('eigen open opmerking weghalen', !empty(verwijderProductOpmerking($r2['id'], 'test-lab')['success']));
// EAN wijzigen: opmerking gaat mee.
foreach (ARTIKEL_EAN_CASCADE_TABELLEN as $tabel) $pdo->prepare("UPDATE $tabel SET ean = ? WHERE ean = ?")->execute([$B, $A]);
$pdo->prepare('UPDATE artikelen SET ean = ? WHERE ean = ?')->execute([$B, $A]);
check('EAN-wijziging: opmerking verhuist mee', count(productOpmerkingenVoorProduct($B)) === 1 && !productOpmerkingenVoorProduct($A));

$opruimen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
