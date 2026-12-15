<?php
/**
 * Beheerder-takenoverzicht: onbekende scans + onvolledige
 * productgegevens, beide afgeleid, zie includes/taken.php::getTakenBeheerder().
 * Alleen lezen -- "afronden" gebeurt op de Admin-schermen "Onbekende
 * Producten" resp. de productpagina zelf.
 *
 * GET -> { onbekendeScans: [...], onvolledigeProducten: [...], lotViaDoos: [...], totaal }
 * POST (v1.1.37) { actie: 'lot_via_doos_aan' | 'lot_via_doos_negeren', ean }
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/taken.php';

$user = apiRequireLogin();
apiRequireScherm('taken-beheerder');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Zelfde rechten als de lotregistratie op de productpagina.
    apiRequireWriteAccess();
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $ean = (string) ($body['ean'] ?? '');
    $actie = (string) ($body['actie'] ?? '');
    if ($actie === 'lot_via_doos_aan') {
        // Alleen als het voorstel nog geldt en "klaar" is (doos-EAN, stuks per doos, doosscan met lot).
        $voorstel = array_values(array_filter(getLotViaDoosVoorstellen(), fn($v) => $v['ean'] === normalizeEAN($ean)))[0] ?? null;
        if ($voorstel === null || $voorstel['soort'] !== 'klaar') jsonResponse(['success' => false, 'error' => 'Dit voorstel geldt niet (meer). Stel de lotregistratie in op de productpagina.']);
        apiTry(fn() => setArtikelLotTracking($ean, 'via_doos', $user['naam']));
    }
    if ($actie === 'lot_via_doos_negeren') apiTry(fn() => lotViaDoosNegeer($ean, $user['naam']));
    http_response_code(400);
    jsonResponse(['success' => false, 'error' => 'Onbekende actie']);
}
apiTry(fn() => getTakenBeheerder());
