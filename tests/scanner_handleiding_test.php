<?php
/**
 * Test (v1.1.22): handleiding van de scanner bewaren (includes/
 * scanner_handleiding.php). Alleen echte PDF's worden bewaard. Zonder
 * internet: het ophalen bij Zebra zelf wordt hier niet getest. Schrijft
 * alleen in de tijdelijke map en ruimt op.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/scanner_handleiding_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/scanner_handleiding.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$map = sys_get_temp_dir() . '/stocuro-hdl-test-' . bin2hex(random_bytes(4));
$doel = "$map/sub/test.pdf";
$maak = function (string $inhoud) { $f = tempnam(sys_get_temp_dir(), 'hdlt'); file_put_contents($f, $inhoud); return $f; };
try {
    $tmp = $maak("<html>Not found</html>");
    $r = bewaarScannerHandleiding($tmp, $doel);
    check('geen PDF (bijv. een foutpagina): geweigerd', $r['success'] === false && !file_exists($doel));
    check('...en het tijdelijke bestand is weg', !file_exists($tmp));
    $r = bewaarScannerHandleiding($maak(''), $doel);
    check('leeg bestand: geweigerd', $r['success'] === false && !file_exists($doel));
    $r = bewaarScannerHandleiding($maak("%PDF-1.4\n%test\n"), $doel);
    check('PDF: bewaard (map wordt aangemaakt)', $r['success'] === true && is_file($doel) && file_get_contents($doel, false, null, 0, 5) === '%PDF-');
    $r = bewaarScannerHandleiding($maak("%PDF-1.7\nnieuwer\n"), $doel);
    check('opnieuw: vervangt de vorige', $r['success'] === true && str_contains((string) file_get_contents($doel), 'nieuwer'));
    check('opslagplek in uploads/handleidingen (niet in git)', str_ends_with(scannerHandleidingPad(), '/uploads/handleidingen/zebra-ds2278.pdf'));
    check('vast Zebra-adres via https', str_starts_with(SCANNER_HANDLEIDING_URL, 'https://www.zebra.com/'));
    // v1.1.24: draadloos (ds2278) en bedraad (ds2208), elk een eigen bestand.
    check('bedraad model: eigen bestand', str_ends_with(scannerHandleidingPad('ds2208'), '/uploads/handleidingen/zebra-ds2208.pdf'));
    check('onbekend model valt terug op ds2278', scannerModel('../../etc/passwd') === 'ds2278' && scannerHandleidingPad('x') === scannerHandleidingPad());
    check('quick start guides: eigen bestanden', str_ends_with(scannerHandleidingPad('ds2278-qsg'), '/zebra-ds2278-qsg.pdf') && str_ends_with(scannerHandleidingPad('ds2208-qsg'), '/zebra-ds2208-qsg.pdf'));
    check('alle adressen vast en via https bij Zebra', count(array_filter(SCANNER_HANDLEIDINGEN, fn($u) => str_starts_with($u, 'https://www.zebra.com/'))) === count(SCANNER_HANDLEIDINGEN));
} finally {
    @unlink($doel); @rmdir("$map/sub"); @rmdir($map);
}
echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
