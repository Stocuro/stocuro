<?php
/**
 * Beheer -> Back-ups (beheerder-only), zie includes/backup.php.
 *
 * GET                         -> { backups: [...], instellingen: {...}, map }
 * GET  ?download=<naam>       -> het back-upbestand (audit-log)
 * POST { actie: 'maken' }                                  -> nieuwe handmatige back-up
 * POST { actie: 'instellingen', dagelijks, bewaardagen }   -> opslaan
 * POST { actie: 'verwijderen', naam }                      -> één back-up weg
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/backup.php';

$beheerder = apiRequireBeheerder();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = readJsonBody();
    $actie = (string) ($body['actie'] ?? '');
    if ($actie === 'maken') {
        apiTry(function () use ($beheerder) {
            $r = maakBackup('handmatig', $beheerder['naam']);
            ruimOudeBackupsOp();
            return $r;
        });
    } elseif ($actie === 'instellingen') {
        apiTry(function () use ($body, $beheerder) {
            $dagen = (int) ($body['bewaardagen'] ?? 30);
            if ($dagen < 1 || $dagen > 3650) return ['success' => false, 'error' => 'Bewaartermijn moet tussen 1 en 3650 dagen liggen'];
            zetAppInstelling('backup_dagelijks', !empty($body['dagelijks']) ? '1' : '0');
            zetAppInstelling('backup_bewaardagen', (string) $dagen);
            logAudit($beheerder['naam'], 'backup_instellingen', 'backup', null, 'dagelijks=' . (!empty($body['dagelijks']) ? '1' : '0') . ", bewaardagen=$dagen");
            return ['success' => true];
        });
    } elseif ($actie === 'verwijderen') {
        apiTry(fn() => verwijderBackup((string) ($body['naam'] ?? ''), $beheerder['naam']));
    }
    http_response_code(400);
    jsonResponse(['error' => 'Onbekende actie']);
}

if (isset($_GET['download'])) {
    $naam = (string) $_GET['download'];
    $pad = backupPad($naam);
    if ($pad === null) {
        http_response_code(404);
        jsonResponse(['error' => 'Back-up niet gevonden']);
    }
    logAudit($beheerder['naam'], 'backup_gedownload', 'backup', $naam, null);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $naam . '"');
    header('Content-Length: ' . filesize($pad));
    header('Cache-Control: no-store');
    readfile($pad);
    exit;
}

apiTry(fn() => ['backups' => lijstBackups(), 'instellingen' => backupInstellingen()]);
