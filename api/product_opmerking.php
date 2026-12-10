<?php
/**
 * Opmerkingen bij een product (v1.1.11), zie includes/product_opmerkingen.php.
 * GET ?ean=...                       -> opmerkingen van dat product (productpagina)
 * GET                                -> Taken (Coördinatie): open + laatst afgehandeld
 * POST { actie: 'plaatsen', ean, soort, tekst }
 * POST { actie: 'afhandelen', id, reactie }   (alleen met scherm 'taken-al')
 * POST { actie: 'verwijderen', id }           (eigen, nog open opmerking)
 * Op het gedeelde scanaccount met personeelspas of gekozen naam
 * (pasVoorActie()): de opmerking of afhandeling komt op naam van die persoon.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/product_opmerkingen.php';

apiRequireLogin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = apiRequireWriteAccess();
    $body = readJsonBody();
    // Scanaccount: eerst wie het is (pas of naam), anders antwoord met pasNodig.
    pasVoorActie($user, $body);
    $door = (string) ($user['naam'] ?? '');
    $actie = (string) ($body['actie'] ?? '');
    if ($actie === 'afhandelen') {
        apiRequireScherm('taken-al');
        apiTry(fn() => handelProductOpmerkingAf((int) ($body['id'] ?? 0), (string) ($body['reactie'] ?? ''), $door));
    }
    apiRequireScherm('product-search');
    if ($actie === 'verwijderen') apiTry(fn() => verwijderProductOpmerking((int) ($body['id'] ?? 0), $door));
    apiTry(fn() => plaatsProductOpmerking((string) ($body['ean'] ?? ''), (string) ($body['soort'] ?? ''), (string) ($body['tekst'] ?? ''), $door));
}
if (isset($_GET['ean'])) {
    apiRequireScherm('product-search');
    apiTry(fn() => productOpmerkingenVoorProduct((string) $_GET['ean']));
}
apiRequireScherm('taken-al');
apiTry(fn() => productOpmerkingenTaken());
