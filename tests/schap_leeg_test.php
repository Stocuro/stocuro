<?php
/**
 * Test van "Schap leeg" bij Bijvullen (v1.1.10): melden, opnieuw melden,
 * ongedaan maken, dagen tellen, en vanzelf afsluiten bij een echte
 * bijvulboeking (Verplaatsing uit het magazijn, teruggedraaid na de test).
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/schap_leeg_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/transacties.php';
require_once __DIR__ . '/../includes/schap_leeg.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$mag = (string) $pdo->query("SELECT naam FROM locaties WHERE sleutel = 'berging'")->fetchColumn();
$e = (string) $pdo->query("SELECT ean FROM artikelen WHERE status = 'Actief' ORDER BY id LIMIT 1")->fetchColumn();
$opruimen = function () use ($pdo) { $pdo->exec("DELETE FROM schap_leeg WHERE gemeld_door = 'test'"); $pdo->exec("DELETE FROM audit_log WHERE gebruiker_naam = 'test' AND actie LIKE 'schap_leeg%'"); };
$opruimen();

check('melden: dag 1', (meldSchapLeeg($e, $mag, 'test')['dagen'] ?? 0) === 1);
check('nogmaals vandaag: geen dubbele melding', !empty(meldSchapLeeg($e, $mag, 'test')['al']));
$o = schapLeegOverzicht()[$e . '|' . $mag] ?? null;
check('overzicht: vandaag gemeld (verdwijnt uit de paklijst)', $o && $o['vandaag'] === true && $o['meldingen'] === 1);
$pdo->exec("UPDATE schap_leeg SET begin_op = NOW() - INTERVAL 2 DAY, laatst_gemeld_op = NOW() - INTERVAL 1 DAY WHERE gemeld_door = 'test'");
$o = schapLeegOverzicht()[$e . '|' . $mag] ?? null;
check('volgende dag: weer zichtbaar, dag 3', $o && $o['vandaag'] === false && $o['dagen'] === 3);
check('melden op dag 3: zelfde periode loopt door', (meldSchapLeeg($e, $mag, 'test')['dagen'] ?? 0) === 3 && count(schapLeegVoorProduct($e)['open']) === 1);
check('ongedaan maken', !empty(schapLeegOngedaan($e, $mag, 'test')['success']));
$o = schapLeegOverzicht()[$e . '|' . $mag] ?? null;
check('na ongedaan: weer zichtbaar, 1 melding', $o && $o['vandaag'] === false && $o['meldingen'] === 1);

// Echte bijvulboeking sluit de periode (in een transactie die teruggedraaid wordt).
$pdo->beginTransaction();
insertTransactieRegel(date('Y-m-d H:i:s'), $e, null, null, $mag, 'Verplaatsing uit', 1, null, null, null, null, null, 'test', 'test');
$p = schapLeegVoorProduct($e);
check('bijvullen uit het magazijn sluit de periode', count($p['open']) === 0 && $p['perioden'][0]['eind'] !== null);
$pdo->rollBack();
check('periode is weer open na terugdraaien testboeking', count(schapLeegVoorProduct($e)['open']) === 1);
check('telling 12 maanden', schapLeegVoorProduct($e)['keer12m'] >= 1);

$opruimen();
echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
