<?php
/**
 * Patiëntgebonden bestellingen ontvangen bij Goederenontvangst (v1.1.10), zie
 * includes/patientorder_ontvangst.php.
 * GET                    -> orders waarvan nog iets binnen moet komen
 * GET ?order=<sleutel>   -> regels (besteld / ontvangen)
 * POST { order, gs1_raw, locatie, omschrijvingen?, lotloos? } (v1.1.21: onbekende
 *      barcodes zoals bij Ontvangst: eerst omschrijving, dan nieuw product)
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/patientorder_ontvangst.php';
require_once __DIR__ . '/../includes/scanaccount.php';

$user = apiRequireLogin();
apiRequireScherm('scan-ontvangst');
$verberg = ($user['rol'] ?? '') === ROL_GAST || verbergPatientnummerVoor($user);
$masker = fn(array $r) => ($verberg && !empty($r['patientnummer'])) ? ['patientnummer' => '••••'] + $r : $r; // v1.1.30: alleen een (oud) nummer maskeren

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = apiRequireWriteAccess();
    $body = readJsonBody();
    $gs1 = pasScanrondeToe($user, (string) ($body['gs1_raw'] ?? ''), $body);
    apiTry(function () use ($body, $gs1, $user, $masker) {
        $r = verwerkPatientorderOntvangst((string) ($body['order'] ?? ''), $gs1, (string) ($body['locatie'] ?? ''), $user['naam'],
            (array) ($body['omschrijvingen'] ?? []), (array) ($body['lotloos'] ?? []));
        if (!empty($r['detail'])) $r['detail'] = $masker($r['detail']);
        unset($r['aanvraag']);
        return $r;
    });
}
if (isset($_GET['order'])) {
    apiTry(function () use ($masker) { $d = getPatientorderOntvangstDetail((string) $_GET['order']); return isset($d['error']) ? $d : $masker($d); });
}
apiTry(fn() => array_map($masker, getPatientordersVoorOntvangst()));
