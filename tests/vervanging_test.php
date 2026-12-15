<?php
/**
 * Test van vervanging (v1.1.28): een niet-leverbaar artikel met een
 * vervangend artikel houdt zijn min/max en kast; die worden aangevuld met
 * het vervangende artikel, en de voorraad van het oude artikel telt mee.
 * Ruimt alles weer op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/vervanging_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/artikelen.php';
require_once __DIR__ . '/../includes/voorraad.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$OUD = '09999990000611'; $NIEUW = '09999990000628'; $KETEN = '09999990000635';
$loc = $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'ik'")->fetchColumn();
$kast = (int) $pdo->query("SELECT id FROM kasten WHERE locatie_sleutel = 'ik' ORDER BY id LIMIT 1")->fetchColumn();
$kastNaam = $pdo->query("SELECT naam FROM kasten WHERE id = $kast")->fetchColumn();

function opruimen(): void {
    global $pdo, $OUD, $NIEUW, $KETEN;
    foreach (['transactielog', 'product_plek'] as $t) $pdo->prepare("DELETE FROM $t WHERE ean IN (?, ?, ?)")->execute([$OUD, $NIEUW, $KETEN]);
    $pdo->prepare('UPDATE artikelen SET vervangend_artikel_id = NULL WHERE ean IN (?, ?, ?)')->execute([$OUD, $NIEUW, $KETEN]);
    $pdo->prepare('DELETE FROM artikelen WHERE ean IN (?, ?, ?)')->execute([$OUD, $NIEUW, $KETEN]);
    plekCacheLegen();
}
function rij(string $ean, string $locatie): ?array {
    foreach (voorraadStatus() as $r) if ($r['ean'] === $ean && $r['locatie'] === $locatie) return $r;
    return null;
}
opruimen();

$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST nieuw (vervanger)', 'Toebehoren', 'Handmatig')")->execute([$NIEUW]);
$nieuwId = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, status, vervangend_artikel_id) VALUES (?, 'TEST oud (niet leverbaar)', 'Toebehoren', 'Handmatig', 'Niet leverbaar', ?)")->execute([$OUD, $nieuwId]);
$pdo->prepare("INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (?, 'ik', ?, 1, 0, 6)")->execute([$OUD, $kast]);
$pdo->prepare("INSERT INTO transactielog (tijdstempel, ean, locatie, kast_id, transactietype, hoeveelheid, aangemaakt_door) VALUES (NOW(), ?, ?, ?, 'Ontvangst', 2, 'test')")->execute([$OUD, $loc, $kast]);
plekCacheLegen();

check('vervanger kent zijn voorganger', (vervangingVoorgangers()[$NIEUW] ?? []) === [$OUD]);
$r = rij($NIEUW, $loc);
check('vervanger heeft een rij op de locatie van het oude artikel', $r !== null);
check('max = tekort van het oude artikel (6 - 2 = 4), eigen max 0', $r && $r['max'] === 4 && $r['eigenMax'] === 0 && $r['huidig'] === 0);
check('kast van het oude artikel', $r && $r['kastlocatie'] === $kastNaam);
check('status samen: 2 van 6 = LAAG', $r && $r['voorraadStatus'] === 'LAAG');
check('vervangtVoor noemt het oude artikel', $r && ($r['vervangtVoor'][0]['ean'] ?? '') === $OUD && $r['vervangtVoor'][0]['huidig'] === 2);
check('ontvangst komt in de kast van het oude artikel', plekVasteKastId($NIEUW, $loc) === $kast);
$bij = array_values(array_filter(getBoodschappenData()[$loc] ?? [], fn($i) => $i['ean'] === $NIEUW));
check('oude artikel staat niet op bijvullen of bestellen', !array_filter(getBoodschappenData()[$loc] ?? [], fn($i) => $i['ean'] === $OUD)
    && !array_filter(getBestellersData(), fn($i) => $i['ean'] === $OUD));
check('vervanger wordt besteld: 4 stuks', (bool) array_filter(getBestellersData(), fn($i) => $i['ean'] === $NIEUW && $i['totaalNodig'] === 4));

// v1.1.32: eigen min/max van de vervanger: de hoogste geldt, niet de som.
$pdo->prepare("INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (?, 'ik', ?, 1, 0, 3)")->execute([$NIEUW, $kast]);
plekCacheLegen();
$r = rij($NIEUW, $loc);
check('eigen max 3 < oude max 6: doel 6, min 2 oude voorraad = 4', $r && $r['max'] === 4 && $r['eigenMax'] === 3);

// Zelfde min/max als het oude artikel (zoals NaCl Ecobag -> Baxter): geen verdubbeling.
$pdo->prepare("UPDATE product_plek SET max_aantal = 6 WHERE ean = ? AND locatie_sleutel = 'ik'")->execute([$NIEUW]);
plekCacheLegen();
$r = rij($NIEUW, $loc);
check('eigen max 6 = oude max 6: doel 6, max 4 (niet 10)', $r && $r['max'] === 4 && $r['eigenMax'] === 6);

// Eigen max hoger: die geldt.
$pdo->prepare("UPDATE product_plek SET max_aantal = 8 WHERE ean = ? AND locatie_sleutel = 'ik'")->execute([$NIEUW]);
plekCacheLegen();
$r = rij($NIEUW, $loc);
check('eigen max 8 > oude max 6: doel 8, max 6', $r && $r['max'] === 6);
check('status samen: 2 van 8 = LAAG', $r && $r['voorraadStatus'] === 'LAAG');
$pdo->prepare("UPDATE product_plek SET max_aantal = 3 WHERE ean = ? AND locatie_sleutel = 'ik'")->execute([$NIEUW]);
plekCacheLegen();

// Oude voorraad op: hele plek naar de vervanger.
$pdo->prepare("INSERT INTO transactielog (tijdstempel, ean, locatie, kast_id, transactietype, hoeveelheid, aangemaakt_door) VALUES (NOW(), ?, ?, ?, 'Verbruik', 2, 'test')")->execute([$OUD, $loc, $kast]);
$r = rij($NIEUW, $loc);
check('oude voorraad op: hoogste max = 6', $r && $r['max'] === 6);

// Keten: KETEN is niet leverbaar en vervangen door OUD, die zelf vervangen is door NIEUW.
$oudId = (int) $pdo->query("SELECT id FROM artikelen WHERE ean = '$OUD'")->fetchColumn();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, status, vervangend_artikel_id) VALUES (?, 'TEST keten', 'Toebehoren', 'Handmatig', 'Niet leverbaar', ?)")->execute([$KETEN, $oudId]);
plekCacheLegen();
$v = vervangingVoorgangers()[$NIEUW] ?? [];
sort($v);
check('keten: vervanger vult beide aan', $v === [$OUD, $KETEN] || $v === [$KETEN, $OUD]);
check('niet-actief tussenartikel is zelf geen vervanger', !isset(vervangingVoorgangers()[$OUD]));

// Vervanger weer Actief-status weg: geen vervanging meer.
$pdo->prepare("UPDATE artikelen SET status = 'Actief' WHERE ean = ?")->execute([$OUD]);
plekCacheLegen();
check('oude artikel weer actief: geen vervanging meer', !in_array($OUD, vervangingVoorgangers()[$NIEUW] ?? [], true));

opruimen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
