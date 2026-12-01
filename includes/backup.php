<?php
/**
 * Back-ups vanuit de software zelf (Beheer -> Back-ups), platform-
 * onafhankelijk: de dump wordt in PHP gemaakt (geen mariadb-dump of
 * andere externe programma's nodig) en de dagelijkse back-up start
 * "vanzelf" bij het eerste paginabezoek van de dag (geen cron nodig).
 * Werkt dus ook op gewone webhosting.
 *
 * Bestanden: BACKUP_MAP (standaard <project>/backups), afgeschermd met een
 * .htaccess (Apache) en een willekeurig deel in elke bestandsnaam (zodat
 * ze ook op servers die .htaccess negeren niet te raden zijn). Downloaden
 * alleen via api/backups.php (beheerder, audit-log).
 *
 * Formaat: gzip'te SQL, één statement per regel, te importeren met de
 * mariadb/mysql-client of (later) via het terugzetten in de software.
 * Afgesloten met BACKUP_EINDMARKER; een bestand zonder die marker is
 * onvolledig en wordt niet bewaard.
 *
 * Instellingen staan in app_instellingen (migratie 051):
 *   backup_dagelijks   '1'/'0'   dagelijkse automatische back-up aan/uit
 *   backup_bewaardagen  getal     automatische back-ups ouder dan dit worden opgeruimd
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/logging.php';

const BACKUP_EINDMARKER = '-- Stocuro back-up compleet';
const BACKUP_BESTANDSPATROON = '/^stocuro-(auto|handmatig|voor-herstel|geupload)-(\d{4}-\d{2}-\d{2})-(\d{6})-([a-f0-9]{8})\.sql\.gz$/';
const BACKUP_KOPREGEL = '-- Stocuro back-up';
/** Grens per INSERT-regel: ruim onder max_allowed_packet (standaard 16 MB), ook met veel foto's. */
const BACKUP_MAX_INSERT_BYTES = 1048576;

function backupMap(): string {
    $map = defined('STOCURO_BACKUP_MAP') ? STOCURO_BACKUP_MAP : dirname(__DIR__) . '/backups';
    if (!is_dir($map)) {
        if (!@mkdir($map, 0750, true) && !is_dir($map)) {
            throw new RuntimeException('Back-upmap kan niet worden aangemaakt: ' . $map);
        }
    }
    // Afscherming tegen opvragen via de browser.
    if (!is_file("$map/.htaccess")) {
        @file_put_contents("$map/.htaccess", "# Back-ups bevatten persoonsgegevens: nooit via de browser opvraagbaar.\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    if (!is_file("$map/index.html")) @file_put_contents("$map/index.html", '');
    return $map;
}

function appInstelling(string $sleutel, string $standaard): string {
    try {
        $stmt = db()->prepare('SELECT waarde FROM app_instellingen WHERE sleutel = :s');
        $stmt->execute([':s' => $sleutel]);
        $w = $stmt->fetchColumn();
        return $w === false ? $standaard : (string) $w;
    } catch (Throwable $e) {
        return $standaard; // tabel bestaat nog niet (migratie 051 nog niet gedraaid)
    }
}

function zetAppInstelling(string $sleutel, string $waarde): void {
    db()->prepare('INSERT INTO app_instellingen (sleutel, waarde) VALUES (:s, :w) ON DUPLICATE KEY UPDATE waarde = VALUES(waarde)')
        ->execute([':s' => $sleutel, ':w' => $waarde]);
}

function backupInstellingen(): array {
    return [
        'dagelijks' => appInstelling('backup_dagelijks', '1') === '1',
        'bewaardagen' => max(1, (int) appInstelling('backup_bewaardagen', '30')),
    ];
}

/** Schrijft een volledige dump van de database naar een gzip-bestand. */
function schrijfDatabaseDump($gz): array {
    $pdo = db();
    $tabellen = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    $tabellen = array_map(fn($r) => (string) $r[0], $tabellen);
    sort($tabellen);

    $schrijf = function (string $s) use ($gz) {
        if (gzwrite($gz, $s) === false) throw new RuntimeException('Schrijven naar het back-upbestand mislukt (schijf vol?)');
    };
    $schrijf(BACKUP_KOPREGEL . "\n-- Versie: " . (defined('APP_VERSION') ? APP_VERSION : '?') . "\n-- Gemaakt: " . date('Y-m-d H:i:s') . "\n-- Tabellen: " . count($tabellen) . "\n");
    $schrijf("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");

    $rijenTotaal = 0;
    foreach ($tabellen as $tabel) {
        $q = '`' . str_replace('`', '``', $tabel) . '`';
        $create = $pdo->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM)[1];
        $schrijf("\nDROP TABLE IF EXISTS $q;\n" . str_replace("\n", ' ', $create) . ";\n");

        // Binaire kolommen als 0x... (PDO::quote is niet binair-veilig).
        $binair = [];
        foreach ($pdo->query("SHOW COLUMNS FROM $q")->fetchAll() as $kol) {
            if (preg_match('/blob|binary/i', (string) $kol['Type'])) $binair[$kol['Field']] = true;
        }

        // In porties uitlezen, op vaste volgorde (primaire sleutel), zodat
        // er geen rijen dubbel of overgeslagen worden. Zonder primaire
        // sleutel (kleine hulptabellen) in één keer.
        $pk = array_map(fn($r) => '`' . str_replace('`', '``', $r['Column_name']) . '`',
            $pdo->query("SHOW KEYS FROM $q WHERE Key_name = 'PRIMARY'")->fetchAll());
        $orde = $pk ? ' ORDER BY ' . implode(', ', $pk) : '';
        $batch = $pk ? 200 : PHP_INT_MAX;
        $offset = 0;
        do {
            $rijen = $pdo->query("SELECT * FROM $q$orde" . ($pk ? " LIMIT $batch OFFSET $offset" : ''))->fetchAll(PDO::FETCH_ASSOC);
            if (!$rijen) break;
            $kolommen = '(' . implode(', ', array_map(fn($k) => '`' . str_replace('`', '``', $k) . '`', array_keys($rijen[0]))) . ')';
            // Eén INSERT per regel (PDO::quote escapet regeleinden, dus
            // elke regel is precies één statement); een nieuwe INSERT zodra
            // de regel groter wordt dan BACKUP_MAX_INSERT_BYTES.
            $waarden = [];
            $omvang = 0;
            foreach ($rijen as $rij) {
                $delen = [];
                foreach ($rij as $k => $v) {
                    if ($v === null) $delen[] = 'NULL';
                    elseif (isset($binair[$k])) $delen[] = $v === '' ? "''" : '0x' . bin2hex((string) $v);
                    else $delen[] = $pdo->quote((string) $v);
                }
                $tuple = '(' . implode(', ', $delen) . ')';
                if ($waarden && $omvang + strlen($tuple) > BACKUP_MAX_INSERT_BYTES) {
                    $schrijf("INSERT INTO $q $kolommen VALUES " . implode(', ', $waarden) . ";\n");
                    $waarden = [];
                    $omvang = 0;
                }
                $waarden[] = $tuple;
                $omvang += strlen($tuple) + 2;
            }
            if ($waarden) $schrijf("INSERT INTO $q $kolommen VALUES " . implode(', ', $waarden) . ";\n");
            $rijenTotaal += count($rijen);
            $offset += $batch;
        } while (count($rijen) === $batch);
    }
    $schrijf("\nSET FOREIGN_KEY_CHECKS=1;\n");
    return ['tabellen' => count($tabellen), 'rijen' => $rijenTotaal];
}

/**
 * Bestanden die niet in de database staan, als commentaarregels in
 * dezelfde back-up (een SQL-client slaat ze gewoon over):
 *   -- GEHEIM <secret_b64>                 het licentiegeheim uit
 *                                          config/instance.local.php, nodig om
 *                                          de gratis licentie geldig te houden
 *                                          bij terugzetten op een nieuwe installatie
 *   -- BESTAND <pad_b64> <inhoud_b64>      elk bestand onder uploads/
 * Bewust NIET: config/database.local.php en .env (databasewachtwoorden van
 * déze server -- horen niet in een back-up die gedownload wordt, en een
 * nieuwe installatie heeft zijn eigen).
 */
function schrijfBestanden($gz): int {
    $aantal = 0;
    $schrijf = function (string $s) use ($gz) {
        if (gzwrite($gz, $s) === false) throw new RuntimeException('Schrijven naar het back-upbestand mislukt (schijf vol?)');
    };
    require_once __DIR__ . '/license.php';
    $geheim = laadInstantieGeheim();
    if ($geheim !== null) $schrijf('-- GEHEIM ' . base64_encode($geheim) . "\n");
    $basis = dirname(__DIR__);
    $uploads = $basis . '/uploads';
    if (is_dir($uploads)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploads, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $bestand) {
            if (!$bestand->isFile() || $bestand->getFilename() === '.htaccess') continue;
            if ($bestand->getSize() > 20 * 1024 * 1024) continue; // geen enorme bestanden in de back-up
            $rel = substr($bestand->getPathname(), strlen($basis) + 1);
            $schrijf('-- BESTAND ' . base64_encode($rel) . ' ' . base64_encode((string) file_get_contents($bestand->getPathname())) . "\n");
            $aantal++;
        }
    }
    return $aantal;
}

/**
 * Maakt een back-up. $soort: 'auto' (dagelijks), 'handmatig' (knop) of
 * 'voor-herstel' (veiligheidskopie, voor deel 2: terugzetten).
 */
function maakBackup(string $soort, ?string $gebruikerNaam = null): array {
    if (!in_array($soort, ['auto', 'handmatig', 'voor-herstel'], true)) throw new InvalidArgumentException('Onbekend soort back-up');
    if ($soort === 'auto' && onderhoudActief()) throw new RuntimeException('Er wordt een back-up teruggezet');
    @set_time_limit(0);
    $map = backupMap();
    $naam = sprintf('stocuro-%s-%s-%s.sql.gz', $soort, date('Y-m-d-His'), bin2hex(random_bytes(4)));
    $tmp = "$map/.$naam.tmp";

    $gz = gzopen($tmp, 'wb6');
    if ($gz === false) throw new RuntimeException('Back-upbestand kan niet worden aangemaakt in ' . $map);
    try {
        $info = schrijfDatabaseDump($gz);
        $info['bestanden'] = schrijfBestanden($gz);
        if (gzwrite($gz, BACKUP_EINDMARKER . "\n") === false) throw new RuntimeException('Schrijven naar het back-upbestand mislukt');
    } catch (Throwable $e) {
        gzclose($gz);
        @unlink($tmp);
        throw $e;
    }
    gzclose($gz);

    // Alleen bewaren als het bestand volledig is (eindmarker aanwezig).
    if (!backupIsCompleet($tmp)) {
        @unlink($tmp);
        throw new RuntimeException('Back-up onvolledig, niet bewaard');
    }
    rename($tmp, "$map/$naam");
    @chmod("$map/$naam", 0640);

    $grootte = filesize("$map/$naam");
    if ($gebruikerNaam !== null) {
        logAudit($gebruikerNaam, 'backup_gemaakt', 'backup', $naam, "{$info['tabellen']} tabellen, {$info['rijen']} rijen, {$info['bestanden']} bestanden, $grootte bytes");
    }
    return ['success' => true, 'naam' => $naam, 'grootte' => $grootte] + $info;
}

/** Leest het einde van het (gzip-)bestand en controleert de eindmarker. */
function backupIsCompleet(string $pad): bool {
    $gz = @gzopen($pad, 'rb');
    if ($gz === false) return false;
    $staart = '';
    while (!gzeof($gz)) {
        $staart = substr($staart . gzread($gz, 65536), -200);
    }
    gzclose($gz);
    return str_contains($staart, BACKUP_EINDMARKER);
}

/** @return list<array{naam:string, soort:string, datum:string, grootte:int}> nieuwste eerst */
function lijstBackups(): array {
    $map = backupMap();
    $result = [];
    foreach (scandir($map) ?: [] as $f) {
        if (!preg_match(BACKUP_BESTANDSPATROON, $f, $m)) continue;
        $tijd = DateTime::createFromFormat('Y-m-d His', $m[2] . ' ' . $m[3]);
        $result[] = [
            'naam' => $f,
            'soort' => $m[1],
            'datum' => $tijd ? $tijd->format('Y-m-d H:i:s') : $m[2],
            'grootte' => (int) filesize("$map/$f"),
            'versie' => backupKop("$map/$f")['versie'],
        ];
    }
    usort($result, fn($a, $b) => strcmp($b['datum'], $a['datum']));
    return $result;
}

/** Pad van een back-up op naam -- alleen bestaande bestanden met het vaste naampatroon. */
function backupPad(string $naam): ?string {
    if (!preg_match(BACKUP_BESTANDSPATROON, $naam)) return null;
    $pad = backupMap() . '/' . $naam;
    return is_file($pad) ? $pad : null;
}

function verwijderBackup(string $naam, string $gebruikerNaam): array {
    $pad = backupPad($naam);
    if ($pad === null) return ['success' => false, 'error' => 'Back-up niet gevonden'];
    unlink($pad);
    logAudit($gebruikerNaam, 'backup_verwijderd', 'backup', $naam, null);
    return ['success' => true];
}

/** Automatische back-ups ouder dan de bewaartermijn opruimen; de nieuwste blijft altijd staan. */
function ruimOudeBackupsOp(): int {
    $grens = (new DateTime())->modify('-' . backupInstellingen()['bewaardagen'] . ' days')->format('Y-m-d H:i:s');
    $auto = array_values(array_filter(lijstBackups(), fn($b) => $b['soort'] === 'auto'));
    $weg = 0;
    foreach (array_slice($auto, 1) as $b) {
        if ($b['datum'] < $grens && ($pad = backupPad($b['naam']))) { unlink($pad); $weg++; }
    }
    // Achtergebleven tijdelijke bestanden van een afgebroken back-up.
    foreach (glob(backupMap() . '/.*.tmp') ?: [] as $tmp) {
        if (filemtime($tmp) < time() - 86400) @unlink($tmp);
    }
    return $weg;
}

/**
 * Dagelijkse back-up "vanzelf": aangeroepen bij een paginabezoek (app.php).
 * Doet niets als hij uit staat of er vandaag al een automatische back-up
 * is. Een database-lock voorkomt dat twee gelijktijdige bezoekers er
 * allebei één maken.
 */
function dagelijkseBackupIndienNodig(): void {
    try {
        if (!backupInstellingen()['dagelijks']) return;
        $vandaag = date('Y-m-d');
        foreach (lijstBackups() as $b) {
            if ($b['soort'] === 'auto' && str_starts_with($b['datum'], $vandaag)) return;
        }
        $lock = db()->query("SELECT GET_LOCK('stocuro_backup', 0)")->fetchColumn();
        if ((int) $lock !== 1) return;
        try {
            // Opnieuw kijken binnen de lock (een ander verzoek kan net klaar zijn).
            foreach (lijstBackups() as $b) {
                if ($b['soort'] === 'auto' && str_starts_with($b['datum'], $vandaag)) return;
            }
            maakBackup('auto', 'systeem');
            ruimOudeBackupsOp();
        } finally {
            db()->query("SELECT RELEASE_LOCK('stocuro_backup')");
        }
    } catch (Throwable $e) {
        if (function_exists('logError')) logError('BACKUP_FOUT', 'N/A', $e->getMessage());
    }
}


// =====================================================================
// Deel 2: uploaden en terugzetten
// =====================================================================

/**
 * Onderhoudsmodus tijdens het terugzetten: schrijfacties worden geweigerd
 * (requireSchrijfToegang() in includes/auth.php), anders zouden scans die
 * tijdens het laden binnenkomen bij het omwisselen verloren gaan. Heeft
 * altijd een einde (onderhoud_tot), zodat een afgebroken herstel de app
 * nooit blijvend op slot zet.
 */
function onderhoudActief(): bool {
    $tot = appInstelling('onderhoud_tot', '');
    return $tot !== '' && $tot > date('Y-m-d H:i:s');
}

function zetOnderhoud(bool $aan): void {
    zetAppInstelling('onderhoud_tot', $aan ? date('Y-m-d H:i:s', time() + 900) : '');
}

/** Leest de kop van een back-up: versie en of het ons formaat is. */
function backupKop(string $pad): array {
    $gz = @gzopen($pad, 'rb');
    if ($gz === false) return ['geldig' => false, 'versie' => null];
    $eerste = rtrim((string) gzgets($gz, 4096));
    $tweede = rtrim((string) gzgets($gz, 4096));
    gzclose($gz);
    $versie = str_starts_with($tweede, '-- Versie: ') ? trim(substr($tweede, 11)) : null;
    return ['geldig' => $eerste === BACKUP_KOPREGEL, 'versie' => $versie];
}

/**
 * Een gedownloade back-up weer in de lijst zetten (bijv. na een nieuwe
 * installatie). Alleen ons eigen formaat, compleet, en niet van een
 * nieuwere Stocuro-versie dan deze.
 */
function uploadBackup(string $tmpPad, string $gebruikerNaam): array {
    $kop = backupKop($tmpPad);
    if (!$kop['geldig']) return ['success' => false, 'error' => 'Dit is geen Stocuro-back-up (verwacht een .sql.gz uit Beheer -> Back-ups).'];
    if (!backupIsCompleet($tmpPad)) return ['success' => false, 'error' => 'Deze back-up is onvolledig (bestand afgebroken).'];
    $naam = sprintf('stocuro-geupload-%s-%s.sql.gz', date('Y-m-d-His'), bin2hex(random_bytes(4)));
    $doel = backupMap() . '/' . $naam;
    if (!@move_uploaded_file($tmpPad, $doel) && !@rename($tmpPad, $doel)) {
        return ['success' => false, 'error' => 'Opslaan van de upload mislukt'];
    }
    @chmod($doel, 0640);
    logAudit($gebruikerNaam, 'backup_geupload', 'backup', $naam, 'versie ' . ($kop['versie'] ?? '?'));
    return ['success' => true, 'naam' => $naam, 'versie' => $kop['versie']];
}

/** Alleen tabelnamen zoals Stocuro ze maakt. */
function herstelTabelnaam(string $naam): string {
    // Max 55: met het voorvoegsel "_herstel_" blijft het binnen de 64 tekens van MariaDB.
    if (!preg_match('/^[a-z0-9_]{1,55}$/', $naam)) throw new RuntimeException("Onverwachte tabelnaam in back-up: $naam");
    return $naam;
}

/**
 * Zet een back-up terug. Stappen:
 *   1. controles (bestaat, ons formaat, compleet, niet van een nieuwere versie);
 *   2. veiligheidskopie van de huidige stand ('voor-herstel');
 *   3. onderhoudsmodus aan;
 *   4. back-up laden in tijdelijke tabellen (_herstel_<naam>), zonder
 *      foreign keys (namen van constraints zijn uniek per database);
 *   5. in ÉÉN RENAME TABLE omwisselen (atomair): de huidige tabel wordt
 *      _oud_<naam>, de herstelde tabel neemt zijn plaats in;
 *   6. oude tabellen weg, foreign keys terugzetten met hun eigen namen;
 *   7. migraties draaien (een oudere back-up mist latere kolommen/tabellen);
 *   8. onderhoudsmodus uit, audit-log.
 * Gaat er vóór stap 5 iets mis, dan is de huidige database onaangeroerd.
 * Tabellen die nu bestaan maar niet in de back-up zitten (van latere
 * versies, of van andere software in dezelfde database), blijven staan.
 */
function herstelBackup(string $naam, string $gebruikerNaam): array {
    $pad = backupPad($naam);
    if ($pad === null) return ['success' => false, 'error' => 'Back-up niet gevonden'];
    $kop = backupKop($pad);
    if (!$kop['geldig']) return ['success' => false, 'error' => 'Dit bestand is geen Stocuro-back-up'];
    if (!backupIsCompleet($pad)) return ['success' => false, 'error' => 'Deze back-up is onvolledig en kan niet worden teruggezet'];
    $huidige = defined('APP_VERSION') ? APP_VERSION : '0';
    if ($kop['versie'] !== null && version_compare($kop['versie'], $huidige, '>')) {
        return ['success' => false, 'error' => "Deze back-up komt van een nieuwere Stocuro-versie ({$kop['versie']}) dan deze ($huidige). Werk eerst Stocuro bij."];
    }

    $pdo = db();
    if ((int) $pdo->query("SELECT GET_LOCK('stocuro_herstel', 0)")->fetchColumn() !== 1) {
        return ['success' => false, 'error' => 'Er wordt al een back-up teruggezet'];
    }
    @set_time_limit(0);
    $veiligheid = null;
    $omgewisseld = false;
    try {
        // 2. Veiligheidskopie (vóór de onderhoudsmodus, zodat die niet in de kopie zit).
        $veiligheid = maakBackup('voor-herstel', $gebruikerNaam)['naam'];
        // 3.
        zetOnderhoud(true);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            if (preg_match('/^_(herstel|oud)_[a-z0-9_]+$/', (string) $t)) $pdo->exec("DROP TABLE `$t`"); // restanten van een afgebroken poging
        }

        // 4. Laden in tijdelijke tabellen.
        $tabellen = [];
        $foreignKeys = [];
        $bestanden = [];
        $backupGeheim = null;
        $gz = gzopen($pad, 'rb');
        if ($gz === false) throw new RuntimeException('Back-up kan niet worden geopend');
        try {
            while (($regel = gzgets($gz, 64 * 1024 * 1024)) !== false) {
                $regel = rtrim($regel, "\r\n");
                if (str_starts_with($regel, '-- BESTAND ')) {
                    [, , $padB64, $inhoudB64] = explode(' ', $regel, 4) + [3 => ''];
                    $bestanden[] = [(string) base64_decode($padB64, true), $inhoudB64];
                    continue;
                }
                if (str_starts_with($regel, '-- GEHEIM ')) { $backupGeheim = trim(substr($regel, 10)); continue; }
                if ($regel === '' || str_starts_with($regel, '--') || str_starts_with($regel, 'SET ')) continue;
                if (preg_match('/^DROP TABLE IF EXISTS `([^`]+)`;$/', $regel)) continue; // tijdelijke tabellen zijn al opgeruimd
                if (preg_match('/^CREATE TABLE `([^`]+)` (.*);$/s', $regel, $m)) {
                    $t = herstelTabelnaam($m[1]);
                    $definitie = $m[2];
                    // Foreign keys apart bewaren en uit de tijdelijke tabel halen.
                    if (preg_match_all('/,\s*(CONSTRAINT `[^`]+` FOREIGN KEY \([^)]*\) REFERENCES `[^`]+` \([^)]*\)(?: ON (?:DELETE|UPDATE) (?:CASCADE|SET NULL|SET DEFAULT|RESTRICT|NO ACTION))*)/', $definitie, $fk)) {
                        foreach ($fk[1] as $clausule) $foreignKeys[] = [$t, $clausule];
                        $definitie = preg_replace('/,\s*CONSTRAINT `[^`]+` FOREIGN KEY \([^)]*\) REFERENCES `[^`]+` \([^)]*\)(?: ON (?:DELETE|UPDATE) (?:CASCADE|SET NULL|SET DEFAULT|RESTRICT|NO ACTION))*/', '', $definitie);
                    }
                    $pdo->exec("CREATE TABLE `_herstel_$t` $definitie");
                    $tabellen[$t] = true;
                    continue;
                }
                if (preg_match('/^INSERT INTO `([^`]+)` /', $regel, $m)) {
                    $t = herstelTabelnaam($m[1]);
                    if (!isset($tabellen[$t])) throw new RuntimeException("Gegevens voor onbekende tabel $t");
                    $pdo->exec("INSERT INTO `_herstel_$t` " . substr($regel, strlen($m[0])));
                    continue;
                }
                throw new RuntimeException('Onverwachte regel in back-up: ' . substr($regel, 0, 80));
            }
        } finally {
            gzclose($gz);
        }
        if (!$tabellen) throw new RuntimeException('Back-up bevat geen tabellen');

        // 5. Atomair omwisselen.
        $bestaand = array_flip(array_map('strval', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)));
        $renames = [];
        foreach (array_keys($tabellen) as $t) {
            if (isset($bestaand[$t])) $renames[] = "`$t` TO `_oud_$t`";
            $renames[] = "`_herstel_$t` TO `$t`";
        }
        $pdo->exec('RENAME TABLE ' . implode(', ', $renames));
        $omgewisseld = true;

        // 6. Oude tabellen weg (geeft de constraint-namen vrij), foreign keys terug.
        foreach (array_keys($tabellen) as $t) {
            if (isset($bestaand[$t])) $pdo->exec("DROP TABLE `_oud_$t`");
        }
        $fkFouten = [];
        foreach ($foreignKeys as [$t, $clausule]) {
            try { $pdo->exec("ALTER TABLE `$t` ADD $clausule"); }
            catch (Throwable $e) { $fkFouten[] = "$t: " . $e->getMessage(); }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        // 7. Migraties (oudere back-up -> schema bijwerken naar deze versie).
        require_once __DIR__ . '/installer.php';
        $migratie = voerMigratiesUit();

        // 7b. Bestanden en licentiegeheim (zie schrijfBestanden()).
        $bestandFouten = herstelBestanden($bestanden, $backupGeheim);

        // 8.
        zetOnderhoud(false);
        logAudit($gebruikerNaam, 'backup_teruggezet', 'backup', $naam,
            count($tabellen) . ' tabellen, ' . count($bestanden) . " bestanden; veiligheidskopie $veiligheid"
            . ($fkFouten ? '; foreign keys niet hersteld: ' . implode(' | ', $fkFouten) : '')
            . ($bestandFouten ? '; bestanden: ' . implode(' | ', $bestandFouten) : ''));
        $fkFouten = array_merge($fkFouten, $bestandFouten);
        return [
            'success' => true,
            'tabellen' => count($tabellen),
            'veiligheidskopie' => $veiligheid,
            'migratiesOk' => (bool) ($migratie['success'] ?? false),
            'waarschuwingen' => $fkFouten,
        ];
    } catch (Throwable $e) {
        // Vóór het omwisselen: huidige database onaangeroerd, alleen opruimen.
        try {
            foreach ($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $t) {
                if (preg_match('/^_herstel_[a-z0-9_]+$/', (string) $t)) $pdo->exec("DROP TABLE `$t`");
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            zetOnderhoud(false);
        } catch (Throwable $e2) { /* niets meer aan te doen */ }
        logError('BACKUP_HERSTEL_FOUT', 'N/A', $e->getMessage());
        return ['success' => false, 'error' => ($omgewisseld
            ? 'Terugzetten deels mislukt na het omwisselen: ' . $e->getMessage() . '. Zet zo nodig de veiligheidskopie (' . $veiligheid . ') terug.'
            : 'Terugzetten mislukt, de huidige gegevens zijn niet gewijzigd: ' . $e->getMessage())];
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('stocuro_herstel')");
    }
}


/**
 * Zet de bestanden uit een back-up terug (na het omwisselen van de
 * database). Alleen paden onder uploads/; bestaande bestanden die niet in
 * de back-up zitten blijven staan. Het licentiegeheim wordt alleen
 * vervangen als het afwijkt (back-up van een andere installatie): het oude
 * bestand blijft bewaard naast het nieuwe.
 *
 * @return list<string> waarschuwingen
 */
function herstelBestanden(array $bestanden, ?string $geheimB64): array {
    $fouten = [];
    $basis = dirname(__DIR__);
    foreach ($bestanden as [$rel, $inhoudB64]) {
        if (!preg_match('#^uploads/[A-Za-z0-9._/-]+$#', $rel) || str_contains($rel, '..')) { $fouten[] = "pad geweigerd: $rel"; continue; }
        $inhoud = base64_decode($inhoudB64, true);
        if ($inhoud === false) { $fouten[] = "onleesbaar: $rel"; continue; }
        $doel = "$basis/$rel";
        if (!is_dir(dirname($doel)) && !@mkdir(dirname($doel), 0775, true)) { $fouten[] = "map niet aan te maken: $rel"; continue; }
        if (@file_put_contents($doel, $inhoud) === false) $fouten[] = "niet te schrijven: $rel";
    }
    if ($geheimB64 !== null && $geheimB64 !== '') {
        require_once __DIR__ . '/license.php';
        $huidig = laadInstantieGeheim();
        $nieuw = base64_decode($geheimB64, true);
        if ($nieuw !== false && strlen($nieuw) >= 32 && $huidig !== $nieuw) {
            $pad = INSTANTIE_GEHEIM_PAD;
            $inhoud = "<?php\n/**\n * Teruggezet uit een back-up op " . date('Y-m-d H:i:s') . ".\n"
                . " * Lokaal, per-installatie geheim voor het gratis-gebruikerstoken\n"
                . " * (zie includes/license.php). NIET in versiebeheer opnemen, NIET delen.\n */\n\n"
                . "return [\n    'secret_b64' => " . var_export(base64_encode($nieuw), true) . ",\n];\n";
            $tmp = $pad . '.nieuw';
            if (is_file($pad)) @copy($pad, $pad . '.voor-herstel-' . date('Ymd-His'));
            if (@file_put_contents($tmp, $inhoud) === false || !@rename($tmp, $pad)) {
                @unlink($tmp);
                $fouten[] = 'licentiegeheim kon niet worden teruggezet (schrijfrechten op config/?)';
            } else {
                @chmod($pad, 0640);
            }
        }
    }
    return $fouten;
}
