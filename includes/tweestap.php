<?php
/**
 * Tweestapsverificatie (v1.1.31, migratie 075, GitHub-issue #21).
 *
 * Na het wachtwoord een code van 6 cijfers uit een authenticator-app
 * (Microsoft Authenticator, Google Authenticator, Authy, ...). Open TOTP-
 * standaard (RFC 6238): 30 seconden per code, SHA-1, 6 cijfers. Geen
 * koppeling met een aanbieder, geen sms, geen pushmeldingen.
 *
 * Instelling (Gebruikers, alleen beheerder), app_instellingen.tweestap_modus:
 *   'uit'        -- niemand krijgt een code gevraagd (standaard);
 *   'optioneel'  -- wie het zelf aanzet (Mijn profiel), krijgt een code gevraagd;
 *   'beheerders' -- verplicht voor beheerders, optioneel voor anderen;
 *   'iedereen'   -- verplicht voor elk persoonlijk account.
 * Het gedeelde scanaccount krijgt nooit een code gevraagd (het is van
 * niemand); online hoort dat uitgeschakeld te zijn.
 *
 * Wie verplicht is maar nog niets heeft ingesteld, stelt het direct na het
 * wachtwoord in, op het inlogscherm (QR-code), en is pas daarna ingelogd.
 *
 * Een apparaat kan na een geldige code 30 dagen onthouden worden (cookie
 * met een willekeurig token, in de database alleen de hash). Een nieuw
 * wachtwoord, een reset door een beheerder of het account op inactief
 * zetten, vergeet al die apparaten.
 *
 * Herstelcodes: 8 eenmalige codes bij het instellen (alleen de hash wordt
 * bewaard), voor als de telefoon kwijt is. Een beheerder kan de
 * tweestapsverificatie van een collega resetten (Gebruikers).
 *
 * Inlogstappen staan tussen wachtwoord en code in $_SESSION['tweestap']
 * (gebruiker, stap 'code' of 'instellen', tijd, pogingen); pas na de code
 * komt $_SESSION['user'] (voltooiLogin() in includes/auth.php).
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/qrcode.php';

const TWEESTAP_MODI = ['uit', 'optioneel', 'beheerders', 'iedereen'];
const TWEESTAP_APPARAAT_DAGEN = 30;
const TWEESTAP_APPARAAT_COOKIE = 'stocuro_apparaat';
const TWEESTAP_MAX_POGINGEN = 5;
const TWEESTAP_STAP_SECONDEN = 600; // 10 minuten om de code in te voeren
const TWEESTAP_UITGEVER = 'Stocuro';

function tweestapModus(): string {
    try {
        $st = db()->prepare("SELECT waarde FROM app_instellingen WHERE sleutel = 'tweestap_modus'");
        $st->execute();
        $w = (string) $st->fetchColumn();
        return in_array($w, TWEESTAP_MODI, true) ? $w : 'uit';
    } catch (Throwable $e) {
        return 'uit'; // migratie 075 nog niet gedraaid
    }
}

function zetTweestapModus(string $modus, string $door): array {
    if (!in_array($modus, TWEESTAP_MODI, true)) return ['success' => false, 'error' => 'Onbekende instelling'];
    db()->prepare("INSERT INTO app_instellingen (sleutel, waarde) VALUES ('tweestap_modus', :w) ON DUPLICATE KEY UPDATE waarde = VALUES(waarde)")
        ->execute([':w' => $modus]);
    logAudit($door, 'tweestap_modus', 'instelling', 'tweestap_modus', $modus);
    return ['success' => true, 'modus' => $modus];
}

/** Moet deze gebruiker tweestapsverificatie hebben (verplicht door de instelling)? */
function tweestapVerplicht(array $user, ?string $modus = null): bool {
    if (!empty($user['is_scanaccount'])) return false;
    $modus ??= tweestapModus();
    return $modus === 'iedereen' || ($modus === 'beheerders' && !empty($user['is_beheerder']));
}

/** Gegevens van één gebruiker voor tweestapsverificatie. */
function tweestapGebruiker(int $id): ?array {
    $st = db()->prepare('SELECT id, naam, email, is_beheerder, is_scanaccount, actief, totp_geheim, totp_actief, totp_laatste_stap, totp_herstelcodes, totp_ingesteld_op FROM users WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

// ---------------------------------------------------------------------
// TOTP (RFC 6238)
// ---------------------------------------------------------------------

function base32Codeer(string $bytes): string {
    $alfabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bytes) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $uit = '';
    foreach (str_split($bits, 5) as $stuk) $uit .= $alfabet[bindec(str_pad($stuk, 5, '0'))];
    return $uit;
}

function base32Decodeer(string $tekst): string {
    $alfabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $tekst = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $tekst));
    $bits = '';
    foreach (str_split($tekst) as $c) $bits .= str_pad(decbin(strpos($alfabet, $c)), 5, '0', STR_PAD_LEFT);
    $uit = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $uit .= chr(bindec($byte));
    return $uit;
}

/** Nieuw geheim: 20 willekeurige bytes (160 bits), als base32 (32 tekens). */
function nieuwTotpGeheim(): string {
    return base32Codeer(random_bytes(20));
}

/** De code van 6 cijfers voor tijdstap $stap (= floor(unixtijd / 30)). */
function totpCode(string $geheimBase32, int $stap): string {
    $hash = hash_hmac('sha1', pack('J', $stap), base32Decodeer($geheimBase32), true);
    $o = ord($hash[19]) & 0x0F;
    $getal = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string) ($getal % 1000000), 6, '0', STR_PAD_LEFT);
}

/**
 * Controleert een code: de huidige tijdstap en één ervoor/erna (klok van de
 * telefoon mag 30 seconden afwijken). Geeft de gebruikte stap terug, of null.
 * $laatsteStap: een stap die al gebruikt is, mag niet nog eens (geen hergebruik).
 */
function totpControleer(string $geheim, string $code, ?int $laatsteStap = null, ?int $nu = null): ?int {
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) return null;
    $stap = intdiv($nu ?? time(), 30);
    foreach ([0, -1, 1] as $d) {
        $s = $stap + $d;
        if ($laatsteStap !== null && $s <= $laatsteStap) continue;
        if (hash_equals(totpCode($geheim, $s), $code)) return $s;
    }
    return null;
}

/** otpauth://-link voor de QR-code (Microsoft Authenticator e.d.). */
function totpLink(string $geheim, string $account): string {
    $label = rawurlencode(TWEESTAP_UITGEVER . ':' . $account);
    return 'otpauth://totp/' . $label . '?secret=' . $geheim . '&issuer=' . rawurlencode(TWEESTAP_UITGEVER) . '&algorithm=SHA1&digits=6&period=30';
}

/** Wat het scherm nodig heeft om een nieuw geheim in te stellen. */
function totpInstelGegevens(string $geheim, string $account): array {
    return ['geheim' => trim(chunk_split($geheim, 4, ' ')), 'qrSvg' => qrSvg(totpLink($geheim, $account), 5)];
}

// ---------------------------------------------------------------------
// Herstelcodes
// ---------------------------------------------------------------------

/** 8 nieuwe herstelcodes (xxxx-xxxx); geeft [leesbaar, json met hashes]. */
function nieuweHerstelcodes(): array {
    $alfabet = 'abcdefghjkmnpqrstuvwxyz23456789'; // geen 0/o/1/l/i
    $codes = [];
    for ($i = 0; $i < 8; $i++) {
        $c = '';
        for ($j = 0; $j < 8; $j++) $c .= $alfabet[random_int(0, strlen($alfabet) - 1)];
        $codes[] = substr($c, 0, 4) . '-' . substr($c, 4);
    }
    return [$codes, json_encode(array_map(fn($c) => password_hash(str_replace('-', '', $c), PASSWORD_DEFAULT), $codes))];
}

/** Gebruikt een herstelcode (eenmalig). True als hij klopte. */
function gebruikHerstelcode(int $gebruikerId, string $invoer): bool {
    $u = tweestapGebruiker($gebruikerId);
    $schoon = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $invoer));
    if (!$u || strlen($schoon) !== 8) return false;
    $hashes = json_decode((string) $u['totp_herstelcodes'], true) ?: [];
    foreach ($hashes as $i => $h) {
        if (password_verify($schoon, $h)) {
            unset($hashes[$i]);
            db()->prepare('UPDATE users SET totp_herstelcodes = ? WHERE id = ?')->execute([json_encode(array_values($hashes)), $gebruikerId]);
            return true;
        }
    }
    return false;
}

function aantalHerstelcodes(?string $json): int {
    return count(json_decode((string) $json, true) ?: []);
}

// ---------------------------------------------------------------------
// Vertrouwde apparaten (30 dagen geen code)
// ---------------------------------------------------------------------

function apparaatVertrouwd(int $gebruikerId): bool {
    $token = (string) ($_COOKIE[TWEESTAP_APPARAAT_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    $st = db()->prepare('SELECT 1 FROM vertrouwde_apparaten WHERE token_hash = ? AND gebruiker_id = ? AND verloopt_op > NOW()');
    $st->execute([hash('sha256', $token), $gebruikerId]);
    return (bool) $st->fetchColumn();
}

function onthoudApparaat(int $gebruikerId): void {
    $token = bin2hex(random_bytes(32));
    $omschrijving = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 150) ?: null;
    db()->prepare('INSERT INTO vertrouwde_apparaten (gebruiker_id, token_hash, omschrijving, verloopt_op) VALUES (?, ?, ?, NOW() + INTERVAL ' . TWEESTAP_APPARAAT_DAGEN . ' DAY)')
        ->execute([$gebruikerId, hash('sha256', $token), $omschrijving]);
    db()->exec('DELETE FROM vertrouwde_apparaten WHERE verloopt_op < NOW()');
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        setcookie(TWEESTAP_APPARAAT_COOKIE, $token, [
            'expires' => time() + TWEESTAP_APPARAAT_DAGEN * 86400, 'path' => '/',
            'secure' => (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off'), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}

/** Vergeet alle vertrouwde apparaten van een gebruiker (nieuw wachtwoord, reset, inactief). */
function vergeetApparaten(int $gebruikerId): int {
    try {
        $st = db()->prepare('DELETE FROM vertrouwde_apparaten WHERE gebruiker_id = ?');
        $st->execute([$gebruikerId]);
        return $st->rowCount();
    } catch (Throwable $e) {
        return 0; // migratie 075 nog niet gedraaid
    }
}

function aantalApparaten(int $gebruikerId): int {
    $st = db()->prepare('SELECT COUNT(*) FROM vertrouwde_apparaten WHERE gebruiker_id = ? AND verloopt_op > NOW()');
    $st->execute([$gebruikerId]);
    return (int) $st->fetchColumn();
}

// ---------------------------------------------------------------------
// Inloggen: de stap tussen wachtwoord en code
// ---------------------------------------------------------------------

/**
 * Na een goed wachtwoord (attemptLogin()): is er een code nodig? Geeft null
 * (gewoon inloggen) of een antwoord voor het inlogscherm, en zet dan
 * $_SESSION['tweestap'].
 */
function tweestapNaWachtwoord(array $user): ?array {
    if (!empty($user['is_scanaccount'])) return null;
    $modus = tweestapModus();
    if ($modus === 'uit') return null;
    $u = tweestapGebruiker((int) $user['id']);
    if (!$u) return null;
    $heeft = (int) $u['totp_actief'] === 1 && $u['totp_geheim'];
    if (!$heeft && !tweestapVerplicht($user, $modus)) return null;
    if ($heeft && apparaatVertrouwd((int) $user['id'])) return null;

    startSessionIfNeeded();
    if (!headers_sent()) session_regenerate_id(true); // (in een test is er al uitvoer)
    $_SESSION['tweestap'] = ['id' => (int) $user['id'], 'stap' => $heeft ? 'code' : 'instellen', 'sinds' => time(), 'pogingen' => 0];
    if ($heeft) return ['success' => false, 'tweestap' => 'code'];
    $geheim = nieuwTotpGeheim();
    $_SESSION['tweestap']['geheim'] = $geheim;
    return ['success' => false, 'tweestap' => 'instellen'] + totpInstelGegevens($geheim, (string) $u['email']);
}

/** De lopende inlogstap, of null als die er niet (meer) is. */
function tweestapLopend(): ?array {
    startSessionIfNeeded();
    $s = $_SESSION['tweestap'] ?? null;
    if (!is_array($s)) return null;
    if (time() - (int) $s['sinds'] > TWEESTAP_STAP_SECONDEN || (int) $s['pogingen'] >= TWEESTAP_MAX_POGINGEN) {
        unset($_SESSION['tweestap']);
        return null;
    }
    return $s;
}

/**
 * Tweede stap van het inloggen: de code (of een herstelcode), of bij
 * 'instellen' de eerste code uit de app. Bij succes is de gebruiker
 * ingelogd. $onthoud: dit apparaat 30 dagen vertrouwen.
 */
function tweestapVoltooiLogin(string $code, bool $onthoud): array {
    $s = tweestapLopend();
    if ($s === null) return ['success' => false, 'opnieuw' => true, 'error' => 'De tijd om de code in te voeren is verlopen. Log opnieuw in.'];
    $u = tweestapGebruiker((int) $s['id']);
    if (!$u || (int) $u['actief'] !== 1) { unset($_SESSION['tweestap']); return ['success' => false, 'opnieuw' => true, 'error' => 'Log opnieuw in.']; }
    $_SESSION['tweestap']['pogingen'] = (int) $s['pogingen'] + 1;

    $herstelcodes = null;
    if ($s['stap'] === 'instellen') {
        $stap = totpControleer((string) $s['geheim'], $code);
        if ($stap === null) return tweestapFout($u);
        [$herstelcodes, $hashes] = nieuweHerstelcodes();
        db()->prepare('UPDATE users SET totp_geheim = ?, totp_actief = 1, totp_laatste_stap = ?, totp_herstelcodes = ?, totp_ingesteld_op = NOW() WHERE id = ?')
            ->execute([$s['geheim'], $stap, $hashes, $u['id']]);
        logAudit((string) $u['naam'], 'tweestap_ingesteld', 'gebruiker', (string) $u['id'], 'bij het inloggen');
    } else {
        $stap = totpControleer((string) $u['totp_geheim'], $code, $u['totp_laatste_stap'] !== null ? (int) $u['totp_laatste_stap'] : null);
        if ($stap !== null) {
            db()->prepare('UPDATE users SET totp_laatste_stap = ? WHERE id = ?')->execute([$stap, $u['id']]);
        } elseif (gebruikHerstelcode((int) $u['id'], $code)) {
            logAudit((string) $u['naam'], 'tweestap_herstelcode_gebruikt', 'gebruiker', (string) $u['id'], 'nog ' . aantalHerstelcodes(tweestapGebruiker((int) $u['id'])['totp_herstelcodes']) . ' over');
        } else {
            return tweestapFout($u);
        }
    }
    unset($_SESSION['tweestap']);
    $r = voltooiLogin((int) $u['id']);
    if (empty($r['success'])) return $r;
    if ($onthoud) onthoudApparaat((int) $u['id']);
    return ['success' => true] + ($herstelcodes ? ['herstelcodes' => $herstelcodes] : []);
}

function tweestapFout(array $u): array {
    registreerMisluktLogin((string) $u['email']);
    $over = TWEESTAP_MAX_POGINGEN - (int) ($_SESSION['tweestap']['pogingen'] ?? TWEESTAP_MAX_POGINGEN);
    if ($over <= 0) {
        unset($_SESSION['tweestap']);
        return ['success' => false, 'opnieuw' => true, 'error' => 'Te vaak een verkeerde code. Log opnieuw in.'];
    }
    return ['success' => false, 'error' => 'De code klopt niet. Kijk of de tijd op je telefoon goed staat. Nog ' . $over . ' ' . ($over === 1 ? 'poging' : 'pogingen') . '.'];
}

// ---------------------------------------------------------------------
// Mijn profiel: zelf instellen, uitzetten, herstelcodes, apparaten
// ---------------------------------------------------------------------

function tweestapStatus(array $user): array {
    $modus = tweestapModus();
    $u = tweestapGebruiker((int) $user['id']);
    return [
        'modus' => $modus, 'actief' => (int) ($u['totp_actief'] ?? 0) === 1, 'verplicht' => tweestapVerplicht($user, $modus),
        'ingesteldOp' => $u['totp_ingesteld_op'] ?? null, 'herstelcodes' => aantalHerstelcodes($u['totp_herstelcodes'] ?? null),
        'apparaten' => $u ? aantalApparaten((int) $u['id']) : 0, 'scanaccount' => !empty($user['is_scanaccount']),
    ];
}

/** Stap 1 vanuit het profiel: een nieuw geheim (pas actief na een geldige code). */
function tweestapInstellenStart(array $user): array {
    if (!empty($user['is_scanaccount'])) return ['success' => false, 'error' => 'Het scanaccount gebruikt geen tweestapsverificatie.'];
    if (tweestapModus() === 'uit') return ['success' => false, 'error' => 'Tweestapsverificatie staat uit. Een beheerder kan het aanzetten.'];
    startSessionIfNeeded();
    $geheim = nieuwTotpGeheim();
    $_SESSION['tweestap_nieuw'] = ['geheim' => $geheim, 'sinds' => time()];
    $u = tweestapGebruiker((int) $user['id']);
    return ['success' => true] + totpInstelGegevens($geheim, (string) ($u['email'] ?? $user['naam']));
}

/** Stap 2 vanuit het profiel: eerste code uit de app; geeft de herstelcodes. */
function tweestapInstellenBevestig(array $user, string $code): array {
    startSessionIfNeeded();
    $n = $_SESSION['tweestap_nieuw'] ?? null;
    if (!is_array($n) || time() - (int) $n['sinds'] > TWEESTAP_STAP_SECONDEN) return ['success' => false, 'error' => 'Begin opnieuw met instellen.'];
    $stap = totpControleer((string) $n['geheim'], $code);
    if ($stap === null) return ['success' => false, 'error' => 'De code klopt niet. Kijk of de tijd op je telefoon goed staat.'];
    [$codes, $hashes] = nieuweHerstelcodes();
    db()->prepare('UPDATE users SET totp_geheim = ?, totp_actief = 1, totp_laatste_stap = ?, totp_herstelcodes = ?, totp_ingesteld_op = NOW() WHERE id = ?')
        ->execute([$n['geheim'], $stap, $hashes, (int) $user['id']]);
    unset($_SESSION['tweestap_nieuw']);
    vergeetApparaten((int) $user['id']);
    logAudit((string) $user['naam'], 'tweestap_ingesteld', 'gebruiker', (string) $user['id'], 'via profiel');
    return ['success' => true, 'herstelcodes' => $codes];
}

/** Zelf uitzetten (alleen als het niet verplicht is), met een geldige code. */
function tweestapUitzetten(array $user, string $code): array {
    if (tweestapVerplicht($user)) return ['success' => false, 'error' => 'Tweestapsverificatie is verplicht voor jouw account.'];
    $u = tweestapGebruiker((int) $user['id']);
    if (!$u || (int) $u['totp_actief'] !== 1) return ['success' => true];
    if (totpControleer((string) $u['totp_geheim'], $code) === null && !gebruikHerstelcode((int) $u['id'], $code)) {
        return ['success' => false, 'error' => 'De code klopt niet.'];
    }
    tweestapWis((int) $u['id']);
    logAudit((string) $user['naam'], 'tweestap_uitgezet', 'gebruiker', (string) $user['id'], 'door gebruiker zelf');
    return ['success' => true];
}

/** Nieuwe herstelcodes (de oude vervallen), met een geldige code. */
function tweestapNieuweHerstelcodes(array $user, string $code): array {
    $u = tweestapGebruiker((int) $user['id']);
    if (!$u || (int) $u['totp_actief'] !== 1) return ['success' => false, 'error' => 'Tweestapsverificatie staat niet aan.'];
    if (totpControleer((string) $u['totp_geheim'], $code) === null) return ['success' => false, 'error' => 'De code klopt niet.'];
    [$codes, $hashes] = nieuweHerstelcodes();
    db()->prepare('UPDATE users SET totp_herstelcodes = ? WHERE id = ?')->execute([$hashes, $u['id']]);
    logAudit((string) $user['naam'], 'tweestap_herstelcodes_nieuw', 'gebruiker', (string) $user['id'], null);
    return ['success' => true, 'herstelcodes' => $codes];
}

/** Alles wissen: geheim, herstelcodes en vertrouwde apparaten. */
function tweestapWis(int $gebruikerId): void {
    db()->prepare('UPDATE users SET totp_geheim = NULL, totp_actief = 0, totp_laatste_stap = NULL, totp_herstelcodes = NULL, totp_ingesteld_op = NULL WHERE id = ?')
        ->execute([$gebruikerId]);
    vergeetApparaten($gebruikerId);
}

/** Beheerder: tweestapsverificatie van een collega resetten (telefoon kwijt). */
function tweestapResetDoorBeheerder(int $gebruikerId, string $door): array {
    $u = tweestapGebruiker($gebruikerId);
    if (!$u) return ['success' => false, 'error' => 'Gebruiker niet gevonden'];
    tweestapWis($gebruikerId);
    logAudit($door, 'tweestap_reset', 'gebruiker', (string) $gebruikerId, (string) $u['naam']);
    return ['success' => true];
}

/** Overzicht voor Gebruikers: per gebruiker-id of tweestapsverificatie aan staat. */
function tweestapPerGebruiker(): array {
    try {
        return array_map('intval', db()->query('SELECT id, totp_actief FROM users')->fetchAll(PDO::FETCH_KEY_PAIR));
    } catch (Throwable $e) {
        return [];
    }
}
