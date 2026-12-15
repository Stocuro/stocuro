<?php
/**
 * Test van productcode + losse "lot jaar"-code (v1.1.34), zoals Aguettant:
 * "O370056770006 7" en "E1061A0103 2027". Het scanveld voegt ze samen tot
 * "<productcode> | <lot> <jaar>"; bij indienen wordt de maand gevraagd.
 * Ruimt alles weer op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/lot_jaar_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transacties.php';
require_once __DIR__ . '/../includes/scan_preview.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$EAN = 'O9999990000642';
$SCAN = 'O999999000064 2';
$loc = $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'ik'")->fetchColumn();
function opruimen(): void {
    global $pdo, $EAN;
    $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$EAN]);
    $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$EAN]);
}
opruimen();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST lot-jaar', 'Geneesmiddelen', 'Automatisch')")->execute([$EAN]);

check('parser: lot en jaar', gs1SplitsLotJaarRegel("$SCAN | E1061A0103 2027") === ['product' => $SCAN, 'lot' => 'E1061A0103', 'jaar' => 2027]);
check('parser: gewone regel niet', gs1SplitsLotJaarRegel('0103700567700067') === null && gs1SplitsLotJaarRegel('E1061A0103 2027') === null);

$regel = "$SCAN | E1061A0103 2027";
$split = splitsBekendOnbekend([$regel], false);
$item = $split['bekend'][0] ?? null;
check('samengevoegde regel is het product', $item && $item['artikel']['ean'] === $EAN);
check('lot overgenomen, jaar bewaard, nog geen datum', $item && $item['parsed']['lot'] === 'E1061A0103' && $item['parsed']['vervalJaar'] === 2027 && $item['parsed']['expiry'] === null);

$items = [$item + ['effectieveLocatie' => $loc]];
$r = losLottenOp($items, false, []);
check('ontvangst: maand wordt gevraagd', count($r['lotProblemen']) === 1 && $r['lotProblemen'][0]['vervalJaar'] === 2027 && $r['lotProblemen'][0]['lot'] === 'E1061A0103');
$r = losLottenOp($items, false, [$regel => ['lot' => 'E1061A0103', 'vervaldatum' => '2027-03-31']]);
check('met maand: geboekt met 31-03-2027', !$r['lotProblemen'] && $r['resolved'][0]['expirySql'] === '2027-03-31' && $r['resolved'][0]['lot'] === 'E1061A0103');
$r = losLottenOp($items, true, [], true);
check('afboeken: niet blokkeren', !$r['lotProblemen'] && $r['resolved'][0]['lot'] === 'E1061A0103');

$p = scanPreview([$regel], $loc)['regels'][0];
check('scanlijst: product, geen foutsignaal, jaar zichtbaar', $p['type'] === 'product' && $p['mist'] === [] && $p['vervalJaar'] === 2027);

// Echt boeken, daarna is de datum van dit lot bekend.
$res = verwerkScan('Ontvangst', $loc, $regel, ['gebruikerNaam' => 'test', 'lotInvoer' => [$regel => ['lot' => 'E1061A0103', 'vervaldatum' => '2027-03-31']]]);
check('ontvangst geboekt', !empty($res['success']) && $res['verwerkt'] === 1);
$rij = $pdo->query("SELECT lot, vervaldatum FROM transactielog WHERE ean = '$EAN'")->fetch();
check('transactie met lot en vervaldatum', $rij && $rij['lot'] === 'E1061A0103' && $rij['vervaldatum'] === '2027-03-31');
$item2 = splitsBekendOnbekend([$regel], false)['bekend'][0];
check('tweede keer: datum van het bekende lot', $item2['parsed']['expiry'] === '31-03-2027');
$r = losLottenOp([$item2 + ['effectieveLocatie' => $loc]], false, []);
check('tweede keer: niets gevraagd', !$r['lotProblemen'] && $r['resolved'][0]['expirySql'] === '2027-03-31');
check('kale productcode blijft werken', (splitsBekendOnbekend([$SCAN], false)['bekend'][0]['artikel']['ean'] ?? '') === $EAN);

opruimen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
