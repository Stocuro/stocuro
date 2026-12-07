<?php
/**
 * Beheer -> Back-ups (beheerder-only), zie includes/backup.php.
 *
 * GET                         -> { backups: [...], instellingen: {...}, map }
 * GET  ?download=<naam>       -> het back-upbestand (audit-log)
 * POST { actie: 'maken' }                                  -> nieuwe handmatige back-up
 * POST { actie: 'instellingen', dagelijks, bewaardagen, bewaarmaanden } -> opslaan
 * POST { actie: 'verwijderen', naam }                      -> één back-up weg
 * POST { actie: 'terugzetten', naam, bevestiging, wachtwoord } -> back-up terugzetten
 *      (bevestiging = de datum van de back-up, JJJJ-MM-DD; wachtwoord = dat
 *      van de ingelogde beheerder), zie herstelBackup()
 * POST multipart, veld 'bestand' (?actie=upload)           -> back-up uploaden
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/backup.php';

$beheerder = apiRequireBeheerder();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['actie'] ?? '') === 'upload') {
    apiTry(function () use ($beheerder) {
        $f = $_FILES['bestand'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $code = $f['error'] ?? UPLOAD_ERR_NO_FILE;
            $max = ini_get('upload_max_filesize');
            return ['success' => false, 'error' => in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? "Het bestand is groter dan deze server toestaat ($max). Vraag de hostingpartij de uploadlimiet te verhogen."
                : 'Geen bestand ontvangen'];
        }
        return uploadBackup($f['tmp_name'], $beheerder['naam']);
    });
}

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
            $maanden = (int) ($body['bewaarmaanden'] ?? 12);
            if ($dagen < 1 || $dagen > 3650) return ['success' => false, 'error' => 'Bewaartermijn moet tussen 1 en 3650 dagen liggen'];
            if ($maanden < 0 || $maanden > 120) return ['success' => false, 'error' => 'Maandback-ups: tussen 0 en 120 maanden'];
            zetAppInstelling('backup_dagelijks', !empty($body['dagelijks']) ? '1' : '0');
            zetAppInstelling('backup_bewaardagen', (string) $dagen);
            zetAppInstelling('backup_bewaarmaanden', (string) $maanden);
            logAudit($beheerder['naam'], 'backup_instellingen', 'backup', null, 'automatisch=' . (!empty($body['dagelijks']) ? '1' : '0') . ", bewaardagen=$dagen, bewaarmaanden=$maanden");
            ruimOudeBackupsOp();
            return ['success' => true];
        });
    } elseif ($actie === 'terugzetten') {
        apiTry(function () use ($body, $beheerder) {
            $naam = (string) ($body['naam'] ?? '');
            if (!preg_match(BACKUP_BESTANDSPATROON, $naam, $m)) return ['success' => false, 'error' => 'Back-up niet gevonden'];
            if (trim((string) ($body['bevestiging'] ?? '')) !== $m[2]) {
                return ['success' => false, 'error' => 'Typ de datum van de back-up (' . $m[2] . ') ter bevestiging.'];
            }
            $stmt = db()->prepare('SELECT wachtwoord_hash FROM users WHERE id = :id');
            $stmt->execute([':id' => (int) $beheerder['id']]);
            if (!password_verify((string) ($body['wachtwoord'] ?? ''), (string) $stmt->fetchColumn())) {
                return ['success' => false, 'error' => 'Wachtwoord onjuist'];
            }
            return herstelBackup($naam, $beheerder['naam']);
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

apiTry(function () {
    $lijst = lijstBackups();
    $lagen = backupBewaarplan($lijst)['lagen'];
    foreach ($lijst as &$b) $b['laag'] = $lagen[$b['naam']] ?? null; // uur/dag/maand voor automatische back-ups
    unset($b);
    return ['backups' => $lijst, 'instellingen' => backupInstellingen(),
    'uploadMax' => ini_get('upload_max_filesize'), 'versie' => defined('APP_VERSION') ? APP_VERSION : null];
});
