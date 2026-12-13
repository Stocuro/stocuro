<?php
/**
 * Handleiding van de scanner (Zebra DS2278) lokaal bewaren, voor Beheer ->
 * Scanner instellen (v1.1.22), zie api/scanner_handleiding.php. Bewust niet
 * in de code (openbare repository, auteursrecht Zebra); opslag in
 * uploads/handleidingen/ (niet in git).
 */
declare(strict_types=1);

const SCANNER_HANDLEIDING_URL = 'https://www.zebra.com/content/dam/support-dam/en/documentation/unrestricted/guide/product/ds2278-prg-en.pdf';
const SCANNER_HANDLEIDING_MAX = 30 * 1024 * 1024;
// v1.1.24: per model (draadloos DS2278, bedraad DS2208) een eigen handleiding.
const SCANNER_HANDLEIDINGEN = [
    'ds2278' => SCANNER_HANDLEIDING_URL,
    'ds2208' => 'https://www.zebra.com/content/dam/support-dam/en/documentation/unrestricted/guide/product/ds2208-prg-en.pdf',
    // Quick start guides: koppelen, Enter na de scan, reset, piepjes en lampjes.
    'ds2278-qsg' => 'https://www.zebra.com/content/dam/support-dam/en/documentation/unrestricted/guide/product/ds2278-qsg-en.pdf',
    'ds2208-qsg' => 'https://www.zebra.com/content/dam/support-dam/en/documentation/unrestricted/guide/product/ds2208-qsg-en.pdf',
];

/** Geldig document (model, of model-qsg voor de quick start guide) of de standaard (ds2278). */
function scannerModel(?string $model): string {
    return is_string($model) && isset(SCANNER_HANDLEIDINGEN[$model]) ? $model : 'ds2278';
}

function scannerHandleidingPad(string $model = 'ds2278'): string { return __DIR__ . '/../uploads/handleidingen/zebra-' . scannerModel($model) . '.pdf'; }

/** Controleert dat $tmp een PDF is en zet hem op zijn plek (atomair). */
function bewaarScannerHandleiding(string $tmp, ?string $doel = null): array {
    $doel ??= scannerHandleidingPad();
    $grootte = (int) @filesize($tmp);
    $kop = (string) @file_get_contents($tmp, false, null, 0, 5);
    if ($grootte <= 0 || $grootte > SCANNER_HANDLEIDING_MAX || $kop !== '%PDF-') {
        @unlink($tmp);
        return ['success' => false, 'error' => 'Dit is geen (bruikbare) PDF.'];
    }
    $map = dirname($doel);
    if (!is_dir($map) && !@mkdir($map, 0775, true)) {
        @unlink($tmp);
        return ['success' => false, 'error' => 'De map uploads/handleidingen kan niet worden aangemaakt.'];
    }
    if (!@rename($tmp, $doel)) {
        // Andere schijf (tijdelijke map): dan kopiëren.
        $gekopieerd = @copy($tmp, $doel);
        @unlink($tmp);
        if (!$gekopieerd) return ['success' => false, 'error' => 'Opslaan mislukt.'];
    }
    @chmod($doel, 0644);
    return ['success' => true, 'grootte' => $grootte];
}

/** Downloadt de handleiding van zebra.com (vast adres, alleen https) en bewaart hem. */
function haalScannerHandleidingOp(?string $doel = null, string $model = 'ds2278'): array {
    $model = scannerModel($model);
    $doel ??= scannerHandleidingPad($model);
    @set_time_limit(120);
    $tmp = tempnam(sys_get_temp_dir(), 'hdl');
    $fh = fopen($tmp, 'wb');
    $ch = curl_init(SCANNER_HANDLEIDINGEN[$model]);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_USERAGENT => 'Mozilla/5.0 (Stocuro)',
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => fn($c, $totaal, $binnen) => $binnen > SCANNER_HANDLEIDING_MAX ? 1 : 0,
    ]);
    $ok = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $fout = curl_error($ch);
    curl_close($ch);
    fclose($fh);
    if ($ok === false || $code !== 200) {
        @unlink($tmp);
        return ['success' => false, 'error' => 'Ophalen bij Zebra lukt niet vanaf deze server (' . ($fout !== '' ? $fout : 'HTTP ' . $code) . '). Download de PDF op een ander apparaat en upload hem hier.'];
    }
    return bewaarScannerHandleiding($tmp, $doel);
}
