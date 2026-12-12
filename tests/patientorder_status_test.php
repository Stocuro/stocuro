<?php
/**
 * Test (v1.1.21): een patiëntorder met vrije tekst ("Gore") wordt bij het
 * bewerken gescand met verschillende producten. Het splitsen zet alles op
 * Ontvangen; het opslaan van het formulier (met de oude status
 * Aangevraagd en omschrijving "Gore") mag dat niet terugdraaien.
 * Alles binnen een transactie die wordt teruggedraaid.
 * Draaien: php tests/patientorder_status_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/eenmalige_bestellingen.php';
require_once __DIR__ . '/../includes/locaties.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$A = '09999990000215'; $B = '09999990000222';
$pdo->beginTransaction();
try {
    foreach ([$A => 'TEST stentgraft A', $B => 'TEST pootje B'] as $ean => $naam)
        $pdo->prepare("INSERT INTO artikelen (ean, productnaam, categorie, besteltype, lot_tracking) VALUES (?, ?, 'Stent', 'Eenmalig', 'met_lot')")->execute([$ean, $naam]);
    $pdo->prepare("INSERT INTO eenmalige_bestellingen (tijdstempel, patientnummer, artikelomschrijving, hoeveelheid, status) VALUES (NOW(), 'IO-TEST-0001', 'Proefset', 1, 'Aangevraagd')")->execute();
    $id = (int) $pdo->lastInsertId();

    $r = updateEenmaligeBestelling($id, [
        'patientnummer' => 'IO-TEST-0001', 'artikelomschrijving' => 'Proefset', 'status' => 'Aangevraagd',
        'gs1_raw' => "01{$A}17301231" . "10LOTA1\n01{$B}17301231" . "10LOTB1",
    ], 'test');
    check('opslaan gelukt', !empty($r['success']));
    $rij = $pdo->query("SELECT status, artikelomschrijving, aanvraag_id FROM eenmalige_bestellingen WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    check('oorspronkelijke regel blijft Ontvangen (niet terug naar Aangevraagd)', $rij['status'] === 'Ontvangen');
    check('omschrijving is de productnaam, niet de oude vrije tekst', $rij['artikelomschrijving'] !== 'Proefset' && str_contains($rij['artikelomschrijving'], 'TEST'));
    $alle = $pdo->query('SELECT status FROM eenmalige_bestellingen WHERE aanvraag_id = ' . $pdo->quote((string) $rij['aanvraag_id']))->fetchAll(PDO::FETCH_COLUMN);
    check('opgesplitst in 2 regels, allemaal Ontvangen', count($alle) === 2 && array_unique($alle) === ['Ontvangen']);

    // Zonder scan blijft de gekozen status gewoon gelden.
    $r = updateEenmaligeBestelling($id, ['patientnummer' => 'IO-TEST-0001', 'artikelomschrijving' => 'Eigen tekst', 'status' => 'Gebruikt'], 'test');
    $rij = $pdo->query("SELECT status, artikelomschrijving FROM eenmalige_bestellingen WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    check('zonder scan: status en omschrijving uit het formulier', $rij['status'] === 'Gebruikt' && $rij['artikelomschrijving'] === 'Eigen tekst');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
check('teruggedraaid: geen testgegevens achtergebleven', (int) $pdo->query("SELECT COUNT(*) FROM artikelen WHERE ean IN ('$A', '$B')")->fetchColumn() === 0);

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
