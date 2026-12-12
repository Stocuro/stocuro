<?php
/**
 * Test (v1.1.22): lotnummers herstellen (includes/lot_herstel.php).
 * Alles gebeurt binnen ÉÉN databasetransactie die aan het eind wordt
 * teruggedraaid: er blijft niets achter, ook niet op echte data. Doet ook
 * een volledig herstel van de echte data (binnen die transactie) en
 * controleert dat de voorraad per product en locatie exact gelijk blijft.
 * Maakt geen back-up (dat deel, maakBackup(), is apart getest).
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/lot_herstel_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/lot_herstel.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();

// Terugdraaien werkt alleen met InnoDB; anders niet beginnen.
$tabellen = ['transactielog', 'transactielog_wijzigingen', 'gs1_correcties', 'audit_log', 'artikelen', 'eenmalige_bestellingen', 'eenmalige_bestelling_items', 'lot_herstel_gecontroleerd'];
$engines = $pdo->query("SELECT table_name, engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('" . implode("','", $tabellen) . "')")->fetchAll(PDO::FETCH_KEY_PAIR);
if (count($engines) !== count($tabellen) || array_diff(array_map('strtolower', $engines), ['innodb'])) { echo "Overgeslagen: niet alle tabellen zijn InnoDB\n"; exit(0); }

function gtin(string $b13): string { $s = 0; for ($i = 0; $i < 13; $i++) $s += (int) $b13[$i] * ($i % 2 === 0 ? 3 : 1); return $b13 . ((10 - $s % 10) % 10); }
[$P1, $P2, $P3, $P4] = [gtin('0999999000047'), gtin('0999999000048'), gtin('0999999000049'), gtin('0999999000050')];
$IN = sqlInList(TRANSACTIETYPES_INKOMEND); $UIT = sqlInList(TRANSACTIETYPES_UITGAAND);
$voorraad = fn() => $pdo->query("SELECT CONCAT(ean,'|',locatie) k, SUM(CASE WHEN transactietype IN ($IN) THEN hoeveelheid ELSE 0 END)-SUM(CASE WHEN transactietype IN ($UIT) THEN hoeveelheid ELSE 0 END) n FROM transactielog GROUP BY ean, locatie")->fetchAll(PDO::FETCH_KEY_PAIR);
$tel = fn(string $sql) => (int) $pdo->query($sql)->fetchColumn();
$boek = $pdo->prepare("INSERT INTO transactielog (tijdstempel, ean, locatie, transactietype, hoeveelheid, lot, vervaldatum, gs1_raw) VALUES (NOW(), ?, ?, ?, 1, ?, ?, ?)");

$pdo->beginTransaction();
try {
    foreach ([$P1, $P2, $P3, $P4] as $i => $e) $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, lot_tracking) VALUES (?, ?, 'Overig', 'Eenmalig', 'met_lot')")->execute([$e, "TEST lotherstel $i"]);
    // P1: lot met vervaldatum + serienummer erachter (oude parser), verplaatst, en één keer met de hand ingevuld.
    $raw1 = "01{$P1}10ABC12317280531" . '21SER1';
    $oud1 = 'ABC1231728053121SER1';
    $boek->execute([$P1, 'TESTLOC-A', 'Ontvangst', $oud1, null, $raw1]);
    $boek->execute([$P1, 'TESTLOC-A', 'Verplaatsing uit', $oud1, null, null]);
    $boek->execute([$P1, 'TESTLOC-B', 'Verplaatsing in', $oud1, null, null]);
    $boek->execute([$P1, 'TESTLOC-B', 'Verbruik', $oud1, null, "01{$P1}"]);
    $pdo->prepare("INSERT INTO eenmalige_bestellingen (tijdstempel, patientnummer, artikelomschrijving, ean, lot) VALUES (NOW(), 'TEST-LH', 'TEST lotherstel', ?, ?)")->execute([$P1, "ANDER, $oud1"]);
    $bestelling = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO eenmalige_bestelling_items (eenmalige_bestelling_id, ean, lot) VALUES (?, ?, ?)")->execute([$bestelling, $P1, $oud1]);
    // P2: kort lot bekend, lang lot met interne code (Abbott-patroon).
    $boek->execute([$P2, 'TESTLOC-A', 'Ontvangst', '7654321', '2028-04-30', "01{$P2}17280430107654321"]);
    $boek->execute([$P2, 'TESTLOC-A', 'Ontvangst', '7654321913101', '2028-04-30', "01{$P2}17280430107654321913101"]);
    // P3: handmatig gecorrigeerde barcode: nooit aankomen.
    $raw3 = "01{$P3}10XYZ911250101";
    $boek->execute([$P3, 'TESTLOC-A', 'Ontvangst', 'XYZ911250101', null, $raw3]);
    $pdo->prepare("INSERT INTO gs1_correcties (ean, gs1_raw, lot) VALUES (?, ?, 'XYZ911250101')")->execute([$P3, $raw3]);
    // P4: dezelfde barcode twee keer aan elkaar gescand.
    $boek->execute([$P4, 'TESTLOC-A', 'Ontvangst', substr($P4, 1), null, "01{$P4}01{$P4}"]);

    $voor = $voorraad();
    $v = lotHerstelVoorstel();
    $test = fn(array $l) => array_values(array_filter($l, fn($r) => in_array($r['ean'], [$P1, $P2, $P3, $P4], true)));
    $h = $test($v['herstel']); $c = $test($v['controleren']);
    $per = []; foreach ($h as $r) $per[$r['ean'] . '|' . $r['oudLot']] = $r;
    check('voorbeeld: P1 -> ABC123 met vervaldatum, 4 boekingen', ($per["$P1|$oud1"]['nieuwLot'] ?? '') === 'ABC123' && $per["$P1|$oud1"]['nieuweVervaldatum'] === '2028-05-31' && $per["$P1|$oud1"]['boekingen'] === 4);
    check('voorbeeld: P2 lang lot -> 7654321 (bekend lot)', ($per["$P2|7654321913101"]['nieuwLot'] ?? '') === '7654321');
    check('voorbeeld: P2 kort lot blijft', !isset($per["$P2|7654321"]));
    check('voorbeeld: handmatig gecorrigeerd lot (P3) niet aangeraakt', !array_filter($h, fn($r) => $r['ean'] === $P3) && !array_filter($c, fn($r) => $r['ean'] === $P3));
    check('voorbeeld: dubbele scan (P4) bij zelf controleren', count($c) === 1 && $c[0]['ean'] === $P4 && $c[0]['reden'] === 'dubbel');
    $m = markeerLotGecontroleerd($P4, substr($P4, 1), 'Test lotherstel');
    $c2 = $test(lotHerstelVoorstel()['controleren']);
    check('gecontroleerd afvinken: P4 verdwijnt uit zelf controleren', $m['success'] === true && count($c2) === 0);
    check('...en telt mee als gecontroleerd', lotHerstelVoorstel()['gecontroleerd'] >= 1);
    check('voorbeeld wijzigt niets', $tel("SELECT COUNT(*) FROM transactielog WHERE ean = '$P1' AND lot = '$oud1'") === 4);

    $r = herstelLotten($h, 'Test lotherstel');
    check('herstel: 5 boekingen (4 van P1, 1 van P2)', $r['boekingen'] === 5);
    check('P1: alle 4 boekingen nu ABC123 / 2028-05-31', $tel("SELECT COUNT(*) FROM transactielog WHERE ean = '$P1' AND lot = 'ABC123' AND vervaldatum = '2028-05-31'") === 4);
    check('P2: alles onder lot 7654321', $tel("SELECT COUNT(*) FROM transactielog WHERE ean = '$P2' AND lot = '7654321'") === 2);
    check('P3: ongewijzigd', $tel("SELECT COUNT(*) FROM transactielog WHERE ean = '$P3' AND lot = 'XYZ911250101'") === 1);
    check('patiëntorderstuk mee hersteld (lot + vervaldatum)', $tel("SELECT COUNT(*) FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id = $bestelling AND lot = 'ABC123' AND vervaldatum = '2028-05-31'") === 1);
    check('patiëntorder: alleen het foute lot in de lijst vervangen', $pdo->query("SELECT lot FROM eenmalige_bestellingen WHERE id = $bestelling")->fetchColumn() === 'ANDER, ABC123');
    check('oude waarden in het logboek (5)', $tel("SELECT COUNT(*) FROM transactielog_wijzigingen WHERE actie = 'lot_gecorrigeerd' AND gebruiker_naam = 'Test lotherstel'") === 5);
    check('geen handmatige correcties toegevoegd', $tel("SELECT COUNT(*) FROM gs1_correcties WHERE ean IN ('$P1','$P2')") === 0);
    check('voorraad per product en locatie gelijk', $voorraad() == $voor);

    // De rest van de (echte) data, nog steeds binnen de transactie.
    $rest = lotHerstelVoorstel();
    $aantal = $tel('SELECT COUNT(*) FROM transactielog'); $som = $tel('SELECT COALESCE(SUM(hoeveelheid),0) FROM transactielog');
    $r = herstelLotten($rest['herstel'], 'Test lotherstel');
    check('volledig herstel: aantal boekingen = voorbeeld (' . $rest['boekingen'] . ')', $r['boekingen'] === $rest['boekingen']);
    check('volledig herstel: geen boekingen erbij of eraf', $tel('SELECT COUNT(*) FROM transactielog') === $aantal && $tel('SELECT COALESCE(SUM(hoeveelheid),0) FROM transactielog') === $som);
    check('volledig herstel: voorraad per product en locatie exact gelijk', $voorraad() == $voor);
    check('volledig herstel: bestaande vervaldatums niet overschreven', $tel("SELECT COUNT(*) FROM transactielog_wijzigingen WHERE actie = 'lot_gecorrigeerd' AND gebruiker_naam = 'Test lotherstel' AND JSON_VALUE(oude_waarden, '$.vervaldatum') IS NOT NULL AND NOT (JSON_VALUE(oude_waarden, '$.vervaldatum') <=> JSON_VALUE(nieuwe_waarden, '$.vervaldatum'))") === 0);
    check('volledig herstel: daarna niets meer te herstellen', count(lotHerstelVoorstel()['herstel']) === 0);
} finally {
    $pdo->rollBack();
}
check('teruggedraaid: geen testdata en geen wijzigingen achtergebleven', $tel("SELECT COUNT(*) FROM lot_herstel_gecontroleerd WHERE ean = '$P4'") === 0 && $tel("SELECT COUNT(*) FROM artikelen WHERE ean IN ('$P1','$P2','$P3','$P4')") === 0 && $tel("SELECT COUNT(*) FROM transactielog_wijzigingen WHERE gebruiker_naam = 'Test lotherstel'") === 0);
echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
