<?php
/**
 * Test (v1.1.31): tweestapsverificatie en de eigen QR-generator.
 * - TOTP tegen de testwaarden uit RFC 6238; tijdvenster; geen hergebruik.
 * - QR: Reed-Solomon, formaat- en versiebits tegen de QR-standaard, en elke
 *   gemaakte code wordt teruggelezen (eigen decoder hieronder).
 * - Inlogstap: instellen bij verplicht, code, herstelcode (eenmalig),
 *   onthouden apparaat, uit-modus, scanaccount.
 * Werkt met een eigen testaccount dat na afloop wordt verwijderd; de
 * instelling tweestap_modus wordt teruggezet.
 * Draaien: php tests/tweestap_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';
session_start(); // vóór enige uitvoer, anders kan PHP de sessie niet starten

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }

// --- TOTP (RFC 6238, bijlage B; SHA-1, laatste 6 cijfers)
$rfc = base32Codeer('12345678901234567890');
check('base32 heen en terug', base32Decodeer($rfc) === '12345678901234567890' && $rfc === 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');
$vectoren = [59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037'];
$alles = true;
foreach ($vectoren as $t => $code) $alles = $alles && totpCode($rfc, intdiv($t, 30)) === $code;
check('TOTP-codes gelijk aan RFC 6238', $alles);
$nu = 1800000000;
check('code van 30 s geleden en 30 s vooruit geldig', totpControleer($rfc, totpCode($rfc, intdiv($nu, 30) - 1), null, $nu) !== null && totpControleer($rfc, totpCode($rfc, intdiv($nu, 30) + 1), null, $nu) !== null);
check('code van 2 minuten geleden ongeldig', totpControleer($rfc, totpCode($rfc, intdiv($nu, 30) - 4), null, $nu) === null);
$stap = totpControleer($rfc, totpCode($rfc, intdiv($nu, 30)), null, $nu);
check('dezelfde code niet twee keer', $stap !== null && totpControleer($rfc, totpCode($rfc, intdiv($nu, 30)), $stap, $nu) === null);
check('code met spatie geaccepteerd, 5 cijfers niet', totpControleer($rfc, substr_replace(totpCode($rfc, intdiv($nu, 30)), ' ', 3, 0), null, $nu) !== null && totpControleer($rfc, '12345', null, $nu) === null);
check('nieuw geheim: 32 tekens base32 (160 bits)', (bool) preg_match('/^[A-Z2-7]{32}$/', nieuwTotpGeheim()));

// --- QR tegen de standaard
$hello = [32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17]; // "HELLO WORLD" 1-M
check('Reed-Solomon gelijk aan het voorbeeld uit de standaard', qrReedSolomon($hello, 10) === [196, 35, 39, 119, 235, 215, 231, 226, 93, 23]);
check('formaatbits M, masker 0 = 101010000010010', str_pad(decbin(qrFormaatBits(0)), 15, '0', STR_PAD_LEFT) === '101010000010010');
check('formaatbits M, masker 5 = 100000011001110', str_pad(decbin(qrFormaatBits(5)), 15, '0', STR_PAD_LEFT) === '100000011001110');
check('versiebits versie 7 = 000111110010010100', str_pad(decbin(qrVersieBits(7)), 18, '0', STR_PAD_LEFT) === '000111110010010100');

/** Leest een QR-matrix terug (alleen wat qrMatrix maakt: byte-modus, M). */
function qrLees(array $m): ?string {
    $n = count($m); $versie = intdiv($n - 17, 4);
    // Formaat (kopie rond de zoeker linksboven).
    $b = 0;
    $bit = function (int $i) use ($m): int {
        if ($i <= 5) return (int) $m[$i][8];
        return (int) match ($i) { 6 => $m[7][8], 7 => $m[8][8], 8 => $m[8][7], default => $m[8][14 - $i] };
    };
    for ($i = 0; $i < 15; $i++) $b |= $bit($i) << $i;
    $masker = null;
    for ($k = 0; $k < 8; $k++) if (qrFormaatBits($k) === $b) $masker = $k;
    if ($masker === null) return null;
    // Functiemodules opnieuw bepalen door een lege code van dezelfde versie te tekenen.
    $functie = array_fill(0, $n, array_fill(0, $n, false));
    $zet = function ($x, $y) use (&$functie) { $functie[$y][$x] = true; };
    for ($i = 0; $i < $n; $i++) { $zet(6, $i); $zet($i, 6); }
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
        $x = $cx + $dx; $y = $cy + $dy; if ($x >= 0 && $y >= 0 && $x < $n && $y < $n) $zet($x, $y);
    }
    $pos = QR_UITLIJNING[$versie]; $l = count($pos) - 1;
    foreach ($pos as $i => $px) foreach ($pos as $j => $py) {
        if (($i === 0 && $j === 0) || ($i === 0 && $j === $l) || ($i === $l && $j === 0)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $zet($px + $dx, $py + $dy);
    }
    for ($i = 0; $i < 9; $i++) { $zet(8, $i); $zet($i, 8); }
    for ($i = 0; $i < 8; $i++) { $zet($n - 1 - $i, 8); $zet(8, $n - 1 - $i); }
    if ($versie >= 7) for ($i = 0; $i < 18; $i++) { $a = $n - 11 + $i % 3; $bb = intdiv($i, 3); $zet($a, $bb); $zet($bb, $a); }
    $bits = '';
    for ($r = $n - 1; $r >= 1; $r -= 2) {
        if ($r === 6) $r = 5;
        for ($v = 0; $v < $n; $v++) for ($j = 0; $j < 2; $j++) {
            $x = $r - $j; $y = ((($r + 1) & 2) === 0) ? $n - 1 - $v : $v;
            if ($functie[$y][$x]) continue;
            $om = match ($masker) { 0 => ($x + $y) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, 5 => $x * $y % 2 + $x * $y % 3 === 0,
                6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0, 7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0 };
            $bits .= ($m[$y][$x] xor $om) ? '1' : '0';
        }
    }
    [$totaal, $ec, $groepen] = QR_VERSIES_M[$versie];
    $cw = array_map('bindec', str_split(substr($bits, 0, $totaal * 8), 8));
    $blokken = [];
    foreach ($groepen as [$aantal, $per]) for ($i = 0; $i < $aantal; $i++) $blokken[] = $per;
    $data = array_fill(0, count($blokken), []); $p = 0;
    for ($i = 0; $i < max($blokken); $i++) foreach ($blokken as $k => $per) if ($i < $per) $data[$k][] = $cw[$p++];
    $ecc = array_fill(0, count($blokken), []);
    for ($i = 0; $i < $ec; $i++) foreach ($blokken as $k => $per) $ecc[$k][] = $cw[$p++];
    foreach ($data as $k => $d) if (qrReedSolomon($d, $ec) !== $ecc[$k]) return null;
    $stroom = '';
    foreach (array_merge(...$data) as $c) $stroom .= str_pad(decbin($c), 8, '0', STR_PAD_LEFT);
    if (substr($stroom, 0, 4) !== '0100') return null;
    $tb = $versie <= 9 ? 8 : 16;
    $len = bindec(substr($stroom, 4, $tb)); $uit = '';
    for ($i = 0; $i < $len; $i++) $uit .= chr(bindec(substr($stroom, 4 + $tb + 8 * $i, 8)));
    return $uit;
}
$alleGoed = true; $versies = [];
foreach (['a', 'Stocuro', str_repeat('x', 60), totpLink(nieuwTotpGeheim(), 'iemand@example.org'), totpLink(nieuwTotpGeheim(), str_repeat('lange.naam', 8) . '@example.org'), str_repeat('9', 200)] as $tekst) {
    foreach ([null, 0, 3, 6] as $masker) {
        $m = qrMatrix($tekst, $masker);
        $versies[(count($m) - 17) / 4] = true;
        if (qrLees($m) !== $tekst) { $alleGoed = false; echo "    teruglezen mislukt: versie " . ((count($m) - 17) / 4) . ", masker " . var_export($masker, true) . "\n"; }
    }
}
check('QR-codes worden correct teruggelezen (versies ' . implode(', ', array_keys($versies)) . ')', $alleGoed && count($versies) >= 4);
check('QR als SVG', str_starts_with(qrSvg('test'), '<svg') && str_contains(qrSvg('test'), '<path d="M'));
$te = false; try { qrMatrix(str_repeat('x', 300)); } catch (InvalidArgumentException $e) { $te = true; }
check('te lange tekst: nette fout', $te);

// --- Herstelcodes
[$codes, $json] = nieuweHerstelcodes();
check('8 herstelcodes xxxx-xxxx, alleen hashes bewaard', count($codes) === 8 && preg_match('/^[a-z2-9]{4}-[a-z2-9]{4}$/', $codes[0]) && !str_contains($json, str_replace('-', '', $codes[0])));

// --- Inlogstap met een testaccount
$pdo = db();
$modusVoor = $pdo->query("SELECT waarde FROM app_instellingen WHERE sleutel = 'tweestap_modus'")->fetchColumn();
$email = 'tweestap-test-' . bin2hex(random_bytes(4));
$_SESSION = [];
$id = 0;
try {
    $pdo->prepare("INSERT INTO users (naam, email, wachtwoord_hash, rol, is_beheerder, is_scanaccount, actief) VALUES ('TEST tweestap', ?, ?, 'laborant', 0, 0, 1)")
        ->execute([$email, password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
    $id = (int) $pdo->lastInsertId();
    $user = ['id' => $id, 'naam' => 'TEST tweestap', 'email' => $email, 'is_beheerder' => 0, 'is_scanaccount' => 0];
    $zetModus = fn(string $m) => $pdo->prepare("INSERT INTO app_instellingen (sleutel, waarde) VALUES ('tweestap_modus', ?) ON DUPLICATE KEY UPDATE waarde = VALUES(waarde)")->execute([$m]);

    $zetModus('uit');
    check('uit: geen code', tweestapNaWachtwoord($user) === null);
    $zetModus('optioneel');
    check('optioneel en niet ingesteld: geen code', tweestapNaWachtwoord($user) === null);
    $zetModus('beheerders');
    check('verplicht voor beheerders: laborant zonder code', tweestapNaWachtwoord($user) === null);
    check('...beheerder wel verplicht, scanaccount nooit', tweestapVerplicht(['is_beheerder' => 1]) && !tweestapVerplicht(['is_beheerder' => 1, 'is_scanaccount' => 1]));
    $zetModus('iedereen');
    $r = tweestapNaWachtwoord($user);
    check('verplicht en nog niet ingesteld: eerst instellen, met QR-code', ($r['tweestap'] ?? '') === 'instellen' && str_starts_with((string) $r['qrSvg'], '<svg') && ($_SESSION['tweestap']['stap'] ?? '') === 'instellen');
    $geheim = $_SESSION['tweestap']['geheim'];
    check('sleutel in groepjes van 4 getoond', $r['geheim'] === trim(chunk_split($geheim, 4, ' ')));
    $r = tweestapVoltooiLogin('000000' === totpCode($geheim, intdiv(time(), 30)) ? '111111' : '000000', false);
    check('verkeerde code: geweigerd, met aantal pogingen', empty($r['success']) && str_contains((string) $r['error'], 'klopt niet'));
    $r = tweestapVoltooiLogin(totpCode($geheim, intdiv(time(), 30)), false);
    $u = tweestapGebruiker($id);
    // Het testaccount heeft geen licentie: na de code stopt voltooiLogin() daar. De code zelf is dan geaccepteerd.
    check('goede eerste code: tweestapsverificatie aan, 8 herstelcodes', (int) $u['totp_actief'] === 1 && $u['totp_geheim'] === $geheim && aantalHerstelcodes($u['totp_herstelcodes']) === 8 && str_contains((string) ($r['error'] ?? ''), 'Licentie'));

    unset($_SESSION['tweestap']);
    $r = tweestapNaWachtwoord($user);
    check('daarna: code gevraagd', ($r['tweestap'] ?? '') === 'code' && !isset($r['qrSvg']));
    $pdo->prepare('UPDATE users SET totp_laatste_stap = NULL WHERE id = ?')->execute([$id]);
    tweestapVoltooiLogin(totpCode($geheim, intdiv(time(), 30)), false);
    check('code geaccepteerd en tijdstap vastgelegd', (int) tweestapGebruiker($id)['totp_laatste_stap'] >= intdiv(time(), 30) - 1);
    tweestapNaWachtwoord($user);
    $r = tweestapVoltooiLogin(totpCode($geheim, (int) tweestapGebruiker($id)['totp_laatste_stap']), false);
    check('dezelfde code nog eens: geweigerd', str_contains((string) ($r['error'] ?? ''), 'klopt niet'));

    // Herstelcode (eenmalig).
    [$codes, $hashes] = nieuweHerstelcodes();
    $pdo->prepare('UPDATE users SET totp_herstelcodes = ? WHERE id = ?')->execute([$hashes, $id]);
    tweestapNaWachtwoord($user);
    $r = tweestapVoltooiLogin(strtoupper($codes[2]), false);
    check('herstelcode werkt (hoofdletters mag), daarna 7 over', str_contains((string) ($r['error'] ?? ''), 'Licentie') && aantalHerstelcodes(tweestapGebruiker($id)['totp_herstelcodes']) === 7);
    tweestapNaWachtwoord($user);
    $r = tweestapVoltooiLogin($codes[2], false);
    check('dezelfde herstelcode nog eens: geweigerd', str_contains((string) ($r['error'] ?? ''), 'klopt niet'));

    // Te veel pogingen.
    tweestapNaWachtwoord($user);
    for ($i = 0; $i < TWEESTAP_MAX_POGINGEN; $i++) $r = tweestapVoltooiLogin('abc', false);
    check('na ' . TWEESTAP_MAX_POGINGEN . ' verkeerde pogingen: opnieuw inloggen', !empty($r['opnieuw']) && !isset($_SESSION['tweestap']));
    $r = tweestapVoltooiLogin(totpCode($geheim, intdiv(time(), 30) + 1), false);
    check('...en dan helpt ook een goede code niet meer', !empty($r['opnieuw']));
    $pdo->prepare('DELETE FROM login_pogingen WHERE account = ?')->execute([$email]);

    // Onthouden apparaat.
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO vertrouwde_apparaten (gebruiker_id, token_hash, verloopt_op) VALUES (?, ?, NOW() + INTERVAL 30 DAY)')->execute([$id, hash('sha256', $token)]);
    $_COOKIE[TWEESTAP_APPARAAT_COOKIE] = $token;
    check('onthouden apparaat: geen code', tweestapNaWachtwoord($user) === null);
    $_COOKIE[TWEESTAP_APPARAAT_COOKIE] = bin2hex(random_bytes(32));
    check('ander apparaat: wel een code', (tweestapNaWachtwoord($user)['tweestap'] ?? '') === 'code');
    $_COOKIE[TWEESTAP_APPARAAT_COOKIE] = $token;
    check('apparaat van iemand anders telt niet', !apparaatVertrouwd($id + 100000));
    vergeetApparaten($id);
    check('na vergeten (bijv. nieuw wachtwoord): weer een code', (tweestapNaWachtwoord($user)['tweestap'] ?? '') === 'code');
    $pdo->prepare('INSERT INTO vertrouwde_apparaten (gebruiker_id, token_hash, verloopt_op) VALUES (?, ?, NOW() - INTERVAL 1 DAY)')->execute([$id, hash('sha256', $token)]);
    check('verlopen apparaat: weer een code', (tweestapNaWachtwoord($user)['tweestap'] ?? '') === 'code');
    unset($_COOKIE[TWEESTAP_APPARAAT_COOKIE]);

    // Uitzetten / reset.
    $zetModus('optioneel');
    check('zelf uitzetten met een foute code: geweigerd', empty(tweestapUitzetten($user, '000000' === totpCode($geheim, intdiv(time(), 30)) ? '111111' : '000000')['success']));
    $zetModus('iedereen');
    check('uitzetten terwijl het verplicht is: geweigerd', empty(tweestapUitzetten($user, totpCode($geheim, intdiv(time(), 30)))['success']));
    $r = tweestapResetDoorBeheerder($id, 'test');
    $u = tweestapGebruiker($id);
    check('reset door beheerder: alles gewist', !empty($r['success']) && (int) $u['totp_actief'] === 0 && $u['totp_geheim'] === null && $u['totp_herstelcodes'] === null);
    check('...en bij verplicht: volgende keer weer instellen', (tweestapNaWachtwoord($user)['tweestap'] ?? '') === 'instellen');

    // Instellen via het profiel.
    $zetModus('optioneel');
    $s = tweestapInstellenStart($user);
    $g = str_replace(' ', '', (string) $s['geheim']);
    check('profiel: instellen geeft QR-code en sleutel', !empty($s['success']) && str_starts_with((string) $s['qrSvg'], '<svg') && strlen($g) === 32);
    check('profiel: foute code weigert', empty(tweestapInstellenBevestig($user, '12345')['success']) && (int) tweestapGebruiker($id)['totp_actief'] === 0);
    $r = tweestapInstellenBevestig($user, totpCode($g, intdiv(time(), 30)));
    check('profiel: goede code zet het aan, geeft 8 herstelcodes', !empty($r['success']) && count($r['herstelcodes']) === 8 && (int) tweestapGebruiker($id)['totp_actief'] === 1);
    $st = tweestapStatus($user);
    check('status klopt', $st['actief'] && !$st['verplicht'] && $st['herstelcodes'] === 8 && $st['modus'] === 'optioneel');
    $zetModus('uit');
    check('instelling uit: ook met tweestapsverificatie geen code', tweestapNaWachtwoord($user) === null);
    check('scanaccount: nooit een code', tweestapNaWachtwoord(['id' => $id, 'is_scanaccount' => 1]) === null);
} finally {
    if ($modusVoor !== false) $pdo->prepare("UPDATE app_instellingen SET waarde = ? WHERE sleutel = 'tweestap_modus'")->execute([$modusVoor]);
    $pdo->prepare('DELETE FROM vertrouwde_apparaten WHERE gebruiker_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM users WHERE id = ? AND email = ?')->execute([$id, $email]);
    $pdo->prepare('DELETE FROM login_pogingen WHERE account = ?')->execute([$email]);
    $pdo->prepare("DELETE FROM audit_log WHERE gebruiker_naam IN ('TEST tweestap', 'test') AND actie LIKE 'tweestap%'")->execute();
}
check('opgeruimd: testaccount weg, instelling terug', (int) $pdo->query('SELECT COUNT(*) FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn() === 0
    && $pdo->query("SELECT waarde FROM app_instellingen WHERE sleutel = 'tweestap_modus'")->fetchColumn() === $modusVoor);

echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
