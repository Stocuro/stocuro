<?php
/**
 * "Schap leeg" bij Bijvullen (v1.1.10), zie includes/schap_leeg.php.
 * GET                                   -> open meldingen (voor de paklijst)
 * POST { actie: 'melden'|'ongedaan', ean, van_locatie }
 * Ook het scanaccount mag melden, zonder pas (dat kostte te veel werk): de
 * melding staat dan op het account en krijgt bij het opslaan van de
 * bijvullijst de naam van de pashouder (api/verplaatsing.php, schap_leeg_eans).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/schap_leeg.php';

apiRequireLogin();
apiRequireScherm('verplaatsing');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = apiRequireWriteAccess();
    $body = readJsonBody();
    $door = (string) ($user['naam'] ?? '');
    $ean = (string) ($body['ean'] ?? '');
    $loc = (string) ($body['van_locatie'] ?? '');
    if (($body['actie'] ?? '') === 'ongedaan') apiTry(fn() => schapLeegOngedaan($ean, $loc, $door));
    apiTry(fn() => meldSchapLeeg($ean, $loc, $door));
}
apiTry(fn() => schapLeegOverzicht());
