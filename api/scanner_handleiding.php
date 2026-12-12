<?php
/**
 * Handleiding van de scanner (Zebra DS2278) lokaal bewaren en tonen, voor
 * Beheer -> Scanner instellen (v1.1.22).
 *
 * De PDF zit bewust NIET in de code (de repository is openbaar en de
 * handleiding is van Zebra): elke installatie haalt hem zelf op of krijgt
 * hem geüpload. Opslag: uploads/handleidingen/ (niet in git).
 *
 * GET  ?info                    -> { aanwezig, grootte, datum }   (ingelogd)
 * GET                           -> de PDF zelf, inline             (ingelogd)
 * POST { actie: 'ophalen' }     -> downloaden van zebra.com        (beheerder)
 * POST multipart 'bestand' (?actie=upload) -> PDF uploaden         (beheerder)
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/scanner_handleiding.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $beheerder = apiRequireBeheerder();
    if (($_GET['actie'] ?? '') === 'upload') {
        apiTry(function () use ($beheerder) {
            $f = $_FILES['bestand'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['success' => false, 'error' => 'Geen bestand ontvangen (of groter dan deze server toestaat: ' . ini_get('upload_max_filesize') . ').'];
            $tmp = tempnam(sys_get_temp_dir(), 'hdl');
            if (!move_uploaded_file($f['tmp_name'], $tmp)) return ['success' => false, 'error' => 'Uploaden mislukt.'];
            $r = bewaarScannerHandleiding($tmp);
            if ($r['success']) logAudit($beheerder['naam'], 'scannerhandleiding', 'bestand', 'zebra-ds2278.pdf', 'geüpload, ' . $r['grootte'] . ' bytes');
            return $r;
        });
    }
    $body = readJsonBody();
    if (($body['actie'] ?? '') !== 'ophalen') apiTry(fn() => ['success' => false, 'error' => 'Onbekende actie']);
    apiTry(function () use ($beheerder) {
        $r = haalScannerHandleidingOp();
        if ($r['success']) logAudit($beheerder['naam'], 'scannerhandleiding', 'bestand', 'zebra-ds2278.pdf', 'opgehaald bij Zebra, ' . $r['grootte'] . ' bytes');
        return $r;
    });
}

apiRequireLogin();
$pad = scannerHandleidingPad();
if (isset($_GET['info'])) {
    apiTry(fn() => is_file($pad)
        ? ['aanwezig' => true, 'grootte' => filesize($pad), 'datum' => date('Y-m-d H:i', (int) filemtime($pad))]
        : ['aanwezig' => false]);
}
if (!is_file($pad)) {
    http_response_code(404);
    jsonResponse(['error' => 'De handleiding is nog niet in Stocuro opgeslagen.']);
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="zebra-ds2278-handleiding.pdf"');
header('Content-Length: ' . filesize($pad));
header('X-Content-Type-Options: nosniff');
readfile($pad);
exit;
