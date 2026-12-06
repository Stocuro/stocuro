<?php
/**
 * V2 stap 1d: noodvoorraad (de Noodbak als kast in de Container, met een
 * eigen scankeuze) en kasten onder een kar. Alles in een transactie die
 * wordt teruggedraaid.
 *
 *   docker exec stocuro-app-1 php tests/noodvoorraad_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'plekken', 'locaties', 'voorraad', 'scan_preview'] as $m) require_once __DIR__ . "/../includes/$m.php";

$pdo = db();
$goed = 0; $fout = 0;
$check = function (string $naam, $is, $verwacht) use (&$goed, &$fout) {
    if ($is == $verwacht) { $goed++; return; }
    $fout++;
    echo "FOUT $naam: " . json_encode($is, JSON_UNESCAPED_UNICODE) . ' verwacht ' . json_encode($verwacht, JSON_UNESCAPED_UNICODE) . "\n";
};
$alias = null;
foreach (plekScanAliassen() as $naam => $a) if ($a['nood']) { $alias = $a + ['naam' => $naam]; break; }
if ($alias === null) { echo "Overgeslagen: geen noodvoorraad-kast met scankeuze\n"; exit(0); }
$loc = $alias['locatie'];
$noodId = $alias['kastId'];
$check('scankeuze is een kast van een locatie', [plekScanAlias($alias['naam'])['locatie'], plekScanAlias('Bestaat niet')], [$loc, null]);

$pdo->beginTransaction();
try {
    plekCacheLegen();
    // Testproduct: vaste kast + noodvoorraad, zelfde lot in beide.
    $ean = (string) $pdo->query("SELECT p.ean FROM product_plek p WHERE p.locatie_sleutel = 'ik' AND p.is_vast = 1 AND p.kast_id IS NOT NULL AND p.kast_id <> $noodId LIMIT 1")->fetchColumn();
    $vast = plekVasteKastId($ean, $loc);
    zetKastPlek($ean, $loc, $alias['kast'], 1, 1);
    $t = date('Y-m-d H:i:s');
    insertTransactieRegel($t, $ean, 'NOOD-1', '2031-03-31', $loc, 'Ontvangst', 2, 1.0, null, null, null, null, 'Test', null, null, $vast);
    insertTransactieRegel($t, $ean, 'NOOD-1', '2031-03-31', $loc, 'Ontvangst', 1, 1.0, null, null, null, null, 'Test', null, null, $noodId);
    $lot = fn() => plekVoorraadPerKast($ean, $loc, true, 'NOOD-1', '2031-03-31');
    $check('beginstand', $lot(), [$vast => 2, $noodId => 1]);

    // Verbruik op de locatie: eerst de vaste kast, de noodvoorraad als laatste.
    $check('verbruik 3: vaste kast eerst, noodvoorraad laatst', plekKastenVoorBoeking($ean, $loc, 'NOOD-1', '2031-03-31', 'Verbruik', 3), [[$vast, 2], [$noodId, 1]]);
    // Verbruik via de scankeuze: precies uit de noodvoorraad.
    $id = insertTransactieRegel($t, $ean, 'NOOD-1', '2031-03-31', $alias['naam'], 'Verbruik', 1, 1.0, null, null, null, null, 'Test');
    $r = $pdo->query("SELECT locatie, kast_id FROM transactielog WHERE id = $id")->fetch(PDO::FETCH_NUM);
    $check('scankeuze boekt op locatie + noodkast', [$r[0], (int) $r[1]], [$loc, $noodId]);
    $check('noodvoorraad leeg', $lot()[$noodId] ?? 0, 0);
    $check('voorraad op scankeuze', scanLocatieVoorraad($ean, $alias['naam'], huidigeVoorraadPerLocatie($ean)), plekVoorraadInKast($ean, $loc, $noodId));
    $check('lotten op scankeuze', lotenOpVoorraadVoorEanLocatie($ean, $alias['naam']), []);
    // Aanvullen: de noodvoorraad eerst (die mist er 1).
    $verdeling = plekKastenVoorBoeking($ean, $loc, 'NOOD-1', '2031-03-31', 'Verplaatsing in', 1);
    $check('aanvullen: noodvoorraad eerst', $verdeling, [[$noodId, 1]]);
    // Negatief op de scankeuze wordt in die kast gecorrigeerd.
    insertTransactieRegel($t, $ean, 'NOOD-1', '2031-03-31', $alias['naam'], 'Verbruik', 1, 1.0, null, null, null, null, 'Test');
    voorkomNegatieveVoorraad($ean, $alias['naam'], 'NOOD-1', '2031-03-31', 'Test', 1.0, 'Test');
    $check('correctie op noodkast', $lot()[$noodId] ?? 0, 0);

    // Kar met laden.
    $indeling = plekKastIndeling($loc);
    $karren = array_keys(array_filter($indeling, fn($k) => $k['kinderen'] > 0));
    if ($karren) {
        $kar = $karren[0];
        $keuzes = kastlocatiesVoorLocatie($loc, true);
        $check('kar zelf is geen keuze om te vullen', in_array($kar, $keuzes, true), false);
        $lade = array_keys(array_filter($indeling, fn($k) => $k['ouder'] === $kar))[0];
        $check('lade wel', in_array($lade, $keuzes, true), true);
        $check('lade onder kar in overzicht', array_values(array_filter(kastenOverzicht(), fn($l) => $l['locatie'] === $loc))[0]['kasten'][array_search($lade, array_column(array_values(array_filter(kastenOverzicht(), fn($l) => $l['locatie'] === $loc))[0]['kasten'], 'naam'))]['ouder'], $kar);
        $check('kar onder lade geweigerd', kastOuderZetten($loc, $kar, $lade)['success'], false);
        $check('lade los en terug', [kastOuderZetten($loc, $lade, '')['success'], kastOuderZetten($loc, $lade, $kar)['success']], [true, true]);
    }
} finally {
    $pdo->rollBack();
}
echo "$goed goed, $fout fout\n";
exit($fout ? 1 : 0);
