<?php
/**
 * Beveiliging voor gebruik online (v1.1.14). Wordt geladen door
 * includes/auth.php, dus door elke pagina en elk API-endpoint.
 *
 * - Gastmodus (alles bekijken zonder inloggen, voor demo's) staat standaard
 *   UIT. Aanzetten kan alleen bewust, met de omgevingsvariabele
 *   STOCURO_GAST_MODUS=1 (bijv. op een demo-installatie).
 * - Sessiecookie: HttpOnly, SameSite=Lax, Secure zodra de site via HTTPS
 *   draait, strict mode (geen door de bezoeker verzonnen sessie-id's).
 * - HTTPS: HSTS-header zodra de verbinding HTTPS is. Met
 *   STOCURO_FORCEER_HTTPS=1 wordt elk HTTP-verzoek doorgestuurd naar HTTPS
 *   (lokaal op http://localhost:8080 staat dit uit).
 * - Geen foutdetails of PHP-versie naar de browser (fouten gaan naar de
 *   server-log). STOCURO_DEBUG=1 zet foutmeldingen in beeld weer aan.
 * - Beveiligingsheaders: CSP, X-Frame-Options, nosniff, Referrer-Policy,
 *   Permissions-Policy.
 * - Inlogpogingen begrenzen (tabel login_pogingen, migratie 068).
 * - Verzoeken die iets wijzigen moeten van Stocuro zelf komen (CSRF).
 */

declare(strict_types=1);

const WACHTWOORD_MIN_LENGTE = 12;
// Per account: na 5 mislukte pogingen binnen 15 minuten tijdelijk geblokkeerd.
const LOGIN_MAX_POGINGEN_ACCOUNT = 5;
// Per IP-adres (ook voor niet-bestaande accounts): ruimer, want een
// ziekenhuisnetwerk deelt vaak één extern IP-adres.
const LOGIN_MAX_POGINGEN_IP = 30;
const LOGIN_BLOKKADE_MINUTEN = 15;

function omgevingAan(string $naam): bool {
    // Docker: omgevingsvariabele. Gewone webhosting (bijv. One.com):
    // "SetEnv STOCURO_... 1" in .htaccess; onder PHP-FPM/FastCGI komt die
    // in $_SERVER terecht, na een rewrite soms met voorvoegsel REDIRECT_.
    $waarde = getenv($naam);
    if ($waarde === false) $waarde = $_SERVER[$naam] ?? $_SERVER['REDIRECT_' . $naam] ?? false;
    if ($waarde !== false) $waarde = (string) $waarde;
    return $waarde !== false && in_array(strtolower(trim($waarde)), ['1', 'true', 'ja', 'on', 'yes'], true);
}

function gastModusAan(): bool {
    return omgevingAan('STOCURO_GAST_MODUS');
}

function isHttps(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') return true;
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') return true;
    // Achter een reverse proxy (bijv. de hoster die HTTPS afhandelt).
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function stelSessieVeiligIn(): void {
    if (session_status() !== PHP_SESSION_NONE || headers_sent()) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function stuurBeveiligingsheaders(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    // 'unsafe-inline' is (nog) nodig: app.js bouwt veel HTML met inline
    // event-handlers. De rest is wel dichtgezet: niets van andere sites
    // laden, niet in een frame, geen formulieren naar elders.
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; "
        . "connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    if (isHttps()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function forceerHttpsIndienIngesteld(): void {
    if (PHP_SAPI === 'cli' || isHttps() || !omgevingAan('STOCURO_FORCEER_HTTPS') || headers_sent()) return;
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') return;
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

function verbergFoutdetails(): void {
    if (PHP_SAPI === 'cli' || omgevingAan('STOCURO_DEBUG')) return;
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
}

/**
 * CSRF: een verzoek dat iets wijzigt (POST/PUT/PATCH/DELETE) moet van
 * Stocuro zelf komen. Browsers sturen bij zo'n verzoek de Origin-header en
 * (moderne browsers) Sec-Fetch-Site mee; een andere website kan die niet
 * vervalsen. Ontbreken beide (bijv. curl of een script), dan is er geen
 * browser-cookie in het spel en is er dus ook geen CSRF-risico.
 */
function controleerHerkomstVerzoek(): void {
    $methode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (in_array($methode, ['GET', 'HEAD', 'OPTIONS'], true)) return;

    $fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    $ok = !in_array($fetchSite, ['cross-site', 'same-site'], true);

    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($ok && $origin !== '') {
        $p = parse_url($origin);
        $originHost = strtolower(($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : ''));
        $eigenHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        // Zonder expliciete poort: standaardpoort weglaten aan beide kanten.
        $zonderStdPoort = fn(string $h) => preg_replace('/:(80|443)$/', '', $h);
        $ok = $origin !== 'null' && $zonderStdPoort($originHost) === $zonderStdPoort($eigenHost);
    }

    if (!$ok) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Verzoek geweigerd: het kwam niet van Stocuro zelf.']);
        exit;
    }
}

function wachtwoordFout(string $wachtwoord): ?string {
    if (mb_strlen($wachtwoord) < WACHTWOORD_MIN_LENGTE) {
        return 'Het wachtwoord moet minstens ' . WACHTWOORD_MIN_LENGTE . ' tekens zijn.';
    }
    return null;
}

// ---------------------------------------------------------------------
// Inlogpogingen begrenzen
// ---------------------------------------------------------------------

function loginPogingenTabel(): void {
    static $klaar = false;
    if ($klaar) return;
    // Normaal aangemaakt door migratie 068; dit vangt een installatie op
    // waar de migratie nog niet gedraaid is, zodat de begrenzing nooit
    // stilletjes ontbreekt.
    db()->exec("CREATE TABLE IF NOT EXISTS login_pogingen (
        id INT NOT NULL AUTO_INCREMENT,
        account VARCHAR(190) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        tijdstip DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_lp_account (account, tijdstip),
        KEY idx_lp_ip (ip, tijdstip)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $klaar = true;
}

function loginIp(): string {
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'onbekend'), 0, 45);
}

/** Minuten tot er weer geprobeerd mag worden, of 0 als inloggen mag. */
function loginGeblokkeerdMinuten(string $account): int {
    loginPogingenTabel();
    $grens = date('Y-m-d H:i:s', time() - LOGIN_BLOKKADE_MINUTEN * 60);
    $minuten = 0;
    foreach ([['account', mb_strtolower(trim($account)), LOGIN_MAX_POGINGEN_ACCOUNT], ['ip', loginIp(), LOGIN_MAX_POGINGEN_IP]] as [$kolom, $waarde, $max]) {
        $stmt = db()->prepare("SELECT tijdstip FROM login_pogingen WHERE $kolom = :w AND tijdstip >= :g ORDER BY tijdstip DESC LIMIT $max");
        $stmt->execute([':w' => $waarde, ':g' => $grens]);
        $rijen = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($rijen) >= $max) {
            // Vrij zodra de oudste van de laatste $max pogingen buiten het venster valt.
            $vrijOp = strtotime((string) end($rijen)) + LOGIN_BLOKKADE_MINUTEN * 60;
            $minuten = max($minuten, (int) ceil(($vrijOp - time()) / 60));
        }
    }
    return $minuten;
}

function registreerMisluktLogin(string $account): void {
    loginPogingenTabel();
    db()->prepare('INSERT INTO login_pogingen (account, ip, tijdstip) VALUES (:a, :ip, NOW())')
        ->execute([':a' => mb_substr(mb_strtolower(trim($account)), 0, 190), ':ip' => loginIp()]);
    // Opruimen: ouder dan een dag is niet meer nodig.
    if (random_int(1, 20) === 1) {
        db()->exec('DELETE FROM login_pogingen WHERE tijdstip < NOW() - INTERVAL 1 DAY');
    }
}

function wisMisluktLogins(string $account): void {
    loginPogingenTabel();
    db()->prepare('DELETE FROM login_pogingen WHERE account = :a')
        ->execute([':a' => mb_strtolower(trim($account))]);
}

// Bij elke request (pagina's en API) meteen toepassen.
forceerHttpsIndienIngesteld();
verbergFoutdetails();
stelSessieVeiligIn();
stuurBeveiligingsheaders();
