<?php
/**
 * Test (v1.1.10): patiëntgebonden aanvraag met meerdere regels uit een
 * catalogus, ontvangen per aanvraag (incl. product met tijdelijke EAN dat via
 * het catalogusnummer in de barcode gekoppeld wordt). Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/aanvraag_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/procedure_catalogus.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$A = 'TIJDTESTAANV01'; $REF = 'TESTAANV01'; $GTIN_A = '09999990000086'; $B = '09999990000079'; $ANDER = '09999990000093';
$opruimen = function () use ($pdo, $A, $GTIN_A, $B, $ANDER) {
    $ids = $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE besteller = 'test'")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) { $in = implode(',', array_map('intval', $ids)); $pdo->exec("DELETE FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id IN ($in)"); $pdo->exec("DELETE FROM eenmalige_bestellingen WHERE id IN ($in)"); }
    foreach ([$A, $GTIN_A, $B, $ANDER] as $e) { $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$e]); $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]); }
    $pdo->exec("DELETE FROM audit_log WHERE gebruiker_naam = 'test' OR details LIKE '%TESTAANV01%'");
};
$tellerVoor = $pdo->query('SELECT jaar, laatste FROM ordernummer_teller')->fetchAll(PDO::FETCH_KEY_PAIR); // v1.1.30: na afloop terugzetten
$opruimen();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, artikelref, merk) VALUES (?, 'TEST Trunk 20mm', 'Overig', 'Eenmalig', ?, 'TESTMERK')")->execute([$A, $REF]);
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, artikelref, merk) VALUES (?, 'TEST Leg 12mm', 'Overig', 'Eenmalig', 'TESTLEG12', 'TESTMERK')")->execute([$B]);
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, merk) VALUES (?, 'TEST ander product', 'Overig', 'Handmatig', 'ANDER')")->execute([$ANDER]);

$r = addEenmaligeAanvraag(['ordernummer' => 'TEST-AANVRAAG', 'procedure_type' => '', 'specialist' => '', 'regels' => [['ean' => $A, 'aantal' => 1], ['ean' => $B, 'aantal' => 2]], 'artikelomschrijving' => 'iets extra'], 'test');
check('aanvraag aangemaakt', !empty($r['success']) && !empty($r['aanvraag_id']));
$id = $r['aanvraag_id'];
$a = getEenmaligeAanvraag($id);
check('3 regels (2 uit catalogus + 1 vrije tekst), 4 stuks aangevraagd', count($a['regels']) === 3 && $a['aangevraagd'] === 4 && !$a['compleet']);
check('regel met tijdelijke EAN gemarkeerd', $a['regels'][0]['tijdelijkeEan'] === true && $a['regels'][0]['ref'] === $REF);
check('leeg aanvragen geweigerd', empty(addEenmaligeAanvraag(['ordernummer' => 'TEST-AANVRAAG', 'regels' => []], 'test')['success']));

check('alles als besteld markeren', markeerAanvraagBesteld($id, null, true, 'test')['gewijzigd'] === 3);

$scanB = '01' . $B . '17301231' . '10LOTB1';
$scanA = '01' . $GTIN_A . '17301231' . '10LOTA1' . "\x1D" . '240' . $REF;
$scanAnder = '01' . $ANDER . '10X';
$r = verwerkAanvraagOntvangst($id, "$scanB\n$scanAnder", 'test');
check('scan van product dat niet in de bestelling staat: niets geboekt', empty($r['success']) && str_contains($r['error'], 'staat niet in deze bestelling'));
check('...ook de goede scan niet (alles of niets)', getEenmaligeAanvraag($id)['ontvangen'] === 0);
$r = verwerkAanvraagOntvangst($id, $scanB, 'test');
check('1 leg ontvangen', !empty($r['success']) && $r['aanvraag']['regels'][1]['ontvangen'] === 1 && !$r['aanvraag']['regels'][1]['compleet']);
$r = verwerkAanvraagOntvangst($id, "$scanA\n01{$B}17301231" . "10LOTB2", 'test');
$a = $r['aanvraag'] ?? [];
check('trunk (tijdelijke EAN) ontvangen via catalogusnummer en 2e leg', !empty($r['success']) && $a['regels'][0]['ontvangen'] === 1 && $a['regels'][1]['ontvangen'] === 2);
check('trunk heeft nu de echte barcode, ook in de bestelregel', $a['regels'][0]['ean'] === $GTIN_A && (bool) $pdo->query("SELECT 1 FROM artikelen WHERE ean = '$GTIN_A'")->fetchColumn());
check('regels compleet = status Ontvangen', $a['regels'][0]['status'] === 'Ontvangen' && $a['regels'][1]['status'] === 'Ontvangen' && $a['regels'][2]['status'] === 'Besteld');
check('aanvraag nog niet compleet (vrije-tekstregel open)', $a['compleet'] === false && $a['ontvangen'] === 3 && $a['aangevraagd'] === 4);
$n = (int) $pdo->query("SELECT COALESCE(SUM(hoeveelheid),0) FROM transactielog WHERE ean IN ('$GTIN_A', '$B') AND transactietype = 'Ontvangst'")->fetchColumn();
check('ontvangsten geboekt in de voorraad (3 stuks)', $n === 3);

// Hele order bewerken.
$voor = getEenmaligeAanvraag($id);
$vrijId = $voor['regels'][2]['id']; // vrije-tekstregel, niets ontvangen
$legId = $voor['regels'][1]['id'];  // 2 ontvangen
$r = updateEenmaligeAanvraag($id, ['ordernummer' => 'TEST-AANVRAAG', 'procedure_type' => '', 'specialist' => '', 'besteller' => 'test', 'opmerking' => 'aangepast',
    'regels' => [['id' => $legId, 'aantal' => 1]]], 'test');
check('aantal lager dan ontvangen: geweigerd, niets veranderd', empty($r['success']) && getEenmaligeAanvraag($id)['regels'][1]['aangevraagd'] === 2);
$r = updateEenmaligeAanvraag($id, ['patientnummer' => null, 'procedure_type' => '', 'specialist' => '', 'besteller' => 'test', 'opmerking' => 'aangepast',
    'regels' => [['id' => $legId, 'aantal' => 3], ['id' => $vrijId, 'verwijder' => true]], 'nieuw' => [['ean' => $ANDER, 'aantal' => 2]]], 'test');
$na = $r['aanvraag'] ?? [];
check('bewerken gelukt: leg 3 stuks, vrije regel weg, ander product erbij', !empty($r['success']) && count($na['regels']) === 3 && $na['regels'][1]['aangevraagd'] === 3 && $na['regels'][2]['ref'] === '' && $na['regels'][2]['aangevraagd'] === 2);
check('leg weer "Besteld" (3 gevraagd, 2 binnen); opmerking voor alle regels', $na['regels'][1]['status'] === 'Besteld' && $na['opmerking'] === 'aangepast');
check('regel met ontvangst kan niet weg', empty(updateEenmaligeAanvraag($id, ['patientnummer' => null, 'besteller' => 'test', 'regels' => [['id' => $legId, 'verwijder' => true]]], 'test')['success']));
// v1.1.30: ordernummer i.p.v. patiëntnummer.
$ordernrs = $pdo->query('SELECT DISTINCT ordernummer FROM eenmalige_bestellingen WHERE aanvraag_id = ' . $pdo->quote($id))->fetchAll(PDO::FETCH_COLUMN);
check('alle regels van de aanvraag delen één ordernummer PO-jaar-nnnn (ook de later toegevoegde)', count($ordernrs) === 1 && preg_match('/^PO-\d{4}-\d{4}$/', (string) $ordernrs[0]) && getEenmaligeAanvraag($id)['ordernummer'] === $ordernrs[0]);
check('geen patiëntnummer opgeslagen, ook niet als het wordt meegestuurd', (int) $pdo->query('SELECT COUNT(*) FROM eenmalige_bestellingen WHERE aanvraag_id = ' . $pdo->quote($id) . ' AND patientnummer IS NOT NULL')->fetchColumn() === 0);
updateEenmaligeAanvraag($id, ['patientnummer' => '1234567', 'besteller' => 'test', 'opmerking' => 'aangepast'], 'test');
check('bewerken met een patiëntnummer slaat het niet op', getEenmaligeAanvraag($id)['patientnummer'] === null);
$r2 = addEenmaligeAanvraag(['patientnummer' => '7654321', 'procedure_type' => '', 'specialist' => '', 'regels' => [['ean' => $B, 'aantal' => 1]]], 'test');
$nr1 = (int) substr($ordernrs[0], 8); $nr2 = (int) substr((string) ($r2['ordernummer'] ?? ''), 8);
check('volgende aanvraag krijgt het volgende nummer', !empty($r2['success']) && $nr2 === $nr1 + 1 && getEenmaligeAanvraag($r2['aanvraag_id'])['patientnummer'] === null);
$pdo->prepare("UPDATE eenmalige_bestellingen SET patientnummer = 'OUD-TEST' WHERE aanvraag_id = ?")->execute([$r2['aanvraag_id']]);
check('oud patiëntnummer is nog zichtbaar tot het gewist wordt', getEenmaligeAanvraag($r2['aanvraag_id'])['patientnummer'] === 'OUD-TEST' && aantalOudePatientnummers() >= 1);
$pdo->beginTransaction(); // het wissen raakt alle regels: alleen hier terugdraaien
wisOudePatientnummers('test');
check('wissen: geen patiëntnummers meer, ordernummer blijft', aantalOudePatientnummers() === 0 && getEenmaligeAanvraag($r2['aanvraag_id'])['ordernummer'] === $r2['ordernummer']);
$pdo->rollBack();
$a = getEenmaligeAanvraag($id);

// v1.1.30: behandeldatum en geplande procedures op Home.
check('behandeldatum: datum zonder tijd, met tijd, ongeldig', behandelingOpUitInvoer('2026-12-16') === '2026-12-16 00:00:00'
    && behandelingOpUitInvoer('2026-12-16T09:30') === '2026-12-16 09:30:00' && behandelingOpUitInvoer('2026-02-30') === false
    && behandelingOpUitInvoer('16-12-2026') === false && behandelingOpUitInvoer('') === null);
$morgen = date('Y-m-d', strtotime('+1 day'));
$rb = addEenmaligeAanvraag(['procedure_type' => 'TEST-PROC', 'specialist' => '', 'behandeling_op' => "$morgen 08:15", 'regels' => [['ean' => $B, 'aantal' => 2]]], 'test');
check('aanvraag met behandeldatum', !empty($rb['success']) && getEenmaligeAanvraag($rb['aanvraag_id'])['behandelingOp'] === "$morgen 08:15:00");
check('ongeldige behandeldatum geweigerd', empty(addEenmaligeAanvraag(['behandeling_op' => 'morgen', 'regels' => [['ean' => $B, 'aantal' => 1]]], 'test')['success']));
$gepland = array_values(array_filter(getGeplandeProcedures(), fn($o) => $o['aanvraagId'] === $rb['aanvraag_id']));
check('op Home: morgen, nog bestellen, urgent (niets binnen)', count($gepland) === 1 && $gepland[0]['dagenTot'] === 1 && $gepland[0]['stand'] === 'aangevraagd'
    && $gepland[0]['urgent'] === true && $gepland[0]['gevraagd'] === 2 && $gepland[0]['binnen'] === 0 && $gepland[0]['ordernummer'] === $rb['ordernummer']);
markeerAanvraagBesteld($rb['aanvraag_id'], null, true, 'test');
$g = array_values(array_filter(getGeplandeProcedures(), fn($o) => $o['aanvraagId'] === $rb['aanvraag_id']));
check('na bestellen: stand besteld', ($g[0]['stand'] ?? '') === 'besteld');
$rbId = getEenmaligeAanvraag($rb['aanvraag_id'])['regels'][0]['id'];
updateEenmaligeAanvraag($rb['aanvraag_id'], ['besteller' => 'test', 'behandeling_op' => date('Y-m-d', strtotime('+40 days'))], 'test');
check('datum verschoven naar over 40 dagen: niet meer op Home', !array_filter(getGeplandeProcedures(), fn($o) => $o['aanvraagId'] === $rb['aanvraag_id']));
updateEenmaligeAanvraag($rb['aanvraag_id'], ['besteller' => 'test', 'nieuw' => [['ean' => $ANDER, 'aantal' => 1]]], 'test');
$datums = $pdo->query('SELECT DISTINCT behandeling_op FROM eenmalige_bestellingen WHERE aanvraag_id = ' . $pdo->quote($rb['aanvraag_id']))->fetchAll(PDO::FETCH_COLUMN);
check('zonder datum meegestuurd: ongewijzigd, ook voor een nieuw product', count($datums) === 1 && str_starts_with((string) $datums[0], date('Y-m-d', strtotime('+40 days'))));
$r = updateEenmaligeBestelling($rbId, ['artikelomschrijving' => 'x', 'status' => 'Besteld', 'besteller' => 'test', 'behandeling_op' => ''], 'test');
check('losse regel bewerken: datum leeg geldt voor de hele order', !empty($r['success']) && (int) $pdo->query('SELECT COUNT(*) FROM eenmalige_bestellingen WHERE behandeling_op IS NOT NULL AND aanvraag_id = ' . $pdo->quote($rb['aanvraag_id']))->fetchColumn() === 0);

// Bestaande bestelling met vrije tekst ("Gore") omzetten naar catalogusproducten.
addEenmaligeBestelling(['ordernummer' => 'TEST-AANVRAAG', 'artikelomschrijving' => 'Gore', 'procedure_type' => '', 'specialist' => ''], 'test');
$oudId = (int) $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE ordernummer = 'TEST-AANVRAAG' AND artikelomschrijving = 'Gore'")->fetchColumn();
$r = voegCatalogusRegelsToe($oudId, [['ean' => $B, 'aantal' => 2]], true, 'EVAR Gore', 'test');
check('vrije-tekstregel vervangen door catalogusproduct', !empty($r['success']) && !(bool) $pdo->query("SELECT 1 FROM eenmalige_bestellingen WHERE id = $oudId")->fetchColumn());
$a2 = getEenmaligeAanvraag($r['aanvraag_id']);
check('nieuwe aanvraag met 1 regel, 2 stuks, procedure EVAR Gore', count($a2['regels']) === 1 && $a2['aangevraagd'] === 2 && $a2['procedure'] === 'EVAR Gore');
check('regel met ontvangst kan niet vervangen worden', empty(voegCatalogusRegelsToe($a['regels'][1]['id'], [['ean' => $B, 'aantal' => 1]], true, '', 'test')['success']));
$r = voegCatalogusRegelsToe($a['regels'][2]['id'], [['ean' => $B, 'aantal' => 1]], false, '', 'test');
check('toevoegen aan een bestaande aanvraag (zonder vervangen)', !empty($r['success']) && $r['aanvraag_id'] === $id && count(getEenmaligeAanvraag($id)['regels']) === 4);

$opruimen();
$pdo->exec('DELETE FROM ordernummer_teller'); foreach ($tellerVoor as $j => $n) $pdo->prepare('INSERT INTO ordernummer_teller (jaar, laatste) VALUES (?, ?)')->execute([$j, $n]);
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
