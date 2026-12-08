<?php
/**
 * Onbekend product verwijderen met alle scangegevens (v1.1.10), zie
 * includes/onbekend_verwijderen.php.
 * GET  ?ean=<ean>   -> voorbeeld: wat er verdwijnt
 * POST { ean }      -> verwijderen (back-up vooraf, één transactie)
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/onbekend_verwijderen.php';

$user = apiRequireLogin();
apiRequireScherm('onbekende-producten');
if (!empty($user['is_scanaccount'])) jsonResponse(['error' => 'Log in met je eigen account om producten te verwijderen.']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $schrijver = apiRequireWriteAccess();
    $body = readJsonBody();
    apiTry(fn() => verwijderOnbekendProduct((string) ($body['ean'] ?? ''), (string) $schrijver['naam']));
}
apiTry(fn() => onbekendVerwijderVoorbeeld((string) ($_GET['ean'] ?? '')));
