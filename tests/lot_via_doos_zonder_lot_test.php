<?php
/**
 * Test (v1.1.38): "Lot via de doos" met voorraad zonder lot. Een los stuk
 * zonder lot wordt bij ontvangst zonder lot geboekt (geen vraag); bij
 * verbruik gaat een los stuk eerst van de voorraad zonder lot af, pas
 * daarna van het doos-lot -- ook binnen één indiening. Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/lot_via_doos_zonder_lot_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'voorraad', 'locaties'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$STUK = '09999990000147'; $DOOS = '09999990000154';
$opruimen = function () use ($pdo, $STUK, $DOOS) {
    foreach ([$STUK, $DOOS] as $e) {
        $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$e]);
        $pdo->prepare('DELETE FROM product_plek WHERE ean = ?')->execute([$e]);
        $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]);
    }
    $pdo->exec("DELETE FROM audit_log WHERE details LIKE '%TEST lot via doos zonder lot%'");
};
$opruimen();
$kamer = locatieNaamVoorSlot('ik');
if ($kamer === null) { echo "Overgeslagen: geen kamerlocatie\n"; exit(0); }
$lottenVerbruik = fn() => $pdo->query("SELECT lot FROM transactielog WHERE ean = '$STUK' AND transactietype = 'Verbruik' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);

try {
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, doos_ean, eenheden_per_doos, lot_tracking) VALUES (?, 'TEST lot via doos zonder lot', 'Overig', 'Handmatig', ?, 10, 'via_doos')")->execute([$STUK, $DOOS]);

    // Ontvangst van twee losse stuks zonder lot: geen lotvraag, zonder lot geboekt.
    $r = verwerkScan('Ontvangst', $kamer, "01$STUK\n01$STUK");
    check('ontvangst losse stuks: geen lotvraag', empty($r['lotOntbrekend']) && !empty($r['success']));
    $n = (int) $pdo->query("SELECT COALESCE(SUM(hoeveelheid), 0) FROM transactielog WHERE ean = '$STUK' AND transactietype = 'Ontvangst' AND lot IS NULL")->fetchColumn();
    check('2 stuks zonder lot ontvangen', $n === 2);

    // Daarna een doos met lot (10 stuks).
    verwerkScan('Ontvangst', $kamer, '01' . $DOOS . '17301231' . '10VDZL-1');

    // Verbruik van drie losse stuks in één indiening: 2x zonder lot, 1x doos-lot.
    $r = verwerkScan('Verbruik', $kamer, "01$STUK\n01$STUK\n01$STUK");
    check('verbruik geboekt', !empty($r['success']));
    $lotten = $lottenVerbruik();
    sort($lotten);
    check('eerst 2 van de voorraad zonder lot, daarna het doos-lot', $lotten === [null, null, 'VDZL-1']);

    // Voorraad zonder lot is op: het volgende losse stuk gaat op het doos-lot.
    verwerkScan('Verbruik', $kamer, "01$STUK");
    $lotten = $lottenVerbruik();
    check('zonder-lot-voorraad op: doos-lot', end($lotten) === 'VDZL-1');

    $perLot = [];
    foreach (voorraadLot() as $l) if ((string) $l['ean'] === $STUK && $l['locatie'] === $kamer) $perLot[(string) $l['lot']] = (int) $l['huidig'];
    check('voorraad: 8 op het doos-lot, niets zonder lot', ($perLot['VDZL-1'] ?? 0) === 8 && !isset($perLot['']));
} finally {
    $opruimen();
}

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
