<?php
/**
 * Admin-scherm "Onbekende Producten": overzicht van
 * gescande barcodes die nog niet in artikelen bestaan, met de
 * omschrijving die de scanner ervoor heeft ingevuld.
 *
 * Zelfde rolniveau als Foutlog (GET, gewoon ingelogd) en Artikel
 * Toevoegen (POST, schrijftoegang maar geen apart beheerdersrecht) --
 * "afronden" hier is letterlijk hetzelfde als een nieuw artikel
 * aanmaken, dus geen strenger niveau dan dat.
 *
 * GET  -> lijst open meldingen, gegroepeerd per EAN
 * POST { actie: 'maak_product', ean } -> maakt een product van een melding
 *        zonder product, zodat het gekoppeld kan worden (v1.1.21)
 * POST { ean }  -> markeert als afgehandeld (aangeroepen door de
 *        frontend meteen na een succesvolle artikel-aanmaak)
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/onbekende_scans.php';

apiRequireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = apiRequireWriteAccess();
    $body = readJsonBody();
    $ean = (string) ($body['ean'] ?? '');
    if (($body['actie'] ?? '') === 'maak_product' && $ean !== '') { // v1.1.21: vóór koppelen
        apiTry(fn() => maakProductVoorOnbekendeScan($ean, $user['naam']));
    }
    if ($ean === '') {
        http_response_code(400);
        jsonResponse(['error' => 'EAN is verplicht']);
    }
    apiTry(fn() => markeerOnbekendeScanVerwerkt($ean));
} else {
    apiRequireScherm('onbekende-producten');
    apiTry(fn() => getOpenOnbekendeScans());
}
