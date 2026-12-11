<?php
/**
 * Test (v1.1.17): lotregistratie "Lot via de doos". Ontvangst van de doos
 * (doos-EAN met lot + datum) boekt 10 stuks met lot; een los stuk scannen
 * geeft geen foutsignaal; verbruik van een los stuk boekt het enige/oudste
 * lot af. Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/lot_via_doos_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'voorraad', 'locaties', 'scan_preview', 'compleetheid'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$STUK = '09999990000123'; $DOOS = '09999990000130';
$opruimen = function () use ($pdo, $STUK, $DOOS) {
    foreach ([$STUK, $DOOS] as $e) {
        $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$e]);
        $pdo->prepare('DELETE FROM product_plek WHERE ean = ?')->execute([$e]);
        $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]);
    }
    $pdo->exec("DELETE FROM audit_log WHERE details LIKE '%TEST lot via doos%'");
};
$opruimen();
$kamer = locatieNaamVoorSlot('ik');
if ($kamer === null) { echo "Overgeslagen: geen kamerlocatie\n"; exit(0); }

try {
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, doos_ean, eenheden_per_doos, lot_tracking) VALUES (?, 'TEST lot via doos', 'Overig', 'Handmatig', ?, 10, 'via_doos')")->execute([$STUK, $DOOS]);
    check('instelling via_doos opgeslagen (migratie 069)', $pdo->query("SELECT lot_tracking FROM artikelen WHERE ean = '$STUK'")->fetchColumn() === 'via_doos');

    // Ontvangst: de doos met lot + datum -> 10 stuks met dat lot.
    $r = verwerkScan('Ontvangst', $kamer, '01' . $DOOS . '17301231' . '10VDLOT-B');
    check('ontvangst doos geboekt', !empty($r['success']));
    $lotten = array_values(array_filter(voorraadLot(), fn($l) => (string) $l['ean'] === $STUK && $l['locatie'] === $kamer));
    check('10 stuks met lot VDLOT-B', count($lotten) === 1 && $lotten[0]['lot'] === 'VDLOT-B' && (int) $lotten[0]['huidig'] === 10);

    // Scanlijst: los stuk zonder lot -> geen foutsignaal, wel label.
    $pv = scanPreview(['01' . $STUK], $kamer)['regels'][0];
    check('los stuk: geen ontbrekend lot/datum (geen piep)', $pv['type'] === 'product' && $pv['mist'] === []);
    check('los stuk: label lot via de doos', $pv['lotViaDoos'] === true);
    // Doos zonder lot blijft onvolledig.
    $pvDoos = scanPreview(['01' . $DOOS], $kamer)['regels'][0];
    check('doos zonder lot: wel onvolledig', in_array('lot', $pvDoos['mist'], true) && $pvDoos['lotViaDoos'] === false);

    // Verbruik van een los stuk: het enige lot wordt afgeboekt.
    $r = verwerkScan('Verbruik', $kamer, '01' . $STUK);
    check('verbruik los stuk geboekt', !empty($r['success']));
    $lot = $pdo->query("SELECT lot FROM transactielog WHERE ean = '$STUK' AND transactietype = 'Verbruik' ORDER BY id DESC LIMIT 1")->fetchColumn();
    check('verbruik op lot VDLOT-B', $lot === 'VDLOT-B');

    // Tweede doos met een eerder verlopend lot: verbruik pakt het oudste lot.
    verwerkScan('Ontvangst', $kamer, '01' . $DOOS . '17280630' . '10VDLOT-A');
    verwerkScan('Verbruik', $kamer, '01' . $STUK);
    $lot = $pdo->query("SELECT lot FROM transactielog WHERE ean = '$STUK' AND transactietype = 'Verbruik' ORDER BY id DESC LIMIT 1")->fetchColumn();
    check('bij twee lotten: oudste lot (VDLOT-A) afgeboekt', $lot === 'VDLOT-A');

    // Compleetheid: via_doos zonder doosverpakking wordt gemeld.
    $pdo->prepare('UPDATE artikelen SET doos_ean = NULL, eenheden_per_doos = NULL WHERE ean = ?')->execute([$STUK]);
    $c = array_values(array_filter(getOnvolledigeProducten(), fn($p) => (string) $p['ean'] === $STUK));
    check('melding: lot via de doos zonder doos', $c && in_array('lotViaDoosZonderDoos', $c[0]['ontbrekend'], true));
} finally {
    $opruimen();
}

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
