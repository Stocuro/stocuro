<?php
/**
 * Test (v1.1.10): patiëntorders ontvangen bij Goederenontvangst, geboekt op de
 * gekozen locatie; ook losse bestellingen (vrije tekst of één product).
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/patientorder_ontvangst_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/patientorder_ontvangst.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$A = '09999990000130'; $B = '09999990000147';
$kar = (string) $pdo->query("SELECT naam FROM locaties WHERE naam = 'EVAR Kar'")->fetchColumn() ?: (string) $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'kar'")->fetchColumn();
$opruimen = function () use ($pdo, $A, $B) {
    $ids = $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE besteller = 'test'")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) { $in = implode(',', array_map('intval', $ids)); $pdo->exec("DELETE FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id IN ($in)"); $pdo->exec("DELETE FROM eenmalige_bestellingen WHERE id IN ($in)"); }
    foreach ([$A, $B] as $e) { $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$e]); $pdo->prepare('DELETE FROM product_plek WHERE ean = ?')->execute([$e]); $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]); }
    $pdo->exec("DELETE FROM audit_log WHERE gebruiker_naam = 'test'");
};
$tellerVoor = $pdo->query('SELECT jaar, laatste FROM ordernummer_teller')->fetchAll(PDO::FETCH_KEY_PAIR); // v1.1.30: na afloop terugzetten
$opruimen();
foreach ([[$A, 'TEST Body'], [$B, 'TEST Limb']] as [$e, $n]) $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, ?, 'Overig', 'Eenmalig')")->execute([$e, $n]);
$scan = fn($e, $lot) => '01' . $e . '17301231' . '10' . $lot;

$r = addEenmaligeAanvraag(['ordernummer' => 'TEST-ONTV-1', 'procedure_type' => '', 'specialist' => '', 'regels' => [['ean' => $A, 'aantal' => 1], ['ean' => $B, 'aantal' => 2]]], 'test');
$k = $r['aanvraag_id'];
check('order staat in de ontvangstlijst (0 van 3 binnen)', (function () use ($k) { foreach (getPatientordersVoorOntvangst() as $o) if ($o['sleutel'] === $k) return $o['binnen'] === 0 && $o['gevraagd'] === 3; return false; })());
$res = verwerkPatientorderOntvangst($k, $scan($A, 'O1') . "\n" . $scan($B, 'O2'), $kar, 'test');
check('2 stuks ontvangen', !empty($res['success']) && $res['detail']['ontvangen'] === 2 && !$res['detail']['compleet']);
$loc = $pdo->query("SELECT DISTINCT locatie FROM transactielog WHERE ean IN ('$A', '$B') AND transactietype = 'Ontvangst'")->fetchAll(PDO::FETCH_COLUMN);
check("geboekt op de gekozen locatie ($kar)", $loc === [$kar]);
$res = verwerkPatientorderOntvangst($k, $scan($B, 'O3'), $kar, 'test');
check('laatste stuk: order compleet en uit de lijst', !empty($res['success']) && $res['detail']['compleet'] && !in_array($k, array_column(getPatientordersVoorOntvangst(), 'sleutel'), true));

// Losse bestelling met vrije tekst: elk bekend product mag.
addEenmaligeBestelling(['ordernummer' => 'TEST-ONTV-2', 'artikelomschrijving' => 'Gore', 'procedure_type' => '', 'specialist' => '', 'hoeveelheid' => 1], 'test');
$losId = (int) $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE ordernummer = 'TEST-ONTV-2'")->fetchColumn();
$res = verwerkPatientorderOntvangst('los-' . $losId, $scan($A, 'O4'), $kar, 'test');
check('losse vrije-tekstbestelling: product ontvangen, compleet', !empty($res['success']) && $res['detail']['compleet'] && $res['detail']['regels'][0]['status'] === 'Ontvangen');
// Losse bestelling met één product: ander product geweigerd.
addEenmaligeBestelling(['ordernummer' => 'TEST-ONTV-3', 'artikelomschrijving' => 'TEST Limb', 'ean' => $B, 'procedure_type' => '', 'specialist' => '', 'hoeveelheid' => 2], 'test');
$los2 = (int) $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE ordernummer = 'TEST-ONTV-3'")->fetchColumn();
check('losse bestelling met product: ander product geweigerd', empty(verwerkPatientorderOntvangst('los-' . $los2, $scan($A, 'O5'), $kar, 'test')['success']));
$res = verwerkPatientorderOntvangst('los-' . $los2, $scan($B, 'O6'), $kar, 'test');
check('1 van 2 binnen: nog niet compleet, gevraagd aantal bewaard', !empty($res['success']) && !$res['detail']['compleet'] && $res['detail']['aangevraagd'] === 2 && $res['detail']['ontvangen'] === 1);
check('zonder locatie: geweigerd', empty(verwerkPatientorderOntvangst('los-' . $los2, $scan($B, 'O7'), '', 'test')['success']));

// Vrije-tekstbestelling waarop een hele set binnenkomt (A, B, B): één regel per product.
addEenmaligeBestelling(['ordernummer' => 'TEST-ONTV-4', 'artikelomschrijving' => 'EVAR set', 'procedure_type' => 'EVAR', 'specialist' => '', 'hoeveelheid' => 1], 'test');
$los3 = (int) $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE ordernummer = 'TEST-ONTV-4'")->fetchColumn();
$res = verwerkPatientorderOntvangst('los-' . $los3, $scan($A, 'O8') . "\n" . $scan($B, 'O9') . "\n" . $scan($B, 'O10'), $kar, 'test');
$regels = $res['detail']['regels'] ?? [];
$perEan = array_column($regels, 'aangevraagd', 'ean');
check('gemengde set: opgesplitst in 2 regels (1× A, 2× B) binnen één order', !empty($res['success']) && count($regels) === 2 && ($perEan[$A] ?? 0) === 1 && ($perEan[$B] ?? 0) === 2);
check('...alles ontvangen en compleet, procedure overgenomen', $res['detail']['compleet'] && $res['detail']['ontvangen'] === 3 && $res['detail']['procedure'] === 'EVAR'
    && count(array_filter($regels, fn($r) => $r['status'] === 'Ontvangen')) === 2);

$opruimen();
$pdo->exec('DELETE FROM ordernummer_teller'); foreach ($tellerVoor as $j => $n) $pdo->prepare('INSERT INTO ordernummer_teller (jaar, laatste) VALUES (?, ?)')->execute([$j, $n]);
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
