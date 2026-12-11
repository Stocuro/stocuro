<?php
/**
 * Demodata (v1.1.20) vanaf de opdrachtregel. Zie includes/demodata.php.
 * Gewoonlijk laad je demodata via install.php (ingelogd als beheerder); dit
 * script is voor ontwikkelen en controleren.
 *
 *   php migratie/genereer_demodata.php --laden --ja [--dagen=730] [--seed=2026]
 *       laadt in de database uit config/database.local.php (of
 *       STOCURO_DB_DATABASE=andere_db); alleen in een lege installatie of
 *       over eerdere demodata heen, gebruikers blijven altijd staan.
 *   php migratie/genereer_demodata.php --uit=demo.sql.gz [--dagen=...] [--seed=...]
 *       schrijft de SQL naar een bestand (geen database nodig).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/demodata.php';

$opt = getopt('', ['laden', 'ja', 'uit:', 'dagen:', 'seed:', 'tot:']);
$opties = array_filter(['dagen' => $opt['dagen'] ?? null, 'seed' => $opt['seed'] ?? null, 'tot' => $opt['tot'] ?? null], fn($v) => $v !== null);
$log = function (string $r): void { fwrite(STDERR, $r . "\n"); };

if (isset($opt['uit'])) {
    $pad = (string) $opt['uit'];
    $gz = str_ends_with($pad, '.gz');
    $f = $gz ? gzopen($pad, 'wb6') : fopen($pad, 'wb');
    if (!$f) { fwrite(STDERR, "Kan $pad niet schrijven\n"); exit(1); }
    $schrijf = $gz ? fn(string $sql) => gzwrite($f, $sql . ";\n") : fn(string $sql) => fwrite($f, $sql . ";\n");
    $schrijf("-- Stocuro demodata: volledig fictief. Alleen importeren in een lege installatie of over eerdere demodata.\n-- Gebruikers, groepen, licenties en instellingen worden niet aangeraakt.\nSET NAMES utf8mb4");
    $stats = genereerDemodata($schrijf, $opties, $log);
    $gz ? gzclose($f) : fclose($f);
    $log("Geschreven: $pad");
    exit(0);
}

if (isset($opt['laden'])) {
    if (!isset($opt['ja'])) { fwrite(STDERR, "Voeg --ja toe om echt te laden.\n"); exit(2); }
    require_once __DIR__ . '/../config/database.php';
    $r = laadDemodata(db(), $opties, $log);
    if (!$r['success']) { fwrite(STDERR, 'MISLUKT: ' . $r['error'] . "\n"); exit(1); }
    foreach ($r['aantallen'] as $t => $n) echo str_pad($t, 28) . $n . "\n";
    echo 'Periode: ' . implode(' t/m ', $r['periode']) . "\n";
    exit(0);
}

fwrite(STDERR, "Gebruik: --laden --ja  of  --uit=bestand.sql.gz  (zie de uitleg bovenin dit bestand)\n");
exit(2);
