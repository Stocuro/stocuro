<?php
/**
 * Test (v1.1.21): onbekende barcodes bij het ontvangen van een
 * patiëntgebonden bestelling gaan zoals bij Ontvangst: eerst een
 * omschrijving, dan een nieuw product (besteltype Eenmalig) dat meteen
 * ontvangen wordt en op "Onbekende producten" staat met een product (dus
 * ook te koppelen). Geweigerd = ook geen nieuw product.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/patientorder_onbekend_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/patientorder_ontvangst.php';
require_once __DIR__ . '/../includes/onbekende_scans.php';
require_once __DIR__ . '/../includes/artikelen.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$A = '09999990000408'; $U1 = '09999990000415'; $U2 = '09999990000422'; $U3 = '09999990000439';
$kar = (string) $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'kar'")->fetchColumn() ?: (string) $pdo->query('SELECT naam FROM locaties LIMIT 1')->fetchColumn();
$opruimen = function () use ($pdo, $A, $U1, $U2, $U3) {
    $ids = $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE besteller = 'test'")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) { $in = implode(',', array_map('intval', $ids)); $pdo->exec("DELETE FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id IN ($in)"); $pdo->exec("DELETE FROM eenmalige_bestellingen WHERE id IN ($in)"); }
    foreach ([$A, $U1, $U2, $U3] as $e) {
        foreach (['transactielog', 'product_plek', 'onbekende_scans', 'artikelen'] as $t) $pdo->prepare("DELETE FROM $t WHERE ean = ?")->execute([$e]);
    }
    $pdo->exec("DELETE FROM audit_log WHERE gebruiker_naam = 'test'");
};
$tellerVoor = $pdo->query('SELECT jaar, laatste FROM ordernummer_teller')->fetchAll(PDO::FETCH_KEY_PAIR); // v1.1.30: na afloop terugzetten
$opruimen();
try {
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST Body', 'Overig', 'Eenmalig')")->execute([$A]);
    $scan = fn($e, $lot) => '01' . $e . '17301231' . '10' . $lot;
    $artikel = function (string $e) use ($pdo) { $st = $pdo->prepare('SELECT productnaam, besteltype FROM artikelen WHERE ean = ?'); $st->execute([$e]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };

    // 1. Vrije-tekstbestelling ("Gore"), nieuw product gescand.
    addEenmaligeBestelling(['ordernummer' => 'TEST-ONB-1', 'artikelomschrijving' => 'Gore', 'procedure_type' => 'EVAR', 'specialist' => '', 'hoeveelheid' => 1], 'test');
    $los = (int) $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE ordernummer = 'TEST-ONB-1'")->fetchColumn();
    $s1 = $scan($U1, 'S1'); $s2 = $scan($U1, 'S2');
    $r = verwerkPatientorderOntvangst('los-' . $los, "$s1\n$s2", $kar, 'test');
    check('onbekend zonder omschrijving: vraagt om omschrijving', !empty($r['onbekend']) && count($r['onbekendeRegels']) === 2);
    check('...en maakt nog niets aan', $artikel($U1) === null);
    $r = verwerkPatientorderOntvangst('los-' . $los, "$s1\n$s2", $kar, 'test', [$s1 => 'TEST Iliac Branch 23x10', $s2 => 'TEST Iliac Branch 23x10']);
    check('met omschrijving: ontvangen', !empty($r['success']) && ($r['verwerkt'] ?? 0) === 2);
    $a = $artikel($U1);
    check('nieuw product met de omschrijving als naam, besteltype Eenmalig', $a && $a['productnaam'] === 'TEST Iliac Branch 23x10' && $a['besteltype'] === 'Eenmalig');
    $voorraad = (int) $pdo->query("SELECT COALESCE(SUM(hoeveelheid), 0) FROM transactielog WHERE ean = '$U1' AND transactietype = 'Ontvangst' AND locatie = " . $pdo->quote($kar))->fetchColumn();
    check('ontvangst geboekt op de gekozen locatie (2 stuks)', $voorraad === 2);
    $items = $pdo->query("SELECT COUNT(*) FROM eenmalige_bestelling_items WHERE ean = '$U1' AND onbekend = 0 AND ontvangst_verwerkt = 1")->fetchColumn();
    check('items op de order als ontvangen, niet als onbekend', (int) $items === 2);
    $melding = array_values(array_filter(getOpenOnbekendeScans(), fn($g) => $g['ean'] === $U1));
    check('staat op Onbekende producten, mét product (dus te koppelen)', $melding && $melding[0]['heeftArtikel'] && $melding[0]['patientgebonden']);

    // 2. Order met één vast product: nieuw product hoort er niet bij -> geweigerd, geen product.
    addEenmaligeBestelling(['ordernummer' => 'TEST-ONB-2', 'artikelomschrijving' => 'TEST Body', 'ean' => $A, 'procedure_type' => '', 'specialist' => '', 'hoeveelheid' => 1], 'test');
    $los2 = (int) $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE ordernummer = 'TEST-ONB-2'")->fetchColumn();
    $s3 = $scan($U2, 'S3');
    $r = verwerkPatientorderOntvangst('los-' . $los2, $s3, $kar, 'test', [$s3 => 'TEST nieuw']);
    check('product hoort niet bij de order: geweigerd', empty($r['success']) && empty($r['onbekend']));
    check('...en het nieuwe product is niet blijven staan', $artikel($U2) === null && (int) $pdo->query("SELECT COUNT(*) FROM onbekende_scans WHERE ean = '$U2'")->fetchColumn() === 0);

    // 3. Aanvraag met een product én een vrije-tekstregel: nieuw product gaat naar de vrije regel.
    $r = addEenmaligeAanvraag(['ordernummer' => 'TEST-ONB-3', 'procedure_type' => '', 'specialist' => '', 'artikelomschrijving' => 'Gore extra', 'regels' => [['ean' => $A, 'aantal' => 1]]], 'test');
    $k = $r['aanvraag_id'];
    $r = verwerkPatientorderOntvangst($k, $scan($A, 'S4') . "\n" . $s3, $kar, 'test', [$s3 => 'TEST nieuw']);
    check('aanvraag: bekend + nieuw product ontvangen', !empty($r['success']) && ($r['verwerkt'] ?? 0) === 2);
    check('...nieuw product op de vrije-tekstregel', (int) $pdo->query("SELECT COUNT(*) FROM eenmalige_bestelling_items i JOIN eenmalige_bestellingen e ON e.id = i.eenmalige_bestelling_id WHERE e.aanvraag_id = " . $pdo->quote($k) . " AND i.ean = '$U2' AND i.onbekend = 0")->fetchColumn() === 1);

    // 4. Oudere melding zonder product: product maken vóór koppelen.
    $pdo->prepare("INSERT INTO onbekende_scans (ean, gs1_raw, omschrijving, locatie, transactietype, gebruiker_naam) VALUES (?, ?, 'TEST oude melding', NULL, 'Patiëntgebonden bestelling', 'test')")->execute([$U3, $scan($U3, 'S5')]);
    $r = maakProductVoorOnbekendeScan($U3, 'test');
    $a = $artikel($U3);
    check('melding zonder product: product aangemaakt (naam uit scan, Eenmalig)', !empty($r['success']) && $a && $a['productnaam'] === 'TEST oude melding' && $a['besteltype'] === 'Eenmalig');
    check('...melding blijft open tot het koppelen', (int) $pdo->query("SELECT COUNT(*) FROM onbekende_scans WHERE ean = '$U3' AND status = 'open'")->fetchColumn() === 1);

    // 5. Oude situatie: onbekend item bleef op de oorspronkelijke regel. Na het
    //    aanmaken van het product moet die regel alsnog per product splitsen.
    addEenmaligeBestelling(['ordernummer' => 'TEST-ONB-5', 'artikelomschrijving' => 'Gore oud', 'procedure_type' => '', 'specialist' => '', 'hoeveelheid' => 1], 'test');
    $los5 = (int) $pdo->query("SELECT id FROM eenmalige_bestellingen WHERE ordernummer = 'TEST-ONB-5'")->fetchColumn();
    $ins = $pdo->prepare('INSERT INTO eenmalige_bestelling_items (eenmalige_bestelling_id, ean, productnaam, onbekend, ontvangst_verwerkt, gs1_raw) VALUES (?, ?, ?, ?, ?, ?)');
    $ins->execute([$los5, $A, 'TEST Body', 0, 1, $scan($A, 'S6')]);
    $ins->execute([$los5, $U2, null, 1, 0, $scan($U2, 'S7')]);
    $ins->execute([$los5, $U2, null, 1, 0, $scan($U2, 'S8')]);
    herbereekenEenmaligeBestellingRollup($los5);
    addArtikel(['productnaam' => 'TEST later aangemaakt', 'ean' => $U2], 'test');
    verwerkAchterstalligeEenmaligeBestellingOntvangsten($U2, 'test');
    $regels = $pdo->query("SELECT e.ean, e.hoeveelheid FROM eenmalige_bestellingen e WHERE e.ordernummer = 'TEST-ONB-5' ORDER BY e.id")->fetchAll(PDO::FETCH_KEY_PAIR);
    check('na aanmaken: regel opgesplitst (1× bekend, 2× nieuw) i.p.v. 3× hetzelfde', count($regels) === 2 && (int) ($regels[$A] ?? 0) === 1 && (int) ($regels[$U2] ?? 0) === 2);
} finally {
    $opruimen();
    $pdo->exec('DELETE FROM ordernummer_teller'); foreach ($tellerVoor as $j => $n) $pdo->prepare('INSERT INTO ordernummer_teller (jaar, laatste) VALUES (?, ?)')->execute([$j, $n]);
}
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
