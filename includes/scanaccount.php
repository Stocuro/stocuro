<?php
/**
 * Gedeeld scanaccount + personeelspas (migratie 045).
 *
 * Op een vaste scanplek is standaard het account 'stocuro' ingelogd
 * (users.is_scanaccount = 1, geen bestaand persoon). Wie daar scant, scant
 * in ELKE scanronde ook zijn/haar personeelspas: de barcode op de pas is
 * het personeelsnummer (users.personeelsnummer). De boeking komt dan op
 * naam van die persoon, niet op naam van het scanaccount.
 *
 * De pas mag overal tussen de scanregels staan, of los worden meegestuurd
 * als 'pas' (de "Scan je personeelspas"-dialoog in assets/js/app.js, zie
 * apiPost()). De pasregel wordt eruit gehaald vóórdat de regels als
 * product worden herkend, dus een pas komt nooit als product of als
 * onbekende scan terecht.
 *
 * Wat het scanaccount wel/niet mag:
 *   - schermen: alleen SCANACCOUNT_SCHERMEN (zie gebruikerSchermen());
 *   - schrijven: alleen via SCANACCOUNT_SCHRIJF_ENDPOINTS (zie
 *     requireSchrijfToegang() in includes/auth.php) -- ook als iemand een
 *     ander endpoint direct aanroept;
 *   - nooit beheerder, geen groepen;
 *   - licentie: het scanaccount zelf is gratis, de PASHOUDER moet een
 *     actief account met geldige licentie hebben, anders wordt de scan
 *     geweigerd (zie scanrondePersoon()).
 *
 * Gewone accounts: geen pasverplichting. Scant iemand toch zijn eigen pas
 * mee, dan wordt die regel stil verwijderd; de pas van iemand anders
 * wordt geweigerd (je bent ingelogd als jezelf).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/license.php';
require_once __DIR__ . '/audit.php';

const SCANACCOUNT_SCHERMEN = [
    'scan-ontvangst', 'scan-verbruik', 'verplaatsing', 'verval-afboeken',
    'taken-laborant', 'taken-beheerder',
    // Bestellen (v1.0.62): elke bestelactie vraagt de personeelspas, zie
    // pasVoorActie() hieronder.
    'bestellers', 'open-orders', 'eenmalige-bestelling',
    // Alleen-lezen (v1.0.69): producten zoeken (waar ligt iets) en de
    // locaties met hun kasten. Wijzigen blijft aan beheerders: product_edit
    // en locaties-POST staan niet op SCANACCOUNT_SCHRIJF_ENDPOINTS.
    'product-search', 'locaties',
    // Alleen-lezen (v1.1.6): het verplaatsadvies als eigen scherm, niet
    // alleen als widget op Home. Verplaatsen zelf gaat via verplaatsing.php
    // (met personeelspas).
    'verplaatsadvies',
    // v1.1.11: opmerkingen bij producten zien en afhandelen (Taken (Coördinatie)), met pas/naam.
    'taken-al',
    // Alleen-lezen (v1.1.11, besluit gebruiker 2026-12-09): voorraad & verval,
    // activiteit, team & info. Schrijven kan hier niet: die endpoints staan
    // niet op SCANACCOUNT_SCHRIJF_ENDPOINTS.
    'overzicht', 'berging', 'vervaldatums', 'lot-tracking', 'vervalfocus', 'beschikbaarheid', 'actiecentrum',
    'afboekingen', // Recente transacties bewust niet (besluit gebruiker 2026-12-09) 'verbruik', 'trends', 'leaderboard',
    'nieuws', 'team', 'contactpersonen', 'producenten',
];

const SCANACCOUNT_LANDINGSSCHERM = 'scan-verbruik';

/**
 * Schermen waarvan het scanaccount alleen de GEGEVENS mag lezen voor de
 * widgets op Home (bestellingen, nieuws/nieuwe producten, top 10 scanners,
 * vervaldatum-risico, verplaatsadvies). Het scherm zelf staat niet in het
 * menu; apiRequireScherm() laat alleen een GET op het endpoint toe.
 */
const SCANACCOUNT_HOME_WIDGETS = ['open-orders', 'nieuws', 'leaderboard', 'vervalfocus', 'verplaatsadvies'];

function homeWidgetSchermen(?int $gebruikerId): array {
    return isScanaccount($gebruikerId) ? SCANACCOUNT_HOME_WIDGETS : [];
}

/** Bestandsnamen in api/ waar het scanaccount mag schrijven -- elk daarvan roept scanrondePersoon() aan. */
const SCANACCOUNT_SCHRIJF_ENDPOINTS = [
    'scan_ontvangst.php', 'scan_verbruik.php', 'verplaatsing.php', 'telling.php', 'inventarisatie.php', 'hertelling.php',
    // Bestellen: deze roepen pasVoorActie() aan.
    'bestelling.php', 'order_detail.php', 'eenmalige_bestelling.php',
    // "Schap leeg" melden tijdens bijvullen (v1.1.10), zonder pas; de naam
    // komt erbij bij het opslaan van de bijvullijst.
    'schap_leeg.php',
    // Retour van patiëntorders bij Verplaatsing & Retouren (v1.1.10), met pas.
    'patientorder_retour.php',
    // Patiëntorders ontvangen bij Goederenontvangst (v1.1.10), met pas.
    'patientorder_ontvangst.php',
    // Opmerking bij een product plaatsen of afhandelen (v1.1.11), met pas of
    // gekozen naam (pasVoorActie()): de opmerking komt op naam van die persoon.
    'product_opmerking.php',
];

function isScanaccount(?int $gebruikerId): bool {
    static $cache = [];
    if ($gebruikerId === null || $gebruikerId <= 0) return false;
    if (!array_key_exists($gebruikerId, $cache)) {
        $stmt = db()->prepare('SELECT is_scanaccount FROM users WHERE id = :id');
        $stmt->execute([':id' => $gebruikerId]);
        $cache[$gebruikerId] = (int) $stmt->fetchColumn() === 1;
    }
    return $cache[$gebruikerId];
}

function scanaccountMagSchrijvenVia(string $scriptPad): bool {
    return in_array(basename($scriptPad), SCANACCOUNT_SCHRIJF_ENDPOINTS, true);
}

function normaliseerPersoneelsnummer(?string $waarde): ?string {
    $waarde = trim((string) $waarde);
    return $waarde === '' ? null : $waarde;
}

/** Actief (niet-scan)account bij een personeelsnummer, of null. */
/**
 * Pas niet bij de hand (v1.1.9): op het scanaccount kan iemand in plaats
 * van de pas zijn naam kiezen. De frontend stuurt dan 'naam:<naam>' als pas.
 */
const SCANRONDE_NAAM_VOORVOEGSEL = 'naam:';

function gebruikerBijNaam(string $naam): ?array {
    $stmt = db()->prepare('SELECT id, naam, actief FROM users WHERE naam = :n AND is_scanaccount = 0');
    $stmt->execute([':n' => trim($naam)]);
    $rij = $stmt->fetch();
    return $rij ?: null;
}

/** Namen die op het scanaccount gekozen kunnen worden: actief, met geldige licentie. @return list<string> */
function scanrondeNamen(): array {
    $namen = [];
    foreach (db()->query('SELECT id, naam FROM users WHERE actief = 1 AND is_scanaccount = 0 ORDER BY naam')->fetchAll() as $u) {
        if (controleerLicentieGebruiker((int) $u['id'])['ok']) $namen[] = (string) $u['naam'];
    }
    return $namen;
}

function gebruikerBijPersoneelsnummer(string $nummer): ?array {
    $stmt = db()->prepare(
        'SELECT id, naam, actief FROM users WHERE personeelsnummer = :nr AND is_scanaccount = 0'
    );
    $stmt->execute([':nr' => $nummer]);
    $rij = $stmt->fetch();
    return $rij ?: null;
}

/**
 * Bepaalt voor één scanronde op wiens naam er geboekt wordt, en haalt de
 * pasregels uit het scanblok.
 *
 * @return array{ok:bool, naam?:string, gs1Raw?:string, viaScanaccount?:bool,
 *               pasNodig?:bool, error?:string}
 *   ok = false + pasNodig = true: de frontend toont "Scan je personeelspas"
 *   en dient opnieuw in met 'pas' erbij.
 */
function scanrondePersoon(array $user, string $gs1Raw, ?string $pas = null): array {
    $regels = preg_split('/\r?\n/', $gs1Raw);
    $kandidaten = [];
    $overgebleven = [];

    // Alleen regels die EXACT een bekend personeelsnummer zijn tellen als
    // pas; al het andere blijft een gewone scanregel.
    $bekendeNummers = db()->query('SELECT personeelsnummer FROM users WHERE personeelsnummer IS NOT NULL')
        ->fetchAll(PDO::FETCH_COLUMN);
    $bekendeNummers = array_flip(array_map('strval', $bekendeNummers));

    foreach ($regels as $regel) {
        $schoon = trim($regel, "\" \t\r\0\x0B");
        if ($schoon !== '' && isset($bekendeNummers[$schoon])) {
            $kandidaten[$schoon] = true;
        } else {
            $overgebleven[] = $regel;
        }
    }
    $pas = normaliseerPersoneelsnummer($pas);
    $gs1Schoon = implode("\n", $overgebleven);

    $isScanaccount = !empty($user['is_scanaccount']) || isScanaccount(isset($user['id']) ? (int) $user['id'] : null);

    if (!$isScanaccount) {
        // Gewoon account: eigen pas mag (wordt genegeerd), andermans pas niet.
        $stmt = db()->prepare('SELECT personeelsnummer FROM users WHERE id = :id');
        $stmt->execute([':id' => (int) ($user['id'] ?? 0)]);
        $eigen = (string) ($stmt->fetchColumn() ?: '');
        foreach (array_keys($kandidaten) as $nr) {
            if ((string) $nr !== $eigen) {
                $ander = gebruikerBijPersoneelsnummer((string) $nr);
                return ['ok' => false, 'error' => 'Er is een personeelspas van ' . ($ander['naam'] ?? 'iemand anders')
                    . ' gescand, maar je bent ingelogd als ' . $user['naam'] . '. Haal die regel weg of log in op het scanaccount.'];
            }
        }
        return ['ok' => true, 'naam' => (string) $user['naam'], 'gs1Raw' => $gs1Schoon, 'viaScanaccount' => false];
    }

    // Naam gekozen in plaats van een pas (alleen als er geen pas gescand is).
    $opNaam = $pas !== null && str_starts_with($pas, SCANRONDE_NAAM_VOORVOEGSEL);
    if ($opNaam && !$kandidaten) {
        $persoon = gebruikerBijNaam(substr($pas, strlen(SCANRONDE_NAAM_VOORVOEGSEL)));
        if ($persoon === null) {
            return ['ok' => false, 'pasNodig' => true, 'error' => 'Die naam is niet bekend. Kies je naam uit de lijst, of scan je personeelspas.'];
        }
    } else {
        if ($pas !== null && !$opNaam) $kandidaten[$pas] = true;
        $persoon = null;
    }
    $nummers = array_map('strval', array_keys($kandidaten));

    if ($persoon !== null) {
        // Op naam: dezelfde controles als bij een pas.
        if (!(int) $persoon['actief']) {
            return ['ok' => false, 'pasNodig' => true, 'error' => 'Het account van ' . $persoon['naam'] . ' staat op inactief -- neem contact op met een beheerder.'];
        }
        $licentie = controleerLicentieGebruiker((int) $persoon['id']);
        if (!$licentie['ok']) {
            return ['ok' => false, 'pasNodig' => true, 'error' => $persoon['naam'] . ' heeft geen geldige licentie (' . $licentie['reden'] . ') -- neem contact op met een beheerder.'];
        }
        return ['ok' => true, 'naam' => (string) $persoon['naam'], 'gs1Raw' => $gs1Schoon, 'viaScanaccount' => true, 'opNaam' => true];
    }

    if (count($nummers) === 0) {
        return ['ok' => false, 'pasNodig' => true, 'error' => 'Scan je personeelspas om deze scanronde aan jou te koppelen.'];
    }
    if (count($nummers) > 1) {
        return ['ok' => false, 'pasNodig' => true, 'error' => 'Er zijn meerdere personeelspassen gescand. Haal de verkeerde pasregel weg en scan alleen je eigen pas.'];
    }

    $persoon = gebruikerBijPersoneelsnummer($nummers[0]);
    if ($persoon === null) {
        return ['ok' => false, 'pasNodig' => true, 'error' => 'Personeelspas "' . $nummers[0] . '" is niet bekend. Scan je pas opnieuw, of vraag een beheerder je personeelsnummer bij je account in te vullen.'];
    }
    if (!(int) $persoon['actief']) {
        return ['ok' => false, 'pasNodig' => true, 'error' => 'Het account van ' . $persoon['naam'] . ' staat op inactief -- neem contact op met een beheerder.'];
    }
    $licentie = controleerLicentieGebruiker((int) $persoon['id']);
    if (!$licentie['ok']) {
        return ['ok' => false, 'pasNodig' => true, 'error' => $persoon['naam'] . ' heeft geen geldige licentie (' . $licentie['reden'] . ') -- neem contact op met een beheerder.'];
    }

    return ['ok' => true, 'naam' => (string) $persoon['naam'], 'gs1Raw' => $gs1Schoon, 'viaScanaccount' => true];
}

/**
 * Endpoint-helper: geeft het scanronde-resultaat terug, of stuurt meteen
 * het JSON-antwoord (success:false, pasNodig) en stopt. Logt een
 * audit-regel als er via het scanaccount gescand is.
 */
function vereisScanrondePersoon(array $user, string $gs1Raw, ?string $pas): array {
    $r = scanrondePersoon($user, $gs1Raw, $pas);
    if (!$r['ok']) {
        jsonResponse(['success' => false, 'pasNodig' => !empty($r['pasNodig']), 'error' => $r['error']]);
    }
    if ($r['viaScanaccount']) {
        logAudit($r['naam'], 'scan_via_scanaccount', 'endpoint', basename($_SERVER['SCRIPT_NAME'] ?? ''),
            'Scanaccount: ' . $user['naam'] . (!empty($r['opNaam']) ? ' (naam gekozen, geen pas gescand)' : ''));
        if (!empty($r['opNaam'])) $GLOBALS['stocuro_scanronde_op_naam'] = true;
    }
    return $r;
}

/**
 * Voor de scan-endpoints: bepaalt de pashouder (of stopt met het
 * pasNodig-antwoord), zet $user['naam'] op die persoon en geeft het
 * scanblok zonder pasregels terug.
 */
function pasScanrondeToe(array &$user, string $gs1Raw, array $body): string {
    $r = vereisScanrondePersoon($user, $gs1Raw, isset($body['pas']) ? (string) $body['pas'] : null);
    if (trim($r['gs1Raw']) === '') {
        http_response_code(400);
        jsonResponse(['error' => 'Scan naast je personeelspas ook minstens één product.']);
    }
    $user['naam'] = $r['naam'];
    registreerScanronde($r['naam'], $r['gs1Raw'], $body);
    return $r['gs1Raw'];
}

/**
 * Scantelling (v1.0.78, migratie 055): onthoudt deze scanronde -- wie, welk
 * soort actie, waar en hoeveel barcodes (niet-lege regels, zonder de
 * personeelspas). Pas als het endpoint een geslaagd antwoord stuurt, wordt
 * de ronde echt vastgelegd in scan_log (scanrondeAfronden() vanuit
 * jsonResponse() in includes/api_helpers.php), zodat een ronde die stuit
 * op een onbekende barcode of ontbrekend lot pas telt als hij daarna
 * alsnog slaagt -- en dan maar één keer.
 */
function registreerScanronde(string $naam, string $gs1Raw, array $body): void {
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '.php');
    $soort = match ($script) {
        'scan_ontvangst' => 'inboeken',
        'scan_verbruik' => (($body['reden'] ?? '') === 'vervaldatum_bereikt' ? 'afboeken' : 'uitboeken'),
        'verplaatsing' => 'verplaatsen',
        'telling', 'inventarisatie', 'hertelling' => 'controleren',
        default => $script ?: 'scan',
    };
    $regels = array_filter(preg_split('/\r?\n/', $gs1Raw), fn($r) => trim($r, "\" \t\r\0\x0B") !== '');
    $locatie = $body['locatie'] ?? ($body['naar_locatie'] ?? ($body['van_locatie'] ?? null));
    $GLOBALS['stocuro_scanronde'] = [
        'naam' => $naam, 'soort' => $soort, 'aantal' => count($regels),
        'locatie' => $locatie !== null ? mb_substr((string) $locatie, 0, 100) : null,
        // Herkenbaar in het scanlog: op naam gekozen i.p.v. pas (v1.1.9).
        'bron' => !empty($GLOBALS['stocuro_scanronde_op_naam']) ? 'naam' : 'scan',
    ];
}

/** Zie registreerScanronde(). Onleesbare regels ('fouten') tellen niet mee. */
function scanrondeAfronden(mixed $data): void {
    $r = $GLOBALS['stocuro_scanronde'] ?? null;
    if ($r === null) return;
    unset($GLOBALS['stocuro_scanronde']);
    if (!is_array($data) || empty($data['success']) || !empty($data['onbekend']) || !empty($data['lotOntbrekend'])) return;
    $aantal = $r['aantal'] - (is_array($data['fouten'] ?? null) ? count($data['fouten']) : 0);
    if ($aantal <= 0) return;
    try {
        db()->prepare('INSERT INTO scan_log (gebruiker_naam, soort, locatie, aantal_scans, bron) VALUES (?, ?, ?, ?, ?)')
            ->execute([$r['naam'], $r['soort'], $r['locatie'], $aantal, $r['bron'] ?? 'scan']);
    } catch (Throwable $e) {
        // Een mislukte telling mag de scan zelf nooit laten mislukken.
    }
}

/**
 * Voor schrijf-endpoints zonder scanblok (bestellen): op het scanaccount
 * moet de personeelspas mee (body 'pas'), anders stopt dit met het
 * pasNodig-antwoord. $user['naam'] wordt de pashouder, zodat de bestelling
 * en het audit-log op diens naam komen. Op een gewoon account: niets.
 */
function pasVoorActie(array &$user, array $body): void {
    if (!isScanaccount(isset($user['id']) ? (int) $user['id'] : null)) return;
    $r = vereisScanrondePersoon($user, '', isset($body['pas']) ? (string) $body['pas'] : null);
    $user['naam'] = $r['naam'];
}

/**
 * Moet het patiëntnummer verborgen worden voor deze gebruiker?
 * Sinds v1.1.10 niet meer voor het gedeelde Stocuro-account (besluit van de
 * gebruiker, 2026-12-08: "hoeft onder het Stocuro-account niet verborgen te
 * zijn, nergens niet"). Gasten zien het nog steeds niet; dat regelen de
 * endpoints zelf met hun ROL_GAST-controle.
 */
function verbergPatientnummerVoor(array $user): bool {
    return false;
}

/** Alleen de pasregels eruit halen, zonder iets af te dwingen (bijv. voor het inventarisatie-voorbeeld). */
function verwijderPasRegels(string $gs1Raw): string {
    $nummers = array_flip(array_map('strval', db()->query('SELECT personeelsnummer FROM users WHERE personeelsnummer IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)));
    $over = array_filter(preg_split('/\r?\n/', $gs1Raw), fn($r) => !isset($nummers[trim($r, "\" \t\r\0\x0B")]));
    return implode("\n", $over);
}
