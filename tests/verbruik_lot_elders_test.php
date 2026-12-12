<?php
/**
 * Test (v1.1.21): verbruik van een lot (serienummer) dat niet in de gescande
 * ruimte ligt maar op precies één andere plek, wordt van die plek
 * afgeboekt, ook als het product nog op meer plekken ligt (ander lot).
 * Praktijk: patiëntgebonden trunk in het Magazijn, ander lot op de kar,
 * verbruikt in een andere ruimte. Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/verbruik_lot_elders_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'voorraad', 'locaties'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$P = '09999990000453';
$opruimen = function () use ($pdo, $P) {
    foreach (['transactielog', 'product_plek', 'artikelen'] as $t) $pdo->prepare("DELETE FROM $t WHERE ean = ?")->execute([$P]);
};
$opruimen();
$magazijn = locatieNaamVoorSlot('berging'); $kar = locatieNaamVoorSlot('kar'); $kamer = locatieNaamVoorSlot('ik');
if (!$magazijn || !$kar || !$kamer) { echo "Overgeslagen: locaties ontbreken\n"; exit(0); }
$scan = fn($lot) => '01' . $P . '17301231' . '10' . $lot;
$netto = function (string $loc, ?string $lot = null) use ($P) { return huidigeVoorraadVoorLot($P, $loc, $lot); };
try {
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, lot_tracking) VALUES (?, 'TEST trunk', 'Overig', 'Eenmalig', 'met_lot')")->execute([$P]);
    verwerkScan('Ontvangst', $magazijn, $scan('SER-A'));
    verwerkScan('Ontvangst', $kar, $scan('SER-B'));
    $r = verwerkScan('Verbruik', $kamer, $scan('SER-A'));
    check('verbruik gelukt', !empty($r['success']));
    check('lot SER-A afgeboekt in het magazijn (daar nu 0)', $netto($magazijn, 'SER-A') === 0);
    check('ander lot op de kar ongemoeid (1)', $netto($kar, 'SER-B') === 1);
    $correcties = (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$P' AND transactietype = 'Correctie: negatieve voorraad'")->fetchColumn();
    check('geen automatische correctie in de gescande ruimte', $correcties === 0 && (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$P' AND locatie = " . $pdo->quote($kamer))->fetchColumn() === 0);
    // Lot dat nergens ligt: de bestaande regel per product geldt (het product
    // ligt nog op precies één andere plek, de kar: daar afgeboekt).
    $r = verwerkScan('Verbruik', $kamer, $scan('SER-X'));
    check('lot dat nergens ligt: bestaande regel per product (kar)', (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$P' AND transactietype = 'Verbruik' AND lot = 'SER-X' AND locatie = " . $pdo->quote($kar))->fetchColumn() === 1);

    // v1.1.21: waarschuwing "lot al verbruikt" (dubbele scan).
    $aantal = fn() => (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$P'")->fetchColumn();
    $voor = $aantal();
    $r = verwerkScan('Verbruik', $kamer, $scan('SER-A'));
    check('SER-A nog een keer: waarschuwing, niets geboekt', !empty($r['alVerbruikt']) && count($r['alVerbruiktRegels']) === 1 && $r['alVerbruiktRegels'][0]['lot'] === 'SER-A' && $aantal() === $voor);
    check('...met wanneer en waar het verbruikt is', !empty($r['alVerbruiktRegels'][0]['op']) && $r['alVerbruiktRegels'][0]['locatie'] === $magazijn);
    $r = verwerkScan('Verbruik', $kamer, $scan('SER-A'), ['bevestigAlVerbruikt' => true]);
    check('toch boeken: geboekt', !empty($r['success']) && $aantal() > $voor);
    verwerkScan('Ontvangst', $magazijn, $scan('SER-C'));
    $r = verwerkScan('Verbruik', $kamer, $scan('SER-C') . "\n" . $scan('SER-C'));
    check('zelfde lot twee keer in één ronde (1 op voorraad): waarschuwing', !empty($r['alVerbruikt']) && !empty($r['alVerbruiktRegels'][0]['zelfdeRonde']));
    $r = verwerkScan('Verbruik', $kamer, $scan('SER-C'));
    check('gewoon verbruik van een lot op voorraad: geen waarschuwing', !empty($r['success']) && empty($r['alVerbruikt']));
    $r = verwerkScan('Verbruik', $kamer, $scan('SER-NIEUW'));
    check('lot dat nooit verbruikt is (en nergens ligt): geen waarschuwing', empty($r['alVerbruikt']));
} finally {
    $opruimen();
}
echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
