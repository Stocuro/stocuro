<?php
/**
 * Test (v1.1.10): "Schap leeg" op het scanaccount zonder pas, en de naam van
 * wie de bijvullijst opslaat komt erbij. Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/schap_leeg_naam_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/schap_leeg.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$mag = (string) $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'berging'")->fetchColumn();
$acc = (string) $pdo->query("SELECT naam FROM users WHERE is_scanaccount = 1 LIMIT 1")->fetchColumn();
$eans = $pdo->query("SELECT ean FROM artikelen WHERE status = 'Actief' AND ean NOT IN (SELECT ean FROM schap_leeg) ORDER BY id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
[$e1, $e2] = $eans;
$opruimen = function () use ($pdo, $e1, $e2) { $pdo->prepare('DELETE FROM schap_leeg WHERE ean IN (?, ?)')->execute([$e1, $e2]); $pdo->exec("DELETE FROM audit_log WHERE actie LIKE 'schap_leeg%' AND tijdstempel > NOW() - INTERVAL 5 MINUTE AND (gebruiker_naam = 'TEST Persoon' OR details LIKE '%TESTNAAM%')"); };
$opruimen();

meldSchapLeeg($e1, $mag, $acc);
meldSchapLeeg($e2, $mag, $acc);
$wie = schapLeegVoorProduct($e1)['perioden'][0]['wie'][0] ?? [];
check('melding op het scanaccount, gemarkeerd als "geen naam"', ($wie['door'] ?? '') === $acc && ($wie['account'] ?? false) === true);
check('naam toekennen bij opslaan (alleen e1 in de ronde)', schapLeegNaamToekennen([$e1], $mag, 'TEST Persoon', $acc) === 1);
$p1 = schapLeegVoorProduct($e1)['perioden'][0];
check('e1 staat nu op naam van wie opsloeg', ($p1['wie'][0]['door'] ?? '') === 'TEST Persoon' && $p1['gemeldDoor'] === 'TEST Persoon' && $p1['laatstGemeldDoor'] === 'TEST Persoon');
check('e2 (niet in de ronde) blijft op het account', (schapLeegVoorProduct($e2)['perioden'][0]['wie'][0]['door'] ?? '') === $acc);
check('eigen account: geen toekenning nodig', schapLeegNaamToekennen([$e2], $mag, $acc, $acc) === 0);
$pdo->prepare("UPDATE schap_leeg_meldingen m JOIN schap_leeg s ON s.id = m.schap_leeg_id SET m.gemeld_op = NOW() - INTERVAL 2 HOUR WHERE s.ean = ?")->execute([$e2]);
check('melding ouder dan een uur krijgt geen naam van een latere ronde', schapLeegNaamToekennen([$e2], $mag, 'TEST Persoon', $acc) === 0);
check('ongedaan maken verwijdert ook de losse melding', !empty(schapLeegOngedaan($e1, $mag, 'TEST Persoon')['success']) && schapLeegVoorProduct($e1)['perioden'] === []);

$opruimen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
