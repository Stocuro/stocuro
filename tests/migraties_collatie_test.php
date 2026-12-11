<?php
/**
 * Test (v1.1.19): geen migratie legt een vaste collatie vast. Alle tabellen
 * moeten de standaard van de server volgen; anders botst een vergelijking
 * tussen oude en nieuwe tabellen op hosting met een andere MariaDB-standaard
 * (fout 1267 "Illegal mix of collations", gezien op One.com).
 * Draaien: php tests/migraties_collatie_test.php
 */
declare(strict_types=1);
$fout = 0;
foreach (glob(__DIR__ . '/../sql/migrations/*.sql') as $f) {
    $sql = (string) file_get_contents($f);
    if (preg_match('/\bCOLLATE\b/i', $sql)) { echo '  FOUT ' . basename($f) . " bevat een vaste COLLATE\n"; $fout++; }
}
echo $fout === 0 ? "  ok   geen vaste collaties in migraties\nAlles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
