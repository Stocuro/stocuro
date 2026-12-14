<?php
/**
 * Tweestapsverificatie (v1.1.31), zie includes/tweestap.php.
 *
 * Zonder ingelogd te zijn (tweede stap van het inloggen, login.php):
 *   POST { actie: 'code', code, onthouden }  -> code (of herstelcode) controleren
 *        of, bij verplicht instellen, de eerste code uit de app; logt in.
 *   POST { actie: 'annuleren' }              -> terug naar het wachtwoord.
 *
 * Ingelogd (Mijn profiel):
 *   GET                                       -> status
 *   POST { actie: 'start' }                   -> nieuw geheim + QR-code
 *   POST { actie: 'bevestig', code }          -> aanzetten, geeft herstelcodes
 *   POST { actie: 'uitzetten', code }
 *   POST { actie: 'herstelcodes', code }      -> nieuwe herstelcodes
 *   POST { actie: 'apparaten_vergeten' }
 * Beheerder:
 *   POST { actie: 'modus', modus }            -> uit/optioneel/beheerders/iedereen
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = readJsonBody();
    $actie = (string) ($body['actie'] ?? '');
    $code = (string) ($body['code'] ?? '');

    // Tweede stap van het inloggen: (nog) niet ingelogd.
    if ($actie === 'code') {
        apiTry(fn() => tweestapVoltooiLogin($code, !empty($body['onthouden'])));
    }
    if ($actie === 'annuleren') {
        startSessionIfNeeded();
        unset($_SESSION['tweestap']);
        jsonResponse(['success' => true]);
    }

    $user = requireLogin();
    if ($actie === 'modus') {
        $beheerder = requireBeheerder();
        apiTry(fn() => zetTweestapModus((string) ($body['modus'] ?? ''), $beheerder['naam']));
    }
    apiTry(fn() => match ($actie) {
        'start' => tweestapInstellenStart($user),
        'bevestig' => tweestapInstellenBevestig($user, $code),
        'uitzetten' => tweestapUitzetten($user, $code),
        'herstelcodes' => tweestapNieuweHerstelcodes($user, $code),
        'apparaten_vergeten' => ['success' => true, 'vergeten' => vergeetApparaten((int) $user['id'])],
        default => ['success' => false, 'error' => 'Onbekende actie'],
    });
}

$user = requireLogin();
apiTry(fn() => tweestapStatus($user));
