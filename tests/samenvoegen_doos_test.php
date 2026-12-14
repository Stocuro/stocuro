<?php
/**
 * Test van "als doos koppelen" bij samenvoegen (v1.1.27): een tijdelijk
 * product dat eigenlijk de doos van een bestaand product is, wordt de
 * doos-EAN van dat product; de boekingen worden omgerekend naar stuks.
 * Ruimt alles weer op (ook de back-up die vooraf gemaakt wordt).
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/samenvoegen_doos_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/samenvoegen.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$B = '09999990000550'; $D = '09999990000567'; $ANDER = '09999990000574'; $ANDERDOOS = '09999990000581';
$locNaam = $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'ik'")->fetchColumn();
$backups = [];

function opruimen(): void {
    global $pdo, $B, $D, $ANDER;
    foreach (['transactielog', 'product_plek', 'orders'] as $t) $pdo->prepare("DELETE FROM $t WHERE ean IN (?, ?, ?)")->execute([$B, $D, $ANDER]);
    $pdo->prepare('DELETE FROM artikel_alternatieve_codes WHERE ean IN (?, ?) OR code = ?')->execute([$B, $D, $B]);
    $pdo->prepare('DELETE FROM onbekende_scans WHERE ean = ?')->execute([$B]);
    $pdo->prepare('DELETE FROM artikelen WHERE ean IN (?, ?, ?)')->execute([$B, $D, $ANDER]);
}
opruimen();
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype) VALUES (?, 'TEST gescande doos (onbekend)', 'Toebehoren', 'Handmatig')")->execute([$B]);
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, prijs) VALUES (?, 'TEST doel per stuk', 'Toebehoren', 'Handmatig', 4.00)")->execute([$D]);
$tl = $pdo->prepare("INSERT INTO transactielog (tijdstempel, ean, lot, vervaldatum, locatie, transactietype, hoeveelheid, prijs_op_moment, aangemaakt_door) VALUES (NOW(), ?, 'LOT-DOOS', '2030-01-01', ?, ?, ?, ?, 'test')");
$tl->execute([$B, $locNaam, 'Ontvangst', 2, 50.00]);  // 2 dozen ontvangen, prijs per doos
$tl->execute([$B, $locNaam, 'Verbruik', 1, 50.00]);   // 1 doos verbruikt
$tl->execute([$D, $locNaam, 'Ontvangst', 3, 4.00]);   // 3 losse stuks op het doel
$pdo->prepare("UPDATE transactielog SET lot = 'LOT-STUK' WHERE ean = ?")->execute([$D]);
$pdo->prepare("INSERT INTO orders (tijdstempel, ean, hoeveelheid_besteld, hoeveelheid_ontvangen) VALUES (NOW(), ?, 2, 2)")->execute([$B]);
$pdo->prepare("INSERT INTO onbekende_scans (ean, omschrijving, status) VALUES (?, 'test', 'open')")->execute([$B]);

// Foute invoer.
check('minder dan 2 stuks per doos geweigerd', !empty(samenvoegVoorbeeld($B, $D, 1)['error']));
$pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, doos_ean, eenheden_per_doos) VALUES (?, 'TEST ander', 'Toebehoren', 'Handmatig', ?, 5)")->execute([$ANDER, $B]);
check('EAN die al doos-EAN van een ander product is geweigerd', str_contains((string) (samenvoegVoorbeeld($B, $D, 12)['error'] ?? ''), 'TEST ander'));
$pdo->prepare('UPDATE artikelen SET doos_ean = NULL, eenheden_per_doos = NULL WHERE ean = ?')->execute([$ANDER]);
$pdo->prepare('UPDATE artikelen SET doos_ean = ? WHERE ean = ?')->execute([$ANDERDOOS, $D]);
check('doel met een andere doos-EAN geweigerd', !empty(samenvoegVoorbeeld($B, $D, 12)['error']));
$pdo->prepare('UPDATE artikelen SET doos_ean = NULL, eenheden_per_doos = 10 WHERE ean = ?')->execute([$D]);

// Voorbeeld.
$v = samenvoegVoorbeeld($B, $D, 12);
check('voorbeeld zonder fout', !isset($v['error']));
check('voorbeeld: als doos, 2 boekingen, voorraad 1 doos = 12 stuks', ($v['alsDoos']['boekingen'] ?? null) === 2 && ($v['alsDoos']['voorraadDozen'] ?? null) === 1 && ($v['alsDoos']['voorraadStuks'] ?? null) === 12);
check('voorbeeld: voorraad van de bron in stuks', ($v['voorraad'][0]['huidig'] ?? null) === 12);
check('voorbeeld: waarschuwt dat 10 stuks per doos 12 wordt', (bool) array_filter($v['waarschuwingen'], fn($w) => str_contains($w, '10 stuks per doos')));
check('voorbeeld: geen alternatieve barcode', empty($v['neemtBarcodeOver']));
check('gewoon voorbeeld zonder doos blijft werken', !isset(samenvoegVoorbeeld($B, $D)['error']) && samenvoegVoorbeeld($B, $D)['alsDoos'] === null);

// Uitvoeren.
$r = voegArtikelSamen($B, $D, 'test', 12);
if (!empty($r['backup'])) $backups[] = $r['backup'];
check('samenvoegen als doos gelukt', !empty($r['success']));
$doel = samenvoegArtikel($D);
check('EAN is nu de doos-EAN van het doel, 12 per doos', $doel['doos_ean'] === $B && (int) $doel['eenheden_per_doos'] === 12);
check('geen alternatieve barcode aangemaakt', (int) $pdo->query("SELECT COUNT(*) FROM artikel_alternatieve_codes WHERE code = '$B'")->fetchColumn() === 0);
$scan = lookupArtikelen($B);
check('scan van de doos boekt 12 stuks op het doel', ($scan['ean'] ?? null) === $D && ($scan['hoeveelheid'] ?? null) === 12);
$st = $pdo->prepare("SELECT transactietype, hoeveelheid, prijs_op_moment FROM transactielog WHERE ean = ? AND lot = 'LOT-DOOS' ORDER BY id"); $st->execute([$D]);
$rijen = $st->fetchAll();
check('boekingen omgerekend: 24 ontvangen en 12 verbruikt', count($rijen) === 2 && (int) $rijen[0]['hoeveelheid'] === 24 && (int) $rijen[1]['hoeveelheid'] === 12);
check('prijs per stuk omgerekend (50 / 12 = 4.17)', (float) $rijen[0]['prijs_op_moment'] === 4.17);
$voorraadDoel = array_sum(array_map(fn($r) => (int) $r['huidig'], array_filter(voorraadStatus(), fn($r) => (string) $r['ean'] === $D)));
check('voorraad doel: 3 + 24 - 12 = 15 stuks', $voorraadDoel === 15);
$o = $pdo->prepare('SELECT hoeveelheid_besteld, hoeveelheid_ontvangen FROM orders WHERE ean = ?'); $o->execute([$D]);
$ord = $o->fetch();
check('bestelling omgerekend naar 24 stuks', $ord && (int) $ord['hoeveelheid_besteld'] === 24 && (int) $ord['hoeveelheid_ontvangen'] === 24);
check('bronproduct is weg', samenvoegArtikel($B) === null);
$o = $pdo->prepare('SELECT status FROM onbekende_scans WHERE ean = ?'); $o->execute([$B]);
check('melding in Onbekende producten is afgerond', $o->fetchColumn() === 'verwerkt');

// Opruimen: testdata, back-ups en auditregels.
foreach ($backups as $bk) if ($pad = backupPad($bk)) unlink($pad);
$pdo->prepare("DELETE FROM audit_log WHERE gebruiker_naam = 'test' AND actie IN ('artikel_samengevoegd', 'backup_gemaakt')")->execute();
opruimen();
plekCacheLegen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
