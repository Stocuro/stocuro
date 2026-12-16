<?php
/**
 * Test (v1.1.39): "Lot via de doos" bij telling en hertelling. Een los stuk
 * zonder lot wordt daar niet meer om een lot gevraagd. De getelde stuks
 * vullen eerst de voorraad zonder lot, dan de doos-lotten (oudste eerst);
 * een telling die klopt geeft dus geen verschillen. Ruimt alles op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/lot_via_doos_telling_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'voorraad', 'locaties', 'telling', 'hertelling'] as $m) require_once __DIR__ . "/../includes/$m.php";

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$STUK = '09999990000161'; $DOOS = '09999990000178';
$opruimen = function () use ($pdo, $STUK, $DOOS) {
    foreach ([$STUK, $DOOS] as $e) {
        $pdo->prepare('DELETE FROM transactielog WHERE ean = ?')->execute([$e]);
        $pdo->prepare('DELETE FROM product_plek WHERE ean = ?')->execute([$e]);
        $pdo->prepare('DELETE FROM artikelen WHERE ean = ?')->execute([$e]);
    }
    $pdo->exec("DELETE FROM audit_log WHERE details LIKE '%TEST lot via doos telling%'");
};
$opruimen();
$kamer = locatieNaamVoorSlot('ik');
if ($kamer === null) { echo "Overgeslagen: geen kamerlocatie\n"; exit(0); }
$stuks = fn(int $n) => implode("\n", array_fill(0, $n, '01' . $STUK));
$verschillen = fn(array $regels) => array_values(array_filter($regels, fn($l) => $l['verschil'] !== 0));

try {
    $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, doos_ean, eenheden_per_doos, lot_tracking) VALUES (?, 'TEST lot via doos telling', 'Overig', 'Handmatig', ?, 10, 'via_doos')")->execute([$STUK, $DOOS]);

    // Alleen voorraad zonder lot (zoals heparine in de Container): 3 stuks.
    verwerkScan('Ontvangst', $kamer, $stuks(3));
    $r = hertellingVoorbeeld($STUK, $kamer, $stuks(3));
    check('hertelling, alleen zonder lot: geen lotvraag', empty($r['lotOntbrekend']) && !empty($r['success']));
    check('hertelling 3 van 3: geen verschil', !empty($r['success']) && $verschillen($r['regels']) === []);

    // Er komt een doos met lot bij (10 stuks): 3 zonder lot + 10 op VDT-1.
    verwerkScan('Ontvangst', $kamer, '01' . $DOOS . '17301231' . '10VDT-1');
    $r = hertellingVoorbeeld($STUK, $kamer, $stuks(13));
    check('hertelling met doos-lot: geen lotvraag', empty($r['lotOntbrekend']) && !empty($r['success']));
    check('hertelling 13 van 13: geen verschil per lot', !empty($r['success']) && $verschillen($r['regels']) === []);

    // Te weinig geteld (11): eerst zonder lot gevuld, het tekort valt op het doos-lot.
    $r = hertellingVoorbeeld($STUK, $kamer, $stuks(11));
    $v = $verschillen($r['regels'] ?? []);
    check('hertelling 11 van 13: tekort 2 op het doos-lot', count($v) === 1 && $v[0]['lot'] === 'VDT-1' && $v[0]['verschil'] === -2);

    // Te veel geteld (15): het overschot telt als zonder lot.
    $r = hertellingVoorbeeld($STUK, $kamer, $stuks(15));
    $v = $verschillen($r['regels'] ?? []);
    check('hertelling 15 van 13: overschot 2 zonder lot', count($v) === 1 && $v[0]['lot'] === null && $v[0]['verschil'] === 2);

    // Inventarisatie (alleen gescande producten): 13 stuks, geen lotvraag, niets geboekt.
    $voor = (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$STUK'")->fetchColumn();
    $r = verwerkTelling($kamer, $stuks(13), 'Test', [], null, [], 'Kastcontrole', null, true);
    check('telling: geen lotvraag', empty($r['lotOntbrekend']));
    $na = (int) $pdo->query("SELECT COUNT(*) FROM transactielog WHERE ean = '$STUK' AND transactietype LIKE 'Telling%'")->fetchColumn();
    check('telling 13 van 13: geen correctieboekingen', $na === 0);

    // Inventarisatie met 12: één tekort, op het doos-lot.
    verwerkTelling($kamer, $stuks(12), 'Test', [], null, [], 'Kastcontrole', null, true);
    $rij = $pdo->query("SELECT transactietype, lot, hoeveelheid FROM transactielog WHERE ean = '$STUK' AND transactietype LIKE 'Telling%'")->fetchAll(PDO::FETCH_ASSOC);
    check('telling 12 van 13: tekort 1 op het doos-lot', count($rij) === 1 && $rij[0]['transactietype'] === 'Telling: tekort' && $rij[0]['lot'] === 'VDT-1' && (int) $rij[0]['hoeveelheid'] === 1);
} finally {
    $opruimen();
}

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
