<?php
/**
 * Test (v1.1.10): retour van een patiëntorder bij Verplaatsing & Retouren.
 * Verbruikt stuk kan niet retour, product buiten de order wordt geweigerd,
 * retour raakt alleen DEZE order (ook als een andere order hetzelfde lot heeft),
 * "Rest blijft op voorraad" sluit de order. Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/patientorder_retour_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/procedure_catalogus.php';
require_once __DIR__ . '/../includes/patientorder_retour.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$A = '09999990000109'; $B = '09999990000116'; $X = '09999990000123';
$mag = (string) $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'berging'")->fetchColumn();
$opruimen = function () use ($pdo, $A, $B, $X) {
    $ids = $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE besteller = 'test'")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) { $in = implode(',', array_map('intval', $ids)); $pdo->exec("DELETE FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id IN ($in)"); $pdo->exec("DELETE FROM eenmalige_bestellingen WHERE id IN ($in)"); }
    foreach ([$A, $B, $X] as $e) { $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$e]); $pdo->prepare('DELETE FROM product_plek WHERE ean = ?')->execute([$e]); $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]); }
    $pdo->exec("DELETE FROM audit_log WHERE gebruiker_naam = 'test'");
};
$tellerVoor = $pdo->query('SELECT jaar, laatste FROM ordernummer_teller')->fetchAll(PDO::FETCH_KEY_PAIR); // v1.1.30: na afloop terugzetten
$opruimen();
foreach ([[$A, 'TEST Trunk'], [$B, 'TEST Leg'], [$X, 'TEST ander']] as [$e, $n]) $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, ?, 'Overig', 'Eenmalig')")->execute([$e, $n]);
$scan = fn($e, $lot) => '01' . $e . '17301231' . '10' . $lot;

$r1 = addEenmaligeAanvraag(['ordernummer' => 'TEST-RETOUR-1', 'procedure_type' => '', 'specialist' => '', 'regels' => [['ean' => $A, 'aantal' => 1], ['ean' => $B, 'aantal' => 2]]], 'test');
$r2 = addEenmaligeAanvraag(['ordernummer' => 'TEST-RETOUR-2', 'procedure_type' => '', 'specialist' => '', 'regels' => [['ean' => $B, 'aantal' => 1]]], 'test');
verwerkAanvraagOntvangst($r1['aanvraag_id'], implode("\n", [$scan($A, 'LA1'), $scan($B, 'LB1'), $scan($B, 'LB2')]), 'test');
verwerkAanvraagOntvangst($r2['aanvraag_id'], $scan($B, 'LB2'), 'test'); // andere patiënt, zelfde lot
$o1 = $r1['aanvraag_id'];
check('order 1 staat in de retourlijst met 3 aanwezige stukken', (function () use ($o1) { foreach (getPatientordersVoorRetour() as $o) if ($o['sleutel'] === $o1) return $o['aanwezig'] === 3; return false; })());

// LB1 verbruiken (zoals Materiaalverbruik doet).
$tid = insertTransactieRegel(date('Y-m-d H:i:s'), $B, 'LB1', '2030-12-31', $mag, 'Verbruik', 1, 0, 'Dr. Test', null, null, $scan($B, 'LB1'), 'TEST Leg', 'test');
koppelScanAanEenmaligeBestellingItems([['artikel' => ['ean' => $B], 'lot' => 'LB1', 'transactielog_id' => $tid]], 'verbruikt', 'test');
$d = getPatientorderRetourDetail($o1);
check('detail: 1 verbruikt (met specialist), 2 aanwezig', $d['telling']['verbruikt'] === 1 && $d['telling']['ontvangen'] === 2 && in_array('Dr. Test', array_column($d['items'], 'specialist'), true));

$r = verwerkPatientorderRetour($o1, $scan($B, 'LB1'), $mag, '', '', 'test');
check('verbruikt stuk kan niet retour', empty($r['success']) && str_contains($r['error'], 'niet (meer) aanwezig'));
$r = verwerkPatientorderRetour($o1, $scan($X, 'LX1') . "\n" . $scan($B, 'LB2'), $mag, '', '', 'test');
check('product buiten de order: niets geboekt', empty($r['success']) && getPatientorderRetourDetail($o1)['telling']['retour'] === 0);
$r = verwerkPatientorderRetour($o1, $scan($B, 'LB2'), $mag, 'Niet gebruikt', '', 'test');
check('LB2 retour geboekt', !empty($r['success']) && ($r['verwerkt'] ?? 0) === 1 && $r['detail']['telling']['retour'] === 1);
$o2 = getPatientorderRetourDetail($r2['aanvraag_id']);
check('andere order met hetzelfde lot blijft onaangeroerd', $o2['telling']['ontvangen'] === 1 && $o2['telling']['retour'] === 0);
$n = (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$B' AND transactietype = 'Retournering' AND lot = 'LB2'")->fetchColumn();
check('retourboeking in de transactielog', $n === 1);

$r = patientorderRestNaarVoorraad($o1, 'test');
check('rest blijft op voorraad: 1 stuk (de trunk)', !empty($r['success']) && $r['aantal'] === 1 && $r['detail']['telling']['voorraad'] === 1);
$st = $pdo->prepare('SELECT e.status FROM eenmalige_bestellingen e WHERE e.aanvraag_id = ? AND e.ean = ?');
$st->execute([$o1, $A]); $sA = $st->fetchColumn();
$st->execute([$o1, $B]); $sB = $st->fetchColumn();
check('status: trunk "Op voorraad", legs "Retourneren"', $sA === 'Op voorraad' && $sB === 'Retourneren');
check('order 1 staat niet meer in de retourlijst; order 2 wel', !in_array($o1, array_column(getPatientordersVoorRetour(), 'sleutel'), true) && in_array($r2['aanvraag_id'], array_column(getPatientordersVoorRetour(), 'sleutel'), true));
check('gesloten order telt niet meer als open bestelling', !in_array($sA, ['Aangevraagd', 'Besteld', 'Ontvangen'], true) && in_array('Op voorraad', EENMALIGE_BESTELLING_AFGEROND, true));

// v1.1.11: retour gaat altijd vanaf de locatie waar de order is ontvangen,
// ook als er in het formulier iets anders gekozen stond.
$kar = (string) $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'extra_1'")->fetchColumn();
if ($kar !== '') {
    $r3 = addEenmaligeAanvraag(['ordernummer' => 'TEST-RETOUR-3', 'procedure_type' => '', 'specialist' => '', 'regels' => [['ean' => $B, 'aantal' => 1]]], 'test');
    verwerkAanvraagOntvangst($r3['aanvraag_id'], $scan($B, 'LB9'), 'test', $kar);
    check("detail kent de ontvangstlocatie ($kar)", getPatientorderRetourDetail($r3['aanvraag_id'])['locatie'] === $kar);
    $r = verwerkPatientorderRetour($r3['aanvraag_id'], $scan($B, 'LB9'), $mag, '', '', 'test'); // verkeerde locatie meegegeven
    $loc = $pdo->query("SELECT locatie FROM transactielog WHERE ean = '$B' AND lot = 'LB9' AND transactietype = 'Retournering' ORDER BY id DESC LIMIT 1")->fetchColumn();
    check("retour geboekt vanaf $kar, niet vanaf de gekozen locatie", !empty($r['success']) && $loc === $kar);
}

$opruimen();
$pdo->exec('DELETE FROM ordernummer_teller'); foreach ($tellerVoor as $j => $n) $pdo->prepare('INSERT INTO ordernummer_teller (jaar, laatste) VALUES (?, ?)')->execute([$j, $n]);
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
