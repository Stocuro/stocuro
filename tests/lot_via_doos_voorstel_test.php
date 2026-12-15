<?php
/**
 * Test (v1.1.37): voorstel "Lot via de doos" bij Beheerder-taken.
 * Maakt een testproduct met scans aan en ruimt alles op (ook de
 * negeerlijst wordt teruggezet).
 * Draaien: php tests/lot_via_doos_voorstel_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/taken.php';
require_once __DIR__ . '/../includes/backup.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }

// --- Soort scan
$ean = '09999990000446'; $doos = '19999990000443';
check('kale EAN (13 cijfers) = kaal', lotViaDoosSoortScan('9999990000446', $ean, $doos) === 'kaal');
check('"01" + EAN = kaal', lotViaDoosSoortScan('0109999990000446', $ean, $doos) === 'kaal');
check('"01" + 13 cijfers (zo stuurt de scanner lidocaïne) = kaal', lotViaDoosSoortScan('019999990000446', $ean, $doos) === 'kaal');
check('doos met lot', lotViaDoosSoortScan('0119999990000443' . '17280531' . '10ABC123', $ean, $doos) === 'doosMetLot');
check('los stuk met lot', lotViaDoosSoortScan('0109999990000446' . '17280531' . '10ABC123', $ean, $doos) === 'losMetLot');
check('kale doos-EAN telt niet', lotViaDoosSoortScan('19999990000443', $ean, $doos) === null);
check('ander product telt niet', lotViaDoosSoortScan('8717973383468', $ean, $doos) === null);
check('lange rommel geeft geen fout', lotViaDoosSoortScan('003829030060071730123110260113', $ean, $doos) === null);

// --- Met een testproduct
$pdo = db();
$negeerVoor = appInstelling(LOT_VIA_DOOS_GENEGEERD, '[]');
$naam = 'TEST lot via doos';
$pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$ean]);
$pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$ean]);
$vind = function () use ($ean) { foreach (getLotViaDoosVoorstellen() as $v) if ($v['ean'] === $ean) return $v; return null; };
$scan = function (string $raw, ?string $lot) use ($pdo, $ean, $naam) {
    $pdo->prepare("INSERT INTO transactielog (tijdstempel, ean, lot, locatie, transactietype, hoeveelheid, aangemaakt_door, gs1_raw, productnaam) VALUES (NOW(), ?, ?, 'Container', 'Verbruik', 1, 'test', ?, ?)")
        ->execute([$ean, $lot, $raw, $naam]);
};
try {
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, status, lot_tracking) VALUES (?, ?, 'Geneesmiddelen', 'Automatisch', 'Actief', 'automatisch')")->execute([$ean, $naam]);
    $scan('019999990000446', null); $scan('019999990000446', null);
    check('2x kaal: nog geen voorstel', $vind() === null);
    $scan('019999990000446', '18B2282'); // lot door Stocuro ingevuld, niet uit de barcode
    $v = $vind();
    check('3x kaal (ook als Stocuro het lot invulde): voorstel, doos nog nodig', $v !== null && $v['soort'] === 'doos' && $v['kaal'] === 3);
    $pdo->prepare('UPDATE artikelen SET doos_ean = ?, eenheden_per_doos = 10 WHERE ean = ?')->execute([$doos, $ean]);
    check('doos-EAN bekend maar nooit met lot gescand: nog steeds doos nodig', ($vind()['soort'] ?? '') === 'doos');
    $scan('0119999990000443' . '17280531' . '10ABC123', 'ABC123');
    check('doos met lot gescand: klaar', ($vind()['soort'] ?? '') === 'klaar');
    $scan('0109999990000446' . '17280531' . '10XYZ9', 'XYZ9');
    check('los stuk ooit mét lot in de barcode: geen voorstel', $vind() === null);
    $pdo->prepare("DELETE FROM transactielog WHERE ean = ? AND lot = 'XYZ9'")->execute([$ean]);
    check('...weer weg: voorstel terug', ($vind()['soort'] ?? '') === 'klaar');
    $res = lotViaDoosNegeer($ean);
    check('negeren: voorstel weg', !empty($res['success']) && $vind() === null && in_array($ean, lotViaDoosGenegeerd(), true));
    zetAppInstelling(LOT_VIA_DOOS_GENEGEERD, $negeerVoor);
    check('...negeerlijst teruggezet: voorstel terug', $vind() !== null);
    $r = setArtikelLotTracking($ean, 'via_doos');
    check('aangezet: voorstel verdwijnt', !empty($r['success']) && $vind() === null);
    $pdo->prepare("UPDATE artikelen SET lot_tracking = 'automatisch', status = 'Niet leverbaar' WHERE ean = ?")->execute([$ean]);
    check('niet leverbaar: geen voorstel', $vind() === null);
} finally {
    zetAppInstelling(LOT_VIA_DOOS_GENEGEERD, $negeerVoor);
    $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$ean]);
    $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$ean]);
}
check('opgeruimd', (int) $pdo->query("SELECT COUNT(*) FROM artikelen WHERE ean = '$ean'")->fetchColumn() === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$ean'")->fetchColumn() === 0
    && appInstelling(LOT_VIA_DOOS_GENEGEERD, '[]') === $negeerVoor);

echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
