<?php
/**
 * Vervangt het Google Forms-formulier "Ontvangst scannen"
 * (migratieplan hoofdstuk 6). Verwacht JSON-body:
 *   { locatie: string, gs1_raw: string, opmerking?: string }
 * v1.1.39: { verdelen: true } in plaats van een locatie = automatisch
 * verdelen (eerst een voorstel, dan met { verdeling } boeken), en
 * { bevestig_geen_plek: true } om toch te boeken op een locatie waar een
 * product geen plek heeft. Zie includes/ontvangst_verdelen.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/transacties.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonResponse(['error' => 'Alleen POST toegestaan']);
}

// POST-only endpoint: apiRequireWriteAccess() dekt zowel "is ingelogd"
// als "mag schrijven" (blokkeert gast/alleen-lezen) in één aanroep.
$user = apiRequireWriteAccess();
apiRequireScherm('scan-ontvangst');

$body = readJsonBody();
$locatie = $body['locatie'] ?? '';
$gs1Raw = $body['gs1_raw'] ?? '';
$opmerking = $body['opmerking'] ?? '';
$verdelen = !empty($body['verdelen']) || $locatie === ONTVANGST_AUTOMATISCH;
if ($verdelen) $locatie = '';

if ((!$verdelen && $locatie === '') || trim($gs1Raw) === '') {
    http_response_code(400);
    jsonResponse(['error' => 'Locatie en minstens één GS1-scan zijn verplicht']);
}

// Personeelspas (verplicht op het gedeelde scanaccount), zie includes/scanaccount.php.
$gs1Raw = pasScanrondeToe($user, (string) $gs1Raw, $body);

apiTry(fn() => verwerkScan('Ontvangst', $locatie, $gs1Raw, [
    'opmerking' => $opmerking, 'gebruikerNaam' => $user['naam'],
    'omschrijvingen' => $body['omschrijvingen'] ?? [],
    'lotloos' => $body['lotloos'] ?? [],
    'lotInvoer' => $body['lot_invoer'] ?? [],
    'verdelen' => $verdelen,
    'verdeling' => is_array($body['verdeling'] ?? null) ? $body['verdeling'] : [],
    'controleerPlek' => true,
    'bevestigGeenPlek' => !empty($body['bevestig_geen_plek']),
]));
