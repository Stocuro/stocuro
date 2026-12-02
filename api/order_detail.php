<?php
/**
 * Detail/bewerking van één reguliere order (orders getoond op
 * Actiecentrum/Overzicht/Open Orders moeten
 * klikbaar zijn naar een detailpagina met bewerkmogelijkheid) -- zelfde
 * scherm-recht als Open Orders zelf, want dit IS onderdeel van dat
 * scherm, alleen dieper.
 *
 * GET ?id=N   -> getOrderDetail()
 * GET ?ean=X  -> detail van de huidige open order voor dit EAN (voor
 *                links vanuit een plek die alleen het EAN kent, bijv. de
 *                orderstatus-badge op Overzicht) -- {error:...} als er
 *                geen open order voor dit EAN is.
 * POST { actie: 'bewerken', id, besteld, ontvangen, besteller, kanaal, opmerking }
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/orders.php';

$user = apiRequireLogin();
apiRequireScherm('open-orders');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    apiRequireWriteAccess();
    $body = readJsonBody();
    pasVoorActie($user, $body); // scanaccount: personeelspas verplicht
    if (($body['actie'] ?? '') === 'verwijderen') {
        apiTry(function () use ($body, $user) {
            $r = verwijderOrder((int) ($body['id'] ?? 0), (string) ($body['reden'] ?? ''), (string) ($body['toelichting'] ?? ''), $user['naam']);
            // "Niet leverbaar": desgewenst ook het product op Niet leverbaar
            // zetten (dan komt het niet terug op de bestellijst) -- alleen
            // met recht om producten te bewerken (niet het scanaccount).
            if ($r['success'] && ($body['reden'] ?? '') === 'niet_leverbaar' && !empty($body['product_niet_leverbaar'])) {
                $schermen = gebruikerSchermen((int) $user['id'], (bool) ($user['is_beheerder'] ?? false), false);
                if (in_array('product-search', $schermen, true) && !isScanaccount((int) $user['id'])) {
                    require_once __DIR__ . '/../includes/artikelen.php';
                    $s = setArtikelStatus((string) $r['ean'], 'Niet leverbaar', null, $user['naam']);
                    $r['productStatusGezet'] = !empty($s['success']);
                }
            }
            return $r;
        });
    }
    apiTry(fn() => updateOrder((int) ($body['id'] ?? 0), $body, $user['naam']));
} elseif (isset($_GET['ean'])) {
    apiTry(function () {
        $id = getOpenOrderIdVoorEan((string) $_GET['ean']);
        if ($id === null) return ['error' => 'Geen openstaande order voor dit product'];
        return getOrderDetail($id);
    });
} else {
    apiTry(fn() => getOrderDetail((int) ($_GET['id'] ?? 0)));
}
