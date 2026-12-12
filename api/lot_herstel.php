<?php
/**
 * Beheer -> Back-ups -> Lotnummers herstellen (v1.1.22, beheerder-only),
 * zie includes/lot_herstel.php.
 *
 * GET                          -> voorbeeld { herstel: [...], controleren: [...], boekingen }
 * POST { actie: 'uitvoeren' }  -> back-up maken en herstellen { lotten, boekingen, backup }
 * POST { actie: 'gecontroleerd', ean, lot } -> regel uit "zelf controleren" afvinken
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/lot_herstel.php';

$beheerder = apiRequireBeheerder();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = readJsonBody();
    if (($body['actie'] ?? '') === 'gecontroleerd') {
        apiTry(fn() => markeerLotGecontroleerd((string) ($body['ean'] ?? ''), (string) ($body['lot'] ?? ''), $beheerder['naam']));
    }
    if (($body['actie'] ?? '') !== 'uitvoeren') {
        apiTry(fn() => ['success' => false, 'error' => 'Onbekende actie']);
    }
    apiTry(function () use ($beheerder) {
        @set_time_limit(0);
        return voerLotHerstelUit($beheerder['naam']);
    });
}

apiTry(fn() => lotHerstelVoorstel());
