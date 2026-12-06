<?php
/**
 * Inventarisatie (Beheerder-takenscherm), zie includes/inventarisatie.php.
 *
 * GET  ?locatie=..            -> kastlocatie-keuzelijst voor die locatie
 *      (eigen kopie van api/telling.php?actie=kastlocaties, omdat die het
 *      Laborant-scherm vereist en de inventarisatie op Beheerder staat)
 * POST { actie: 'voorbeeld', locatie, kastlocatie, gs1_raw, omschrijvingen? }
 *      -> wat er zou veranderen, slaat niets op
 * POST { actie: 'verwerk', locatie, kastlocatie, gs1_raw, omschrijvingen?,
 *        lot_invoer?, max: {ean: n}, min: {ean: n}, weghalen: [ean],
 *        verhuizen: [ean] }   (verhuizen: producten uit een andere kast
 *        die naar deze kast verhuizen i.p.v. bijgeteld te worden)
 *      -> slaat kastlocatie/max op en boekt de voorraad
 * Beide POST's: aanvullen: true = aanvullen op een eerdere inventarisatie
 * van deze kast (zie includes/inventarisatie.php).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/inventarisatie.php';

$user = apiRequireLogin();
apiRequireScherm('taken-beheerder');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $locatie = (string) ($_GET['locatie'] ?? '');
    if ($locatie === '') {
        http_response_code(400);
        jsonResponse(['error' => 'Locatie is verplicht']);
    }
    apiTry(fn() => kastlocatiesVoorLocatie($locatie, true)); // een kar zelf is geen kast om te vullen, alleen zijn laden
}
apiRequireWriteAccess();

$body = readJsonBody();
$locatie = (string) ($body['locatie'] ?? '');
$kastlocatie = isset($body['kastlocatie']) ? (string) $body['kastlocatie'] : null;
$gs1Raw = (string) ($body['gs1_raw'] ?? '');
$omschrijvingen = is_array($body['omschrijvingen'] ?? null) ? $body['omschrijvingen'] : [];
$aanvullen = !empty($body['aanvullen']);

if ($locatie === '' || trim($gs1Raw) === '') {
    http_response_code(400);
    jsonResponse(['error' => 'Locatie en minstens één scan zijn verplicht']);
}

if (($body['actie'] ?? '') === 'verwerk') {
    // Personeelspas (verplicht op het gedeelde scanaccount), zie includes/scanaccount.php.
    $gs1Raw = pasScanrondeToe($user, $gs1Raw, $body);
    $max = is_array($body['max'] ?? null) ? $body['max'] : [];
    $weghalen = is_array($body['weghalen'] ?? null) ? array_values($body['weghalen']) : [];
    $lotInvoer = is_array($body['lot_invoer'] ?? null) ? $body['lot_invoer'] : [];
    $min = is_array($body['min'] ?? null) ? $body['min'] : [];
    $verhuizen = is_array($body['verhuizen'] ?? null) ? array_values($body['verhuizen']) : [];
    apiTry(fn() => verwerkInventarisatie($locatie, $kastlocatie, $gs1Raw, $user['naam'], $omschrijvingen, $lotInvoer, $max, $weghalen, $min, $aanvullen, $verhuizen));
}

// Voorbeeld boekt niets: pas niet afdwingen, alleen pasregels eruit halen.
apiTry(fn() => inventarisatieVoorbeeld($locatie, $kastlocatie, verwijderPasRegels($gs1Raw), $omschrijvingen, $aanvullen));
