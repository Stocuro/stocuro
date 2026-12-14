<?php
/**
 * Retour van patiëntorders bij Verplaatsing & Retouren (v1.1.10), zie
 * includes/patientorder_retour.php.
 * GET                       -> patiëntorders met nog aanwezige stukken
 * GET ?order=<sleutel>      -> stukken van die order (verbruikt / retour / aanwezig)
 * POST { actie: 'retour', order, gs1_raw, van_locatie, reden, opmerking }
 * POST { actie: 'rest_voorraad', order }
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/patientorder_retour.php';
require_once __DIR__ . '/../includes/scanaccount.php';

$user = apiRequireLogin();
apiRequireScherm('verplaatsing');
$verberg = ($user['rol'] ?? '') === ROL_GAST || verbergPatientnummerVoor($user);
$masker = fn(array $r) => ($verberg && !empty($r['patientnummer'])) ? ['patientnummer' => '••••'] + $r : $r; // v1.1.30: alleen een (oud) nummer maskeren

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = apiRequireWriteAccess();
    $body = readJsonBody();
    $sleutel = (string) ($body['order'] ?? '');
    if (($body['actie'] ?? '') === 'rest_voorraad') {
        pasVoorActie($user, $body);
        apiTry(fn() => patientorderRestNaarVoorraad($sleutel, $user['naam']));
    }
    $gs1 = pasScanrondeToe($user, (string) ($body['gs1_raw'] ?? ''), $body);
    apiTry(fn() => verwerkPatientorderRetour($sleutel, $gs1, (string) ($body['van_locatie'] ?? ''), (string) ($body['reden'] ?? ''), (string) ($body['opmerking'] ?? ''), $user['naam']));
}
if (isset($_GET['order'])) {
    apiTry(function () use ($masker) { $d = getPatientorderRetourDetail((string) $_GET['order']); return isset($d['error']) ? $d : $masker($d); });
}
apiTry(fn() => array_map($masker, getPatientordersVoorRetour()));
