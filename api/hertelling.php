<?php
/**
 * Hertellen (v1.0.79): één product op één locatie opnieuw tellen, zie
 * includes/hertelling.php. Zelfde recht als de kastcontrole (taken-laborant).
 *
 * POST { actie: 'voorbeeld'|'verwerk', ean, locatie, gs1_raw, lot_invoer?,
 *        niets_gevonden? }
 *   niets_gevonden: true = er ligt niets meer van dit product (geen scans);
 *   dan telt alles als ontbrekend. Op het scanaccount is ook dan de
 *   personeelspas nodig (pasVoorActie()).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/hertelling.php';

$user = apiRequireLogin();
apiRequireScherm('taken-laborant');
apiRequireWriteAccess();

$body = readJsonBody();
$ean = normalizeEAN((string) ($body['ean'] ?? ''));
$locatie = (string) ($body['locatie'] ?? '');
$gs1Raw = (string) ($body['gs1_raw'] ?? '');
$nietsGevonden = !empty($body['niets_gevonden']);
$lotInvoer = is_array($body['lot_invoer'] ?? null) ? $body['lot_invoer'] : [];

if ($ean === '' || $locatie === '') {
    http_response_code(400);
    jsonResponse(['error' => 'Product en locatie zijn verplicht']);
}
if (trim($gs1Raw) === '' && !$nietsGevonden) {
    http_response_code(400);
    jsonResponse(['error' => 'Scan de exemplaren die je vindt, of kies "Niets gevonden".']);
}
if ($nietsGevonden) $gs1Raw = '';

if (($body['actie'] ?? '') === 'verwerk') {
    if ($nietsGevonden) {
        pasVoorActie($user, $body);
    } else {
        // Personeelspas (scanaccount) + scantelling, zie includes/scanaccount.php.
        $gs1Raw = pasScanrondeToe($user, $gs1Raw, $body);
    }
    apiTry(fn() => verwerkHertelling($ean, $locatie, $gs1Raw, $user['naam'], $lotInvoer));
}
apiTry(fn() => hertellingVoorbeeld($ean, $locatie, verwijderPasRegels($gs1Raw), $lotInvoer));
