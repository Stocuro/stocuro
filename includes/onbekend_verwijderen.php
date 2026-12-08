<?php
/**
 * Onbekend product verwijderen, met alle scangegevens (v1.1.10).
 * Voor een nieuw (tijdelijk) product uit Onbekende producten dat gewoon niet
 * klopt, bijv. een verkeerd gescand label. Verwijdert:
 *   - het product zelf (artikelen), als er een is aangemaakt;
 *   - alle boekingen (transactielog) met hun wijzigingshistorie en koppelingen
 *     aan bestellingen (transactielog_wijzigingen, order_ontvangsten);
 *   - bestellingen, patiëntgebonden bestellingen/regels, controles,
 *     GS1-correcties, plekken, alternatieve barcodes, genegeerde min/max-adviezen;
 *   - de meldingen in Onbekende producten.
 * Alleen voor EAN's met een OPEN melding in Onbekende producten: een gewoon
 * product kan zo nooit verdwijnen. Vooraf een automatische back-up, alles in
 * één transactie. Zie api/onbekend_verwijderen.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/plekken.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/logging.php';
require_once __DIR__ . '/backup.php';

/** Tabellen met een platte EAN die mee verwijderd worden (label voor het voorbeeld). */
const ONBEKEND_VERWIJDER_TABELLEN = [
    'transactielog' => 'boekingen',
    'orders' => 'bestellingen',
    'eenmalige_bestelling_items' => 'regels van patiëntgebonden bestellingen',
    'eenmalige_bestellingen' => 'patiëntgebonden bestellingen',
    'controle_log' => 'controles',
    'gs1_correcties' => 'GS1-correcties',
    'product_plek' => 'plekken',
    'artikel_alternatieve_codes' => 'alternatieve barcodes',
    'minmax_advies_genegeerd' => 'genegeerde min/max-adviezen',
    'onbekende_scans' => 'meldingen in Onbekende producten',
];

/** EAN zoals hij in onbekende_scans staat (kan ook een plaatshouder zijn, dus niet normaliseren als dat faalt). */
function onbekendEanSleutel(string $ean): string {
    $ean = trim($ean);
    try { return normalizeEAN($ean); } catch (Throwable $e) { return $ean; }
}

function onbekendVerwijderVoorbeeld(string $ean): array {
    $ean = onbekendEanSleutel($ean);
    $pdo = db();
    $st = $pdo->prepare("SELECT COUNT(*) FROM onbekende_scans WHERE ean = :e AND status = 'open'");
    $st->execute([':e' => $ean]);
    if ((int) $st->fetchColumn() === 0) {
        return ['error' => 'Dit product staat niet (meer) open in Onbekende producten en kan hier niet worden verwijderd.'];
    }
    $st = $pdo->prepare('SELECT productnaam FROM artikelen WHERE ean = :e');
    $st->execute([':e' => $ean]);
    $naam = $st->fetchColumn();
    $tellingen = [];
    foreach (ONBEKEND_VERWIJDER_TABELLEN as $tabel => $label) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM $tabel WHERE ean = :e");
        $st->execute([':e' => $ean]);
        $n = (int) $st->fetchColumn();
        if ($n) $tellingen[] = ['tabel' => $tabel, 'label' => $label, 'aantal' => $n];
    }
    // Voorraad die door het verwijderen verdwijnt, per locatie.
    $st = $pdo->prepare("SELECT locatie,
            SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_INKOMEND) . ") THEN hoeveelheid ELSE 0 END)
          - SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_UITGAAND) . ") THEN hoeveelheid ELSE 0 END) AS huidig
         FROM transactielog WHERE ean = :e GROUP BY locatie HAVING huidig <> 0");
    $st->execute([':e' => $ean]);
    $voorraad = array_map(fn($r) => ['locatie' => $r['locatie'], 'huidig' => (int) $r['huidig']], $st->fetchAll());
    return ['ean' => $ean, 'naam' => $naam !== false ? $naam : null, 'heeftProduct' => $naam !== false,
        'tellingen' => $tellingen, 'voorraad' => $voorraad];
}

function verwijderOnbekendProduct(string $ean, string $gebruikerNaam): array {
    $v = onbekendVerwijderVoorbeeld($ean);
    if (isset($v['error'])) return ['success' => false, 'error' => $v['error']];
    $ean = $v['ean'];
    $pdo = db();
    try {
        $backup = maakBackup('handmatig', $gebruikerNaam);
    } catch (Throwable $e) {
        return ['success' => false, 'error' => 'Back-up vooraf mislukt, er is niets verwijderd: ' . $e->getMessage()];
    }
    $pdo->beginTransaction();
    try {
        // Eerst wat aan boekingen en bestellingen hangt (geen foreign keys).
        $pdo->prepare('DELETE w FROM transactielog_wijzigingen w JOIN transactielog t ON t.id = w.transactielog_id WHERE t.ean = :e')->execute([':e' => $ean]);
        $pdo->prepare('DELETE o FROM order_ontvangsten o JOIN transactielog t ON t.id = o.transactielog_id WHERE t.ean = :e')->execute([':e' => $ean]);
        $pdo->prepare('DELETE o FROM order_ontvangsten o JOIN orders r ON r.id = o.order_id WHERE r.ean = :e')->execute([':e' => $ean]);
        foreach (array_keys(ONBEKEND_VERWIJDER_TABELLEN) as $tabel) {
            $pdo->prepare("DELETE FROM $tabel WHERE ean = :e")->execute([':e' => $ean]);
        }
        if ($v['heeftProduct']) {
            $pdo->prepare('UPDATE artikelen SET vervangend_artikel_id = NULL WHERE vervangend_artikel_id = (SELECT id FROM (SELECT id FROM artikelen WHERE ean = :e) x)')->execute([':e' => $ean]);
            $pdo->prepare('DELETE FROM artikelen WHERE ean = :e')->execute([':e' => $ean]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        logError('ONBEKEND_VERWIJDEREN_FOUT', $ean, $e->getMessage());
        return ['success' => false, 'error' => 'Verwijderen mislukt, er is niets veranderd: ' . $e->getMessage()];
    }
    plekCacheLegen();
    $samenvatting = implode(', ', array_map(fn($t) => $t['aantal'] . ' ' . $t['label'], $v['tellingen']));
    logAudit($gebruikerNaam, 'onbekend_product_verwijderd', 'artikel', $ean,
        "'" . ($v['naam'] ?? $ean) . "' verwijderd met alle scangegevens: $samenvatting; back-up vooraf: {$backup['naam']}");
    return ['success' => true, 'backup' => $backup['naam']];
}
