<?php
/**
 * Producten samenvoegen (v1.1.10), zie includes/samenvoegen.php.
 * GET  ?bron=<ean>&doel=<ean>   -> voorbeeld: wat er gaat gebeuren
 * POST { bron, doel }           -> samenvoegen (back-up vooraf, één transactie)
 * Optioneel doosStuks (GET en POST, v1.1.27): de EAN van de bron is een doos
 * van het doel met zoveel stuks (wordt de doos-EAN i.p.v. alternatieve barcode).
 * Zelfde rechten als een product bewerken; het scanaccount mag dit niet.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/samenvoegen.php';

$user = apiRequireLogin();
apiRequireScherm('product-search');
if (!empty($user['is_scanaccount'])) jsonResponse(['error' => 'Log in met je eigen account om producten samen te voegen.']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $schrijver = apiRequireWriteAccess();
    $body = readJsonBody();
    $doosStuks = isset($body['doosStuks']) && $body['doosStuks'] !== '' && $body['doosStuks'] !== null ? (int) $body['doosStuks'] : null;
    apiTry(fn() => voegArtikelSamen((string) ($body['bron'] ?? ''), (string) ($body['doel'] ?? ''), (string) $schrijver['naam'], $doosStuks));
}
$doosStuks = isset($_GET['doosStuks']) && $_GET['doosStuks'] !== '' ? (int) $_GET['doosStuks'] : null;
apiTry(fn() => samenvoegVoorbeeld((string) ($_GET['bron'] ?? ''), (string) ($_GET['doel'] ?? ''), $doosStuks));
