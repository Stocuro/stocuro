<?php
/**
 * Test van producten samenvoegen (v1.1.10): maakt twee testproducten met
 * boekingen, plekken en een alternatieve code, voegt ze samen, controleert
 * het resultaat en ruimt alles weer op (ook de back-up die vooraf gemaakt wordt).
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/samenvoegen_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/samenvoegen.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$B = '09999990000017'; $D = '09999990000024'; $ALT = 'TEST-ALT-SAMENVOEG';
$locNaam = $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'ik'")->fetchColumn();
$kast1 = 18; $kast2 = 19;

function opruimen(): void {
    global $pdo, $B, $D, $ALT;
    foreach (['transactielog', 'product_plek', 'orders', 'controle_log'] as $t) $pdo->prepare("DELETE FROM $t WHERE ean IN (?, ?)")->execute([$B, $D]);
    $pdo->prepare('DELETE FROM artikel_alternatieve_codes WHERE ean IN (?, ?) OR code IN (?, ?)')->execute([$B, $D, $B, $ALT]);
    $pdo->prepare("DELETE FROM onbekende_scans WHERE ean = ?")->execute([$B]);
    $pdo->prepare('DELETE FROM artikelen WHERE ean IN (?, ?)')->execute([$B, $D]);
}
// Restanten van een afgebroken vorige run (back-up + audit).
foreach (lijstBackups() as $bk) { if ($bk['soort'] === 'handmatig' && $bk['datum'] > date('Y-m-d H:i:s', time() - 3600)) { $a = $pdo->prepare("SELECT COUNT(*) FROM audit_log WHERE gebruiker_naam = 'test' AND entiteit_id = ?"); $a->execute([$bk['naam']]); if ($a->fetchColumn()) unlink(backupPad($bk['naam'])); } }
$pdo->prepare("DELETE FROM audit_log WHERE gebruiker_naam = 'test' AND actie IN ('artikel_samengevoegd', 'backup_gemaakt')")->execute();
opruimen();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, doos_ean, eenheden_per_doos, artikelref) VALUES (?, 'TEST bron (onbekend)', 'Toebehoren', 'Handmatig', '09999990000031', 10, 'REF-BRON')")->execute([$B]);
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, artikelref) VALUES (?, 'TEST doel', 'Toebehoren', 'Handmatig', 'REF-DOEL')")->execute([$D]);
$tl = $pdo->prepare("INSERT INTO transactielog (tijdstempel, ean, lot, vervaldatum, locatie, kast_id, transactietype, hoeveelheid, aangemaakt_door) VALUES (NOW(), ?, ?, '2030-01-01', ?, ?, 'Ontvangst', ?, 'test')");
$tl->execute([$B, 'LOT-B', $locNaam, $kast1, 3]);
$tl->execute([$D, 'LOT-D', $locNaam, $kast1, 2]);
$pp = $pdo->prepare('INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (?, ?, ?, 1, ?, ?)');
$pp->execute([$B, 'ik', $kast1, 1, 4]);   // botst met doel -> vervalt
$pp->execute([$B, 'berging', null, 0, 0]); // geen botsing -> mee
$pp->execute([$D, 'ik', $kast1, 2, 5]);
$pdo->prepare('INSERT INTO artikel_alternatieve_codes (ean, code) VALUES (?, ?)')->execute([$B, $ALT]);
$pdo->prepare("INSERT INTO onbekende_scans (ean, omschrijving, status) VALUES (?, 'test', 'open')")->execute([$B]);
plekCacheLegen();

$v = samenvoegVoorbeeld($B, $D);
check('voorbeeld zonder fout', !isset($v['error']));
check('voorbeeld telt 1 boeking', in_array(['tabel' => 'transactielog', 'label' => 'boekingen', 'aantal' => 1], $v['tellingen'], true));
check('voorbeeld: 1 plek mee, 1 vervalt', count($v['plekken']['mee']) === 1 && count($v['plekken']['vervalt']) === 1);
$veld = array_column($v['velden'], 'actie', 'veld');
check('voorbeeld: doos-EAN gaat mee, artikelnummer vervalt', ($veld['doos_ean'] ?? '') === 'mee' && ($veld['artikelref'] ?? '') === 'vervalt');
check('zelfde product weigeren', isset(samenvoegVoorbeeld($D, $D)['error']));

$r = voegArtikelSamen($B, $D, 'test');
check('samenvoegen gelukt', !empty($r['success']));
check('bronproduct is weg', samenvoegArtikel($B) === null);
$n = $pdo->prepare('SELECT COALESCE(SUM(hoeveelheid),0) FROM transactielog WHERE ean = ?'); $n->execute([$D]);
check('boekingen staan op het doel (3 + 2 = 5 stuks)', (int) $n->fetchColumn() === 5);
$n->execute([$B]);
check('geen boekingen meer op de oude EAN', (int) $n->fetchColumn() === 0);
check('oude EAN is nu alternatieve barcode van het doel', (lookupArtikelen($B)['ean'] ?? null) === $D);
check('alternatieve code van de bron is mee', (lookupArtikelen($ALT)['ean'] ?? null) === $D);
$p = $pdo->prepare('SELECT locatie_sleutel, kast_id, min_aantal, max_aantal FROM product_plek WHERE ean = ? ORDER BY locatie_sleutel'); $p->execute([$D]);
$plekken = $p->fetchAll();
check('doel houdt zijn eigen plek in de kast (min 2 / max 5)', (int) $plekken[1]['min_aantal'] === 2 && (int) $plekken[1]['max_aantal'] === 5 && $plekken[1]['locatie_sleutel'] === 'ik');
check('plek in de berging is meegekomen', $plekken[0]['locatie_sleutel'] === 'berging' && count($plekken) === 2);
$doel = samenvoegArtikel($D);
check('doos-EAN en stuks per doos zijn meegekomen', $doel['doos_ean'] === '09999990000031' && (int) $doel['eenheden_per_doos'] === 10);
check('artikelnummer van het doel is gebleven', $doel['artikelref'] === 'REF-DOEL');
$o = $pdo->prepare("SELECT status FROM onbekende_scans WHERE ean = ?"); $o->execute([$B]);
check('melding in Onbekende producten is afgerond', $o->fetchColumn() === 'verwerkt');
check('back-up vooraf gemaakt', !empty($r['backup']) && backupPad($r['backup']) !== null);

// v1.1.21: samenvoegen met een product dat nog een tijdelijke EAN heeft
// (aangemaakt op catalogusnummer): het doel neemt de echte barcode over.
$B2 = '09999990000446'; $TIJD = 'TIJDTESTSV0001'; // 14 tekens, zoals elke EAN
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST gescand', 'Overig', 'Eenmalig')")->execute([$B2]);
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, artikelref, categorie, besteltype) VALUES (?, 'TEST op catalogusnummer', 'TESTSV01', 'Overig', 'Handmatig')")->execute([$TIJD]);
require_once __DIR__ . '/../includes/transacties.php';
insertTransactieRegel(date('Y-m-d H:i:s'), $B2, 'LOTSV', null, $locNaam, 'Ontvangst', 1, 0, null, null, 'test', '', 'TEST gescand', 'test', nieuweBatchId());
$v = samenvoegVoorbeeld($B2, $TIJD);
check('voorbeeld meldt: doel neemt de barcode over', !empty($v['neemtBarcodeOver']));
$r2 = voegArtikelSamen($B2, $TIJD, 'test');
$na = samenvoegArtikel($B2);
check('doel heeft nu de echte barcode (en zijn eigen naam en catalogusnummer)', !empty($r2['success']) && $na && $na['productnaam'] === 'TEST op catalogusnummer' && $na['artikelref'] === 'TESTSV01');
check('tijdelijke EAN bestaat niet meer, geen alternatieve code aangemaakt', samenvoegArtikel($TIJD) === null
    && (int) $pdo->query("SELECT COUNT(*) FROM artikel_alternatieve_codes WHERE code = '$B2' OR ean = '$TIJD'")->fetchColumn() === 0);
check('boeking staat op het product', (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$B2'")->fetchColumn() === 1);
if (!empty($r2['backup']) && ($pad = backupPad($r2['backup']))) unlink($pad);
foreach ([$B2, $TIJD] as $e) { $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$e]); $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]); }

// Opruimen: testdata, de back-up en de auditregel.
if (!empty($r['backup']) && ($pad = backupPad($r['backup']))) unlink($pad);
$pdo->prepare("DELETE FROM audit_log WHERE gebruiker_naam = 'test' AND (actie IN ('artikel_samengevoegd', 'backup_gemaakt'))")->execute();
opruimen();
plekCacheLegen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
