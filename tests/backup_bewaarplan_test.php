<?php
/**
 * Test van het bewaarschema voor automatische back-ups (v1.1.9):
 * uur (48 uur) / dag (bewaardagen) / maand (bewaarmaanden).
 * Werkt met een verzonnen lijst, raakt geen echte bestanden.
 * Draaien: docker exec stocuro-app-1 php tests/backup_bewaarplan_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/backup.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }

$inst = backupInstellingen();
echo "Instellingen: {$inst['bewaardagen']} dagen, {$inst['bewaarmaanden']} maanden, {$inst['uurBewarenUren']} uur\n";
$nu = new DateTimeImmutable('2026-12-07 15:30:00');
// Elk uur van 8 tot 17 uur, 450 dagen terug, en een handmatige ertussen.
$lijst = [];
for ($d = 0; $d < 450; $d++) {
    for ($u = 17; $u >= 8; $u--) {
        $t = $nu->setTime($u, 5)->modify("-$d days");
        if ($t > $nu) continue;
        $lijst[] = ['naam' => 'auto-' . $t->format('Y-m-d-H'), 'soort' => 'auto', 'datum' => $t->format('Y-m-d H:i:s')];
    }
}
$lijst[] = ['naam' => 'handmatig-oud', 'soort' => 'handmatig', 'datum' => '2025-01-01 10:00:00'];
usort($lijst, fn($a, $b) => strcmp($b['datum'], $a['datum']));
$plan = backupBewaarplan($lijst, $nu);
$l = $plan['lagen'];
$tel = array_count_values($l);
echo '  bewaard: ' . json_encode($tel) . ', weg: ' . count($plan['weg']) . "\n";

check('nieuwste (15:05 vandaag) blijft', isset($l['auto-2026-12-07-15']));
check('alle uren van gisteren blijven (binnen 48 uur)', count(array_filter(array_keys($l), fn($n) => str_starts_with($n, 'auto-2026-12-06-'))) === 10);
check('eergisteren 16:05 valt binnen 48 uur', isset($l['auto-2026-12-05-16']));
check('eergisteren 10:05 valt buiten 48 uur en is niet de laatste van de dag', !isset($l['auto-2026-12-05-10']));
check('eergisteren: de laatste van de dag (17:05) blijft', isset($l['auto-2026-12-05-17']));
check('3 dagen terug: alleen 17:05 blijft', isset($l['auto-2026-12-04-17']) && !isset($l['auto-2026-12-04-16']));
$dagGrens = $nu->modify('-' . ($inst['bewaardagen'] - 1) . ' days')->format('Y-m-d');
$buitenDag = $nu->modify('-' . $inst['bewaardagen'] . ' days');
check("dag {$dagGrens} (laatste van de dag) blijft", isset($l['auto-' . $dagGrens . '-17']));
$laatsteVanMaand = $buitenDag->format('Y-m-t');
check('een dag buiten de dagtermijn die niet de laatste van de maand is, gaat weg', $buitenDag->format('Y-m-d') === $laatsteVanMaand || !isset($l['auto-' . $buitenDag->format('Y-m-d') . '-17']));
check('laatste van oktober 2026 (31-10 17:05) blijft als maandback-up', ($l['auto-2026-10-31-17'] ?? '') === 'maand');
check('laatste van januari 2026 blijft (binnen 12 maanden)', ($l['auto-2026-01-31-17'] ?? '') === 'maand');
check('laatste van november 2025 gaat weg (buiten 12 maanden)', !isset($l['auto-2025-11-30-17']));
check('handmatige back-up wordt nooit weggegooid', !in_array('handmatig-oud', $plan['weg'], true));
check('aantal maandback-ups = 12 (huidige maand telt als dag/uur mee)', ($tel['maand'] ?? 0) === 12);
check('aantal dagback-ups ≈ bewaardagen', abs(($tel['dag'] ?? 0) + ($tel['maand'] ?? 0) - $inst['bewaardagen'] - 11) <= 2);

// Lege lijst / één back-up
check('lege lijst: niets weg', backupBewaarplan([], $nu)['weg'] === []);
$een = [['naam' => 'auto-oud', 'soort' => 'auto', 'datum' => '2020-01-01 10:00:00']];
check('enige (zeer oude) automatische back-up blijft altijd', backupBewaarplan($een, $nu)['weg'] === []);

echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
