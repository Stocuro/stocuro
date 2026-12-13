<?php
/**
 * Test (v1.1.24): productlijn tellen (verwerkTelling() met $productlijn) en
 * "Nog geen kastlocatie" (productenZonderKast()). Alles in één transactie
 * die aan het eind wordt teruggedraaid.
 *   docker exec stocuro-app-1 php tests/productlijn_telling_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'plekken', 'voorraad', 'telling', 'locaties'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();

$tabellen = ['transactielog', 'artikelen', 'product_plek', 'kasten', 'kast_tellingen', 'audit_log'];
$engines = $pdo->query("SELECT table_name, engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('" . implode("','", $tabellen) . "')")->fetchAll(PDO::FETCH_KEY_PAIR);
if (count($engines) !== count($tabellen) || array_diff(array_map('strtolower', $engines), ['innodb'])) { echo "Overgeslagen: niet alle tabellen zijn InnoDB\n"; exit(0); }
$kamer = locatieNaamVoorSlot('ik');
if ($kamer === null || !in_array($kamer, actieveLocatieNamen(), true)) { echo "Overgeslagen: geen actieve kamer\n"; exit(0); }

function gtin(string $b13): string { $s = 0; for ($i = 0; $i < 13; $i++) $s += (int) $b13[$i] * ($i % 2 === 0 ? 3 : 1); return $b13 . ((10 - $s % 10) % 10); }
[$A, $B, $C, $D] = [gtin('0999999000051'), gtin('0999999000052'), gtin('0999999000053'), gtin('0999999000054')];
$KAST = 'Testkast productlijn';
$IN = sqlInList(TRANSACTIETYPES_INKOMEND); $UIT = sqlInList(TRANSACTIETYPES_UITGAAND);
$lotVoorraad = function (string $ean) use ($pdo, $IN, $UIT, $kamer): array {
    $st = $pdo->prepare("SELECT lot, SUM(CASE WHEN transactietype IN ($IN) THEN hoeveelheid ELSE 0 END)-SUM(CASE WHEN transactietype IN ($UIT) THEN hoeveelheid ELSE 0 END) n FROM transactielog WHERE ean = ? AND locatie = ? GROUP BY lot ORDER BY lot");
    $st->execute([$ean, $kamer]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
};

$pdo->beginTransaction();
try {
    foreach ([$A, $B, $C, $D] as $i => $e) $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, lot_tracking, prijs) VALUES (?, ?, 'Overig', 'Eenmalig', 'met_lot', 1)")->execute([$e, "TEST productlijn $i"]);
    plekCacheLegen();
    foreach ([$A, $B, $C] as $e) zetKastPlek($e, $kamer, $KAST, null, null);
    plekCacheLegen();
    $kastId = plekKastId(plekSleutel($kamer), $KAST);
    $t = date('Y-m-d H:i:s');
    // A: lot L1 ×2 en L2 ×1; B: M1 ×1; C: N1 ×1, allemaal in de testkast. D: voorraad zonder kast.
    foreach ([[$A, 'L1', 2], [$A, 'L2', 1], [$B, 'M1', 1], [$C, 'N1', 1]] as [$e, $lot, $n]) insertTransactieRegel($t, $e, $lot, '2030-01-31', $kamer, 'Ontvangst', $n, 1.0, null, null, null, null, 'TEST', null, null, $kastId);
    insertTransactieRegel($t, $D, 'P1', '2030-01-31', $kamer, 'Ontvangst', 1, 1.0, null, null, null, null, 'TEST', null, null, false);
    plekCacheLegen();

    // Nog geen kastlocatie.
    $zonder = productenZonderKast($kamer);
    check('D (voorraad, geen kast) staat bij "nog geen kastlocatie"', in_array($D, $zonder, true));
    check('A, B, C (met kast) niet', !array_intersect([$A, $B, $C], $zonder));
    $rijD = array_values(array_filter(kastProducten($kamer, ''), fn($r) => $r['ean'] === $D));
    check('uitklappen zonder kast toont D met voorraad 1', count($rijD) === 1 && $rijD[0]['huidig'] === 1);
    $ov = array_values(array_filter(kastenOverzicht(), fn($l) => $l['locatie'] === $kamer));
    check('kastenOverzicht telt producten zonder kast', ($ov[0]['zonderKast'] ?? 0) >= 1);

    // Productlijn A+B tellen: één L1 van A gescand, en C (niet gekozen).
    $voorTelling = $pdo->query("SELECT laatst_geteld_op FROM kast_tellingen WHERE kastlocatie = " . $pdo->quote($KAST))->fetchColumn();
    $scans = "01{$A}17300131" . "10L1\n01{$C}17300131" . "10N1";
    $r = verwerkTelling($kamer, $scans, 'Test productlijn', [], $KAST, [], 'Productlijntelling', null, false, [$A => true, $B => true]);
    check('telling gelukt', ($r['success'] ?? false) === true);
    check('A: L1 nu 1, L2 nu 0 (niet gescand = tekort)', $lotVoorraad($A) === ['L1' => 1, 'L2' => 0]);
    check('B: niet gescand, dus 0', $lotVoorraad($B) === ['M1' => 0]);
    check('C (niet gekozen) ongemoeid', $lotVoorraad($C) === ['N1' => 1]);
    check('D (andere plek) ongemoeid', $lotVoorraad($D) === ['P1' => 1]);
    check('C staat bij "gescand maar niet gekozen"', array_column($r['buitenSelectie'] ?? [], 'ean') === [$C]);
    check('samenvatting alleen A en B', array_column($r['regels'], 'ean') == [$A, $B] || array_column($r['regels'], 'ean') == [$B, $A]);
    check('kast telt niet als helemaal geteld', $pdo->query("SELECT laatst_geteld_op FROM kast_tellingen WHERE kastlocatie = " . $pdo->quote($KAST))->fetchColumn() === $voorTelling);
    $opm = $pdo->query("SELECT DISTINCT LEFT(opmerking, 18) FROM transactielog WHERE ean IN ('$A', '$B') AND transactietype LIKE 'Telling%'")->fetchAll(PDO::FETCH_COLUMN);
    check('boekingen heten Productlijntelling', $opm === ['Productlijntelling'] );

    // Gewone kasttelling (zonder productlijn) werkt nog als voorheen: C niet gescand -> tekort.
    $r2 = verwerkTelling($kamer, "01{$A}17300131" . "10L1", 'Test productlijn', [], $KAST, [], 'Kastcontrole');
    check('gewone kasttelling: C wordt tekort', ($r2['success'] ?? false) && $lotVoorraad($C) === ['N1' => 0] && ($r2['buitenSelectie'] ?? null) === []);
} finally {
    $pdo->rollBack();
    plekCacheLegen();
}
$rest = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM artikelen WHERE ean IN ('$A','$B','$C','$D')) + (SELECT COUNT(*) FROM transactielog WHERE ean IN ('$A','$B','$C','$D')) + (SELECT COUNT(*) FROM kasten WHERE naam = " . $pdo->quote($KAST) . ')')->fetchColumn();
check('teruggedraaid: niets achtergebleven', $rest === 0);
echo $fout ? "$fout fout(en)\n" : "Alles ok\n";
exit($fout ? 1 : 0);
