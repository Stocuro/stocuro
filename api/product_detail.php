<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/artikelen.php';
// GetProductDetail() roept getMinMaxAdviesOverzicht() aan
// (min/max-voorstel op de productpagina) -- hier vereist i.p.v. vanuit
// artikelen.php zelf, want minmax.php require_once't op zijn beurt
// artikelen.php al (zelfde reden als de toelichting bij getBestellersData()
// in includes/voorraad.php: een circulaire require vermijden).
require_once __DIR__ . '/../includes/minmax.php';
// GetTransactieHistorieVoorEanGeclusterd()
// staat in includes/transacties.php -- apart hier vereist (zelfde reden als
// minmax.php hierboven) omdat transacties.php op zijn beurt artikelen.php
// require't, dus vanuit artikelen.php zelf zou dit een circulaire require zijn.
require_once __DIR__ . '/../includes/transacties.php';

$ingelogd = apiRequireLogin();
apiRequireScherm('product-search');
$ean = $_GET['ean'] ?? '';
require_once __DIR__ . '/../includes/schap_leeg.php';
require_once __DIR__ . '/../includes/product_opmerkingen.php';
apiTry(function () use ($ean, $ingelogd) {
    $d = getProductDetail($ean);
    // "Schap leeg" bij bijvullen (v1.1.10): hoe vaak en hoe lang niet beschikbaar.
    if (!isset($d['error'])) $d['schapLeeg'] = schapLeegVoorProduct(normalizeEAN($ean));
    // Opmerkingen van laboranten (v1.1.11).
    if (!isset($d['error'])) $d['opmerkingen'] = productOpmerkingenVoorProduct(normalizeEAN($ean));
    // Patiëntgebonden bestellingen van dit product (v1.1.10); patiëntnummer niet voor gasten.
    if (!isset($d['error'])) {
        $st = db()->prepare("SELECT e.id, e.aanvraag_id, e.tijdstempel, e.ordernummer, e.patientnummer, e.procedure_type, e.specialist, e.besteller, e.status,
                                    COALESCE(e.aantal_aangevraagd, e.hoeveelheid) AS aantal,
                                    (SELECT COUNT(*) FROM eenmalige_bestelling_items i WHERE i.eenmalige_bestelling_id = e.id AND i.onbekend = 0) AS ontvangen
                             FROM eenmalige_bestellingen e WHERE e.ean = ? ORDER BY e.tijdstempel DESC LIMIT 20");
        $st->execute([normalizeEAN($ean)]);
        $gast = ($ingelogd['rol'] ?? '') === ROL_GAST; // gasten zien geen patiëntnummer
        $d['patientorders'] = array_map(fn($r) => ['id' => (int) $r['id'], 'aanvraagId' => $r['aanvraag_id'], 'datum' => $r['tijdstempel'],
            'ordernummer' => $r['ordernummer'],
            'patientnummer' => ($r['patientnummer'] ?? '') === '' ? null : ($gast ? '••••' : $r['patientnummer']),
            'procedure' => $r['procedure_type'], 'specialist' => $r['specialist'], 'besteller' => $r['besteller'], 'status' => $r['status'],
            'aantal' => (int) $r['aantal'], 'ontvangen' => (int) $r['ontvangen']], $st->fetchAll());
    }
    return $d;
});
