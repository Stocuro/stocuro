<?php
/**
 * V2 stap 1c: de kasten van een product op een locatie beheren
 * (productpagina -> Voorraad per locatie -> Kasten).
 *
 * POST { actie, ean, locatie, kast, min?, max? }
 *   toevoegen  : product krijgt deze kast erbij (min/max optioneel)
 *   bijwerken  : min/max van deze kast
 *   vast       : deze kast wordt de vaste kast
 *   verwijderen: kast vervalt voor dit product; voorraad gaat naar de vaste kast
 * Antwoord: { success, kasten } met de kasten na de wijziging.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/plekken.php';
require_once __DIR__ . '/../includes/ean.php';
require_once __DIR__ . '/../includes/audit.php';

$user = apiRequireLogin();
apiRequireScherm('product-search');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonResponse(['error' => 'Alleen POST']);
}
apiRequireWriteAccess();

$body = readJsonBody();
$actie = (string) ($body['actie'] ?? '');
$ean = normalizeEAN((string) ($body['ean'] ?? ''));
$locatie = (string) ($body['locatie'] ?? '');
$kast = trim((string) ($body['kast'] ?? ''));
$getal = fn($k) => (isset($body[$k]) && $body[$k] !== '' && $body[$k] !== null) ? max(0, (int) $body[$k]) : null;

apiTry(function () use ($actie, $ean, $locatie, $kast, $getal, $user) {
    if ($ean === '' || !plekLocatieHeeftKasten($locatie)) throw new RuntimeException('Onbekend product of onbekende locatie');
    if ($kast === '' || mb_strlen($kast) > 100) throw new RuntimeException('Vul een kastnaam in (maximaal 100 tekens)');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        switch ($actie) {
            case 'toevoegen':
            case 'bijwerken':
                $fout = kastPlekFout($ean, $locatie, $kast, $getal('min'), $getal('max'));
                if ($fout !== null) throw new RuntimeException($fout);
                zetKastPlek($ean, $locatie, $kast, $getal('min'), $getal('max'));
                break;
            case 'vast':
                maakVasteKast($ean, $locatie, $kast);
                break;
            case 'verwijderen':
                verwijderKastPlek($ean, $locatie, $kast, $user['naam']);
                break;
            default:
                throw new RuntimeException('Onbekende actie');
        }
        logAudit($user['naam'], 'kast_product_' . $actie, 'artikel', $ean, "$locatie – $kast");
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        plekCacheLegen();
        throw $e;
    }
    return ['success' => true, 'kasten' => plekKastenVan($ean, $locatie)];
});
