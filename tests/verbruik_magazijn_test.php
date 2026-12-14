<?php
/**
 * Test (v1.1.29): verbruik van een Automatisch-product dat niet in de
 * gescande ruimte ligt, wordt nooit van een andere kamer of kar afgeboekt,
 * alleen van het Magazijn. Praktijk: Illumena Neo gebruikt in de Container,
 * lag volgens Stocuro alleen op de OK Kar en werd daar afgeboekt.
 * Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/verbruik_magazijn_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'voorraad', 'locaties'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$A = '09999990000642'; // Automatisch
$H = '09999990000659'; // Handmatig, met serienummer
$opruimen = function () use ($pdo, $A, $H) {
    foreach (['transactielog', 'product_plek', 'orders', 'artikelen'] as $t) $pdo->prepare("DELETE FROM $t WHERE ean IN (?, ?)")->execute([$A, $H]);
};
$opruimen();
$magazijn = locatieNaamVoorSlot('berging'); $kar = locatieNaamVoorSlot('kar'); $kamer = locatieNaamVoorSlot('ik');
if (!$magazijn || !$kar || !$kamer) { echo "Overgeslagen: locaties ontbreken\n"; exit(0); }
$scan = fn($ean, $lot) => '01' . $ean . '17301231' . '10' . $lot;
$verbruikOp = fn($ean, $loc, $lot) => (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$ean' AND transactietype = 'Verbruik' AND lot = " . $pdo->quote($lot) . " AND locatie = " . $pdo->quote($loc))->fetchColumn();
try {
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST spuit', 'Overig', 'Automatisch')")->execute([$A]);
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, lot_tracking) VALUES (?, 'TEST implantaat', 'Overig', 'Handmatig', 'met_lot')")->execute([$H]);
    verwerkScan('Ontvangst', $kar, $scan($A, 'LOT-KAR'));

    // Zelfde lot als op de kar, en het product ligt alleen op de kar.
    $r = verwerkScan('Verbruik', $kamer, $scan($A, 'LOT-KAR'));
    check('verbruik gelukt', !empty($r['success']));
    check('NIET van de OK Kar afgeboekt', $verbruikOp($A, $kar, 'LOT-KAR') === 0 && huidigeVoorraadVoorLot($A, $kar, 'LOT-KAR') === 1);
    if (logistiekBeheertMagazijn()) {
        check('afgeboekt van het Magazijn (beheerd door Logistiek)', $verbruikOp($A, $magazijn, 'LOT-KAR') === 1);
        $c = $pdo->query("SELECT opmerking FROM transactielog WHERE ean = '$A' AND transactietype = 'Correctie: negatieve voorraad'")->fetchColumn();
        check('correctie in het Magazijn zegt: geen telfout', $c === false || str_contains((string) $c, 'geen telfout'));
    } else {
        check('zonder magazijnvoorraad: in de gescande ruimte geboekt', $verbruikOp($A, $kamer, 'LOT-KAR') === 1);
    }

    // Eigen voorraad in het Magazijn: daar afboeken.
    verwerkScan('Ontvangst', $magazijn, $scan($A, 'LOT-MAG'));
    $r = verwerkScan('Verbruik', $kamer, $scan($A, 'LOT-MAG'));
    check('lot uit het Magazijn wordt daar afgeboekt', $verbruikOp($A, $magazijn, 'LOT-MAG') === 1);

    // Handmatig-product met serienummer op de kar: wel gevolgd.
    verwerkScan('Ontvangst', $kar, $scan($H, 'SER-1'));
    $r = verwerkScan('Verbruik', $kamer, $scan($H, 'SER-1'));
    check('serienummer van een Handmatig-product wordt gevolgd naar de kar', $verbruikOp($H, $kar, 'SER-1') === 1 && huidigeVoorraadVoorLot($H, $kar, 'SER-1') === 0);
} finally {
    $opruimen();
}
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
