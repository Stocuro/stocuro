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
const BACKUP_BESTANDSPATROON = '/^stocuro-(auto|handmatig|voor-herstel)-(\d{4}-\d{2}-\d{2})-(\d{6})-([a-f0-9]{8})\.sql\.gz$/';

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
    $schrijf("-- Stocuro back-up\n-- Versie: " . (defined('APP_VERSION') ? APP_VERSION : '?') . "\n-- Gemaakt: " . date('Y-m-d H:i:s') . "\n-- Tabellen: " . count($tabellen) . "\n");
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
            $waarden = [];
            foreach ($rijen as $rij) {
                $delen = [];
                foreach ($rij as $k => $v) {
                    if ($v === null) $delen[] = 'NULL';
                    elseif (isset($binair[$k])) $delen[] = $v === '' ? "''" : '0x' . bin2hex((string) $v);
                    else $delen[] = $pdo->quote((string) $v);
                }
                $waarden[] = '(' . implode(', ', $delen) . ')';
            }
            // Eén INSERT per batch, op één regel.
            $schrijf("INSERT INTO $q $kolommen VALUES " . implode(', ', $waarden) . ";\n");
            $rijenTotaal += count($rijen);
            $offset += $batch;
        } while (count($rijen) === $batch);
    }
    $schrijf("\nSET FOREIGN_KEY_CHECKS=1;\n" . BACKUP_EINDMARKER . "\n");
    return ['tabellen' => count($tabellen), 'rijen' => $rijenTotaal];
}

/**
 * Maakt een back-up. $soort: 'auto' (dagelijks), 'handmatig' (knop) of
 * 'voor-herstel' (veiligheidskopie, voor deel 2: terugzetten).
 */
function maakBackup(string $soort, ?string $gebruikerNaam = null): array {
    if (!in_array($soort, ['auto', 'handmatig', 'voor-herstel'], true)) throw new InvalidArgumentException('Onbekend soort back-up');
    @set_time_limit(0);
    $map = backupMap();
    $naam = sprintf('stocuro-%s-%s-%s.sql.gz', $soort, date('Y-m-d-His'), bin2hex(random_bytes(4)));
    $tmp = "$map/.$naam.tmp";

    $gz = gzopen($tmp, 'wb6');
    if ($gz === false) throw new RuntimeException('Back-upbestand kan niet worden aangemaakt in ' . $map);
    try {
        $info = schrijfDatabaseDump($gz);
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
        logAudit($gebruikerNaam, 'backup_gemaakt', 'backup', $naam, "{$info['tabellen']} tabellen, {$info['rijen']} rijen, $grootte bytes");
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
