<?php
/**
 * Test van "onbekend product verwijderen met alle scangegevens" (v1.1.10).
 * Maakt een tijdelijk onbekend product met boekingen, plek, controle en
 * melding, verwijdert het en controleert dat alles weg is (ook de back-up
 * vooraf wordt weer opgeruimd).
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/onbekend_verwijderen_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/onbekend_verwijderen.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$E = '09999990000048';
$loc = $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'berging'")->fetchColumn();
function tel(string $tabel): int { global $pdo, $E; $s = $pdo->prepare("SELECT COUNT(*) FROM $tabel WHERE ean = ?"); $s->execute([$E]); return (int) $s->fetchColumn(); }
function opruimen(): void { global $pdo, $E; foreach (array_keys(ONBEKEND_VERWIJDER_TABELLEN) as $t) $pdo->prepare("DELETE FROM $t WHERE ean = ?")->execute([$E]); $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$E]); }
opruimen();

$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST verkeerd label', 'Overig', 'Handmatig')")->execute([$E]);
$tl = $pdo->prepare("INSERT INTO transactielog (tijdstempel, ean, lot, locatie, transactietype, hoeveelheid, aangemaakt_door) VALUES (NOW(), ?, 'L1', ?, ?, ?, 'test')");
$tl->execute([$E, $loc, 'Ontvangst', 5]);
$tl->execute([$E, $loc, 'Verbruik', 1]);
$tid = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO transactielog_wijzigingen (transactielog_id, actie, gebruiker_naam, oude_waarden, nieuwe_waarden) VALUES (?, 'bewerkt', 'test', '{}', '{}')")->execute([$tid]);
$pdo->prepare("INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (?, 'berging', NULL, 1, 1, 3)")->execute([$E]);
$pdo->prepare("INSERT INTO controle_log (ean, locatie, tijdstempel, gebruiker_naam, bron) VALUES (?, ?, NOW(), 'test', 'scan')")->execute([$E, $loc]);
$pdo->prepare("INSERT INTO onbekende_scans (ean, omschrijving, status) VALUES (?, 'verkeerd label', 'open'), (?, 'verkeerd label', 'open')")->execute([$E, $E]);

$v = onbekendVerwijderVoorbeeld($E);
check('voorbeeld zonder fout', !isset($v['error']));
check('voorbeeld: 2 boekingen, 2 meldingen', in_array(['tabel' => 'transactielog', 'label' => 'boekingen', 'aantal' => 2], $v['tellingen'], true)
    && in_array(['tabel' => 'onbekende_scans', 'label' => 'meldingen in Onbekende producten', 'aantal' => 2], $v['tellingen'], true));
check('voorbeeld: voorraad 4 verdwijnt', ($v['voorraad'][0]['huidig'] ?? null) === 4);
$gewoon = $pdo->query("SELECT ean FROM artikelen WHERE ean NOT IN (SELECT ean FROM onbekende_scans) LIMIT 1")->fetchColumn();
check('gewoon product wordt geweigerd', isset(onbekendVerwijderVoorbeeld((string) $gewoon)['error']));
check('gewoon product verwijderen wordt geweigerd', empty(verwijderOnbekendProduct((string) $gewoon, 'test')['success']));

$r = verwijderOnbekendProduct($E, 'test');
check('verwijderen gelukt', !empty($r['success']));
$s = $pdo->prepare('SELECT COUNT(*) FROM artikelen WHERE ean = ?'); $s->execute([$E]);
check('product is weg', (int) $s->fetchColumn() === 0);
check('boekingen weg', tel('transactielog') === 0);
check('plek weg', tel('product_plek') === 0);
check('controle weg', tel('controle_log') === 0);
check('meldingen weg', tel('onbekende_scans') === 0);
$s = $pdo->prepare('SELECT COUNT(*) FROM transactielog_wijzigingen WHERE transactielog_id = ?'); $s->execute([$tid]);
check('wijzigingshistorie van de boekingen weg', (int) $s->fetchColumn() === 0);
check('back-up vooraf gemaakt', !empty($r['backup']) && backupPad($r['backup']) !== null);

if (!empty($r['backup']) && ($pad = backupPad($r['backup']))) unlink($pad);
$pdo->prepare("DELETE FROM audit_log WHERE gebruiker_naam = 'test' AND actie IN ('onbekend_product_verwijderd', 'backup_gemaakt')")->execute();
opruimen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
