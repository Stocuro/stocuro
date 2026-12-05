<?php
/**
 * Productfoto's voor een lijst EAN's (v1.0.76): POST { eans: [..] } ->
 * { ean: dataURI } (alleen EAN's met een opgeslagen foto). Gebruikt door
 * Bestellingen (assets/js/app.js::showBestellingen()), waarvan de drie
 * databronnen zelf geen foto meesturen.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/voorraad.php';

apiRequireLogin();
$body = readJsonBody();
$eans = is_array($body['eans'] ?? null) ? array_slice(array_values(array_unique(array_map('strval', $body['eans']))), 0, 1000) : [];
apiTry(function () use ($eans) {
    if (!$eans) return [];
    $stmt = db()->prepare('SELECT ean, foto_data, foto_mime FROM artikelen WHERE foto_data IS NOT NULL AND ean IN (' . implode(',', array_fill(0, count($eans), '?')) . ')');
    $stmt->execute($eans);
    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $map[(string) $r['ean']] = artikelFotoUri($r);
    return $map;
});
