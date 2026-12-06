<?php
/**
 * V2 stap 1c: voorraad per kast. Controleert de automatische kastkeuze bij
 * boeken (plekKastenVoorBoeking()) en dat de voorraad per locatie gelijk
 * blijft aan de optelsom van de kasten. Alles in een transactie die wordt
 * teruggedraaid.
 *
 *   docker exec stocuro-app-1 php tests/kast_voorraad_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'plekken', 'voorraad'] as $m) require_once __DIR__ . "/../includes/$m.php";

$pdo = db();
$goed = 0; $fout = 0;
$check = function (string $naam, $is, $verwacht) use (&$goed, &$fout) {
    if ($is == $verwacht) { $goed++; return; }
    $fout++;
    echo "FOUT $naam: " . json_encode($is, JSON_UNESCAPED_UNICODE) . ' verwacht ' . json_encode($verwacht, JSON_UNESCAPED_UNICODE) . "\n";
};

// 1. Overal: voorraad per locatie = optelsom per kast.
$afwijkend = [];
foreach ($pdo->query('SELECT DISTINCT ean, locatie FROM transactielog') as $r) {
    $loc = (int) (huidigeVoorraadPerLocatie((string) $r['ean'])[$r['locatie']] ?? 0);
    $som = array_sum(plekVoorraadPerKast((string) $r['ean'], (string) $r['locatie']));
    if ($loc !== $som) $afwijkend[] = "{$r['ean']}@{$r['locatie']}: $loc vs $som";
}
$check('locatie = som van kasten', $afwijkend, []);

// 2. Kastkeuze, op een product met een vaste kast en voorraad.
$kamer = locatieNaamVoorSlot('ik');
$rij = $pdo->query("SELECT p.ean, p.kast_id FROM product_plek p WHERE p.locatie_sleutel = 'ik' AND p.kast_id IS NOT NULL LIMIT 1")->fetch();
if (!$rij || $kamer === null) { echo "Overgeslagen: geen product met vaste kast\n"; exit(0); }
$ean = (string) $rij['ean'];
$vast = (int) $rij['kast_id'];
$naam = 'Testproduct';
$t = date('Y-m-d H:i:s');

$pdo->beginTransaction();
try {
    plekCacheLegen();
    $tweede = plekKastId('ik', 'Testkast 1c');
    // Inkomend zonder kast: vaste kast.
    $id = insertTransactieRegel($t, $ean, 'LOT-A', '2030-01-31', $kamer, 'Ontvangst', 4, 1.0, null, null, null, null, $naam);
    $check('ontvangst naar vaste kast', (int) $pdo->query("SELECT kast_id FROM transactielog WHERE id = $id")->fetchColumn(), $vast);
    // Ontvangst expliciet in de tweede kast (lot B) en lot A ook daar.
    insertTransactieRegel($t, $ean, 'LOT-B', '2030-02-28', $kamer, 'Ontvangst', 3, 1.0, null, null, null, null, $naam, null, null, $tweede);
    insertTransactieRegel($t, $ean, 'LOT-A', '2030-01-31', $kamer, 'Ontvangst', 2, 1.0, null, null, null, null, $naam, null, null, $tweede);
    $check('lot A per kast', plekVoorraadPerKast($ean, $kamer, true, 'LOT-A', '2030-01-31'), [$vast => 4, $tweede => 2]);

    // Verbruik lot B: ligt alleen in de tweede kast.
    $id = insertTransactieRegel($t, $ean, 'LOT-B', '2030-02-28', $kamer, 'Verbruik', 1, 1.0, null, null, null, null, $naam);
    $check('verbruik uit kast waar het lot ligt', (int) $pdo->query("SELECT kast_id FROM transactielog WHERE id = $id")->fetchColumn(), $tweede);
    // Verbruik lot A: eerst de vaste kast.
    $id = insertTransactieRegel($t, $ean, 'LOT-A', '2030-01-31', $kamer, 'Verbruik', 1, 1.0, null, null, null, null, $naam);
    $check('verbruik eerst uit vaste kast', (int) $pdo->query("SELECT kast_id FROM transactielog WHERE id = $id")->fetchColumn(), $vast);
    // Verbruik 5 van lot A (3 in vaste kast, 2 in tweede): verdeeld.
    $batch = nieuweBatchId();
    insertTransactieRegel($t, $ean, 'LOT-A', '2030-01-31', $kamer, 'Verbruik', 5, 1.0, null, null, null, null, $naam, null, $batch);
    $verdeling = $pdo->query("SELECT kast_id, hoeveelheid FROM transactielog WHERE batch_id = '$batch' ORDER BY id")->fetchAll(PDO::FETCH_NUM);
    $check('verbruik verdeeld over kasten', array_map(fn($r) => [(int) $r[0], (int) $r[1]], $verdeling), [[$vast, 3], [$tweede, 2]]);
    $check('lot A daarna leeg', plekVoorraadPerKast($ean, $kamer, true, 'LOT-A', '2030-01-31'), [$vast => 0, $tweede => 0]);
    // Meer verbruik dan er is: rest naar de vaste kast.
    $verdeling = plekKastenVoorBoeking($ean, $kamer, 'LOT-B', '2030-02-28', 'Verbruik', 5);
    $check('tekort: rest naar vaste kast', $verdeling, [[$tweede, 2], [$vast, 3]]);
    // Correctie: naar de kast die negatief staat.
    insertTransactieRegel($t, $ean, 'LOT-C', null, $kamer, 'Verbruik', 1, 1.0, null, null, null, null, $naam, null, null, $tweede);
    $check('correctie naar negatieve kast', plekKastenVoorBoeking($ean, $kamer, 'LOT-C', null, 'Correctie: negatieve voorraad', 1), [[$tweede, 1]]);
} finally {
    $pdo->rollBack();
}
echo "$goed goed, $fout fout\n";
exit($fout ? 1 : 0);
