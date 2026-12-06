<?php
/** Vergelijkt twee snapshots (tests/snapshot.php) en meldt elk verschil met zijn pad. */
declare(strict_types=1);
ini_set("memory_limit", "2G");
[$_, $a, $b] = $argv + [null, null, null];
$x = json_decode((string) file_get_contents($a), true);
$y = json_decode((string) file_get_contents($b), true);
if (!is_array($x) || !is_array($y)) { fwrite(STDERR, "Kan snapshots niet lezen\n"); exit(2); }
$verschillen = [];
$loop = function ($p, $q, string $pad) use (&$loop, &$verschillen) {
    if (is_array($p) && is_array($q)) {
        foreach (array_unique(array_merge(array_keys($p), array_keys($q))) as $k) {
            if (!array_key_exists($k, $p)) { $verschillen[] = "$pad.$k: ontbreekt in VOOR"; continue; }
            if (!array_key_exists($k, $q)) { $verschillen[] = "$pad.$k: ontbreekt in NA"; continue; }
            $loop($p[$k], $q[$k], "$pad.$k");
        }
        return;
    }
    if ($p !== $q) $verschillen[] = "$pad: " . json_encode($p, JSON_UNESCAPED_UNICODE) . ' -> ' . json_encode($q, JSON_UNESCAPED_UNICODE);
};
$loop($x, $y, '');
if (!$verschillen) { echo "GELIJK: geen verschillen\n"; exit(0); }
echo count($verschillen) . " verschil(len):\n" . implode("\n", array_slice($verschillen, 0, (int) ($argv[3] ?? 60))) . "\n";
exit(1);
