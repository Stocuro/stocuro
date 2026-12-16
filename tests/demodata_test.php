<?php
/**
 * Test (v1.1.20): demodata. Zonder database: reproduceerbaar, voorraad nooit
 * negatief, geldige EAN's, raakt nooit gebruikers/groepen/licenties/
 * instellingen. Met database (alleen lezen): weigert te laden zolang er
 * echte producten of boekingen staan.
 * Draaien: php tests/demodata_test.php
 */
declare(strict_types=1);
ini_set('memory_limit', '1G'); // een jaar demodata als SQL-tekst, twee keer voor de seed-vergelijking
require_once __DIR__ . '/../includes/demodata.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }

$sqls = []; $rijen = [];
$st = genereerDemodata(function (string $q) use (&$sqls) { $sqls[] = $q; }, ['dagen' => 365, 'seed' => 7, 'tot' => '2026-12-11', 'opRij' => function (string $t, array $r) use (&$rijen) { $rijen[$t][] = $r; }]);
// Het tijdstip van laden (marker, auditlog) mag verschillen.
$zonderTijd = fn(array $l) => md5(implode("\n", array_filter($l, fn($q) => !str_contains($q, 'geladen op') && !str_contains($q, 'audit_log'))));
$hash1 = $zonderTijd($sqls);
$sqls2 = [];
genereerDemodata(function (string $q) use (&$sqls2) { $sqls2[] = $q; }, ['dagen' => 365, 'seed' => 7, 'tot' => '2026-12-11']);
check('zelfde seed en datum geeft exact dezelfde demodata', $hash1 === $zonderTijd($sqls2));

$verboden = ['users', 'groepen', 'gebruiker_groepen', 'groep_schermen', 'license_activations', 'schema_migrations', 'login_pogingen'];
$raakt = [];
foreach ($sqls as $q) foreach ($verboden as $t) if (preg_match('/^(INSERT INTO|DELETE FROM|UPDATE|TRUNCATE)\s+`?' . $t . '`?\b/i', $q)) $raakt[] = $t;
check('raakt gebruikers, groepen, licenties en migraties nooit aan', $raakt === []);
$appInst = array_filter($sqls, fn($q) => stripos($q, 'app_instellingen') !== false);
check('app_instellingen: alleen de demodata-marker', $appInst && !array_filter($appInst, fn($q) => !str_contains($q, DEMODATA_MARKER)));
check('marker eerst gezet, daarna pas leeggemaakt', (int) array_key_first(array_filter($sqls, fn($q) => str_contains($q, DEMODATA_MARKER))) < (int) array_key_first(array_filter($sqls, fn($q) => str_starts_with($q, 'DELETE FROM'))));

// Voorraad per locatie/kast/lot nooit negatief, in volgorde van boeken.
$saldo = []; $negatief = 0;
foreach ($rijen['transactielog'] as $r) {
    $k = $r['ean'] . '|' . $r['locatie'] . '|' . $r['kast_id'] . '|' . $r['lot'] . '|' . $r['vervaldatum'];
    $teken = in_array($r['transactietype'], TRANSACTIETYPES_INKOMEND, true) ? 1 : (in_array($r['transactietype'], TRANSACTIETYPES_UITGAAND, true) ? -1 : 0);
    $saldo[$k] = ($saldo[$k] ?? 0) + $teken * $r['hoeveelheid'];
    if ($saldo[$k] < 0) $negatief++;
}
check('voorraad wordt nergens negatief (' . count($rijen['transactielog']) . ' boekingen)', $negatief === 0);
check('ruim 40.000 boekingen in één jaar', count($rijen['transactielog']) > 40000);

$geldig = fn(string $g) => strlen($g) === 14 && demoGtin(substr($g, 0, 13)) === $g;
$eans = array_column($rijen['artikelen'], 'ean');
check('alle EAN\'s en doos-EAN\'s hebben een geldig controlecijfer', !array_filter($eans, fn($e) => !$geldig($e)) && !array_filter(array_filter(array_column($rijen['artikelen'], 'doos_ean')), fn($e) => !$geldig($e)));
check('EAN\'s in de GS1-reeks voor intern gebruik (02...)', !array_filter($eans, fn($e) => !str_starts_with($e, '029')));
check('EAN\'s uniek', count($eans) === count(array_unique($eans)));
check('ongeveer 450 producten', count($eans) >= 440 && count($eans) <= 470);
check('patiëntgebonden bestellingen met ordernummer, zonder patiëntnummer', $rijen['eenmalige_bestellingen'] && !array_filter($rijen['eenmalige_bestellingen'], fn($r) => !preg_match('/^PO-\d{4}-\d{4}$/', $r['ordernummer']) || isset($r['patientnummer'])));
check('producenten met fictief domein (.example)', !array_filter($rijen['producenten'], fn($r) => !str_ends_with($r['email'], '.example')));
$plekKast = array_filter($rijen['product_plek'], fn($r) => $r['locatie_sleutel'] !== 'kar');
check('elke plek (behalve de kar) in een kast', !array_filter($plekKast, fn($r) => $r['kast_id'] === null));
check('min kleiner dan max', !array_filter($rijen['product_plek'], fn($r) => $r['min_aantal'] >= $r['max_aantal']));
check('laatste boeking niet na de einddatum', max(array_column($rijen['transactielog'], 'tijdstempel')) < '2026-12-12');

// Met database, alleen lezen: weigert bij echte gegevens.
try {
    $pdo = db();
    $heeftData = (int) $pdo->query('SELECT COUNT(*) FROM artikelen')->fetchColumn() > 0;
    $marker = $pdo->query("SELECT COUNT(*) FROM app_instellingen WHERE sleutel = '" . DEMODATA_MARKER . "'")->fetchColumn() > 0;
    $mag = demodataMagLaden($pdo);
    if ($heeftData && !$marker) {
        check('weigert te laden in een database met echte producten', $mag['mag'] === false);
        $r = laadDemodata($pdo, ['dagen' => 60]);
        check('laadDemodata weigert ook zelf', $r['success'] === false && (int) $pdo->query('SELECT COUNT(*) FROM artikelen')->fetchColumn() > 0);
    } else {
        echo "  (database leeg of al demodata: weigertest overgeslagen)\n";
    }
} catch (Throwable $e) {
    echo "  (geen database: weigertest overgeslagen)\n";
}

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
