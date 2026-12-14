<?php
/**
 * V2: één toegangslaag voor de "plek" van een product.
 *
 * Een plek = per product per locatie: de min, de max en de vaste kast.
 * Alle code leest en schrijft deze gegevens via de functies in dit
 * bestand. Alleen dit bestand weet hoe ze opgeslagen zijn.
 *
 * Opslag (stap 1b/1c, migraties 057-059):
 *   - product_plek: per product per locatie één rij per kast (ean,
 *     locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal). Eén kast
 *     is de vaste kast; de min/max van de locatie is de optelsom;
 *   - kasten: elke kast is een rij (locatie_sleutel, naam), ook als er
 *     (nog) niets in ligt.
 * Een locatie heet hier bij zijn vaste sleutel (locatieSleutel(): 'ik',
 * 'hybok', 'kar', 'berging' of 'extra_<id>'), die een hernoeming overleeft.
 *
 * Voorraad per kast: transactielog.kast_id (migratie 058). De V1-opslag
 * (kolommen min_/max_/locatie_<slot> op artikelen en artikel_locatie_extra)
 * is in stap 1e verwijderd (migratie 061).
 *
 * Velden in het bewerkformulier en de API heten min_ik, max_ik, locatie_ik
 * (enz.), extra_min_<nr> en extra_max_<nr>: veldnamen, geen kolommen meer.
 * Die sleutels worden hier
 * vertaald (plekVeld() en plekVeldSleutel()), zodat de rest van de code
 * die vorm niet hoeft te kennen. Zie V2-NOTITIES.md, §4.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php'; // minMaxFout()

const PLEK_VASTE_SLOTS = ['ik', 'hybok', 'kar', 'berging'];
const PLEK_LEEG = ['min' => 0, 'max' => 0, 'kast' => ''];

// ---------------------------------------------------------------------
// Opslag
// ---------------------------------------------------------------------

/**
 * Alle plekken, per request één keer geladen:
 * [ean][locatie_sleutel] => [
 *   'min' => som, 'max' => som, 'kast' => naam vaste kast, 'kastId' => id vaste kast,
 *   'kasten' => list<['kastId' => ?int, 'kast' => string, 'min' => int, 'max' => int, 'vast' => bool]>
 * ]
 * $vernieuw = true leegt de cache (alle schrijffuncties hier doen dat zelf).
 */
function plekCache(bool $vernieuw = false): array {
    static $cache = null;
    if ($vernieuw) {
        $cache = null;
        return [];
    }
    if ($cache === null) {
        $cache = [];
        $rows = db()->query(
            'SELECT p.ean, p.locatie_sleutel, p.min_aantal, p.max_aantal, p.kast_id, p.is_vast, k.naam AS kast, COALESCE(k.noodvoorraad, 0) AS nood
             FROM product_plek p LEFT JOIN kasten k ON k.id = p.kast_id
             ORDER BY p.is_vast DESC, k.naam'
        )->fetchAll();
        foreach ($rows as $r) {
            $e = &$cache[$r['ean']][$r['locatie_sleutel']];
            $e ??= ['min' => 0, 'max' => 0, 'kast' => '', 'kastId' => null, 'kasten' => []];
            $kast = ['kastId' => $r['kast_id'] !== null ? (int) $r['kast_id'] : null, 'kast' => (string) ($r['kast'] ?? ''),
                'min' => (int) $r['min_aantal'], 'max' => (int) $r['max_aantal'], 'vast' => (bool) $r['is_vast'], 'nood' => (bool) $r['nood']];
            $e['kasten'][] = $kast;
            $e['min'] += $kast['min'];
            $e['max'] += $kast['max'];
            if ($kast['vast'] && $e['kastId'] === null && $e['kast'] === '') { $e['kast'] = $kast['kast']; $e['kastId'] = $kast['kastId']; }
            unset($e);
        }
    }
    return $cache;
}

/**
 * Gecachete plekgegevens vergeten. Nodig als in hetzelfde verzoek buiten
 * deze functies om iets aan producten is veranderd en daarna weer gelezen wordt.
 */
function plekCacheLegen(): void {
    plekCache(true);
    vervangingVoorgangers(true);
}

/**
 * Vervanging (v1.1.28): een artikel dat 'Niet leverbaar' is met een
 * vervangend artikel houdt zijn plekken (min/max, kast); die worden
 * aangevuld met het vervangende artikel. Geeft per vervangend (Actief)
 * artikel de EAN's van de artikelen die het vervangt. Een keten
 * (A vervangen door B, B ook niet leverbaar en vervangen door C) wordt
 * gevolgd tot het eerste Actieve artikel: C vult dan A en B aan.
 * @return array<string, list<string>>  vervanger-EAN => [voorganger-EAN, ...]
 */
function vervangingVoorgangers(bool $vernieuw = false): array {
    static $cache = null;
    if ($vernieuw) { $cache = null; return []; }
    if ($cache !== null) return $cache;
    $cache = [];
    $perId = [];
    foreach (db()->query('SELECT id, ean, status, vervangend_artikel_id FROM artikelen') as $r) $perId[(int) $r['id']] = $r;
    foreach ($perId as $r) {
        if ($r['status'] !== 'Niet leverbaar' || $r['vervangend_artikel_id'] === null) continue;
        $volgende = $perId[(int) $r['vervangend_artikel_id']] ?? null;
        $gezien = [(int) $r['id'] => true];
        while ($volgende !== null && $volgende['status'] === 'Niet leverbaar' && $volgende['vervangend_artikel_id'] !== null && !isset($gezien[(int) $volgende['id']])) {
            $gezien[(int) $volgende['id']] = true;
            $volgende = $perId[(int) $volgende['vervangend_artikel_id']] ?? null;
        }
        if ($volgende === null || $volgende['status'] !== 'Actief') continue;
        $cache[(string) $volgende['ean']][] = (string) $r['ean'];
    }
    return $cache;
}

/** Sleutel van een bekende locatie waar plekken voor bestaan, of null. */
function plekSleutel(string $locatie): ?string {
    $sleutel = locatieSleutel($locatie);
    if ($sleutel === null) return null;
    if (!str_starts_with($sleutel, 'extra_') && !in_array($sleutel, PLEK_VASTE_SLOTS, true)) return null;
    return $sleutel;
}

/** Id van een kast op een locatie; maakt hem aan als hij nog niet bestaat. */
function plekKastId(string $sleutel, string $kast): int {
    $pdo = db();
    $pdo->prepare('INSERT IGNORE INTO kasten (locatie_sleutel, naam) VALUES (:s, :n)')->execute([':s' => $sleutel, ':n' => $kast]);
    $st = $pdo->prepare('SELECT id FROM kasten WHERE locatie_sleutel = :s AND naam = :n');
    $st->execute([':s' => $sleutel, ':n' => $kast]);
    return (int) $st->fetchColumn();
}

// ---------------------------------------------------------------------
// Lezen
// ---------------------------------------------------------------------

/**
 * Min, max en vaste kast van een product op een locatie.
 * $artikel is een rij uit artikelen (alleen 'ean' wordt gebruikt).
 * @return array{min:int, max:int, kast:string}
 */
function plekVan(array $artikel, string $locatie): array {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return PLEK_LEEG;
    $p = plekCache()[$artikel['ean']][$sleutel] ?? null;
    return $p === null ? PLEK_LEEG : ['min' => $p['min'], 'max' => $p['max'], 'kast' => $p['kast']];
}

/**
 * Min/max van een product op een locatie zónder de noodvoorraad-kasten
 * (bijv. de Noodset), voor het bewerkformulier: de Noodset heeft daar een
 * eigen blok, zodat niets dubbel telt (v1.1.8). Kast = de vaste kast.
 */
function plekVanZonderNood(array $artikel, string $locatie): array {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return PLEK_LEEG;
    $p = plekCache()[$artikel['ean']][$sleutel] ?? null;
    if ($p === null) return PLEK_LEEG;
    $min = 0; $max = 0;
    foreach ($p['kasten'] as $k) if (!$k['nood']) { $min += $k['min']; $max += $k['max']; }
    return ['min' => $min, 'max' => $max, 'kast' => $p['kast']];
}

/**
 * Alle noodvoorraad-kasten op actieve locaties (bijv. de Noodset), voor het
 * bewerkformulier van een product.
 * @return list<array{kastId:int, kast:string, locatie:string}>
 */
function plekNoodKasten(): array {
    $uit = [];
    foreach (db()->query("SELECT k.id, k.naam, l.naam AS locatie FROM kasten k JOIN locaties l ON l.sleutel = k.locatie_sleutel AND l.actief = 1 WHERE k.noodvoorraad = 1 ORDER BY l.volgorde, k.naam") as $r) {
        $uit[] = ['kastId' => (int) $r['id'], 'kast' => (string) $r['naam'], 'locatie' => (string) $r['locatie']];
    }
    return $uit;
}

/**
 * Veldsleutel kast_min_<id> / kast_max_<id> (min/max van één kast, bijv. de
 * Noodset) -> [soort, locatienaam, kastnaam], of null.
 * @return array{0:string, 1:string, 2:string}|null
 */
function plekKastVeld(string $sleutel): ?array {
    if (!preg_match('/^kast_(min|max)_(\d+)$/', $sleutel, $m)) return null;
    $st = db()->prepare('SELECT k.naam, l.naam AS locatie FROM kasten k JOIN locaties l ON l.sleutel = k.locatie_sleutel WHERE k.id = :id');
    $st->execute([':id' => (int) $m[2]]);
    $r = $st->fetch();
    return $r ? [$m[1], (string) $r['locatie'], (string) $r['naam']] : null;
}

/** Zelfde als plekVan(), op ean. */
function plekVanEan(string $ean, string $locatie): array {
    return plekVan(['ean' => $ean], $locatie);
}

/**
 * Min/max voor een artikel op een locatie, als [min, max].
 *
 * Elke locatie heeft een min en een max. Voor het magazijn is de min het
 * echte bestelpunt bij de leverancier. Voor kamers is de min optioneel:
 * 0 = "par"-model (alles onder de max is een gat), > 0 = pas bijvullen
 * als de voorraad onder de min zakt, en dan tot de max -- zie
 * locatieHeeftGat() in includes/voorraad.php.
 */
function artikelMinMax(array $artikel, string $locatie): array {
    $p = plekVan($artikel, $locatie);
    return [$p['min'], $p['max']];
}

/** Vaste kast van een artikel op een locatie ('' = geen). Elke locatie heeft kasten, ook de kar. */
function artikelKastlocatie(array $artikel, string $locatie): string {
    return plekVan($artikel, $locatie)['kast'];
}

/** Naam van een extra locatie bij haar sleutel ('extra_<id>'), ook als ze uit staat. */
function plekExtraLocatieNaam(string $sleutel): ?string {
    static $namen = null;
    if ($namen === null) {
        $namen = [];
        foreach (getLocatiesExtra() as $l) $namen['extra_' . $l['id']] = (string) $l['naam'];
    }
    return $namen[$sleutel] ?? null;
}

/**
 * Plekken op extra locaties die voor dit product zijn ingesteld, per locatienaam.
 * @return array<string, array{min:int, max:int, kast:string}>
 */
function plekkenExtraVan(string $ean): array {
    $uit = [];
    foreach (plekCache()[$ean] ?? [] as $sleutel => $p) {
        $naam = str_starts_with((string) $sleutel, 'extra_') ? plekExtraLocatieNaam((string) $sleutel) : null;
        if ($naam !== null) $uit[$naam] = ['min' => $p['min'], 'max' => $p['max'], 'kast' => $p['kast']];
    }
    return $uit;
}

/**
 * Heeft een product ergens een min/max en ergens een kast? Voor de
 * compleetheidscontrole (Taken -> Onvolledige productgegevens).
 * Vaste locaties tellen altijd mee (ook als ze uit staan), extra locaties
 * alleen als ze actief zijn. Bij kamers en extra locaties telt alleen de
 * max (de min is daar optioneel), bij het magazijn ook de min.
 * @return array{heeftMinMax:bool, heeftKastlocatie:bool}
 */
function plekCompleetheid(array $artikel): array {
    static $actiefExtra = null;
    if ($actiefExtra === null) {
        $actiefExtra = [];
        foreach (getLocatiesExtra() as $l) if ($l['actief']) $actiefExtra['extra_' . $l['id']] = true;
    }
    $heeftMinMax = false;
    $heeftKast = false;
    foreach (plekCache()[$artikel['ean']] ?? [] as $sleutel => $p) {
        $sleutel = (string) $sleutel;
        $vast = in_array($sleutel, PLEK_VASTE_SLOTS, true);
        if (!$vast && !isset($actiefExtra[$sleutel])) continue;
        if ($p['max'] > 0 || ($sleutel === 'berging' && $p['min'] > 0)) $heeftMinMax = true;
        if (trim($p['kast']) !== '') $heeftKast = true;
    }
    return ['heeftMinMax' => $heeftMinMax, 'heeftKastlocatie' => $heeftKast];
}

/**
 * Alle actieve extra locaties voor één artikel, met min/max (0 als er
 * niets is ingesteld) -- voor het bewerkformulier.
 */
function getArtikelLocatieExtraOverzicht(string $ean): array {
    $result = [];
    foreach (getLocatiesExtra() as $loc) {
        if (!$loc['actief']) continue;
        $p = plekCache()[$ean]['extra_' . $loc['id']] ?? null;
        if ($p !== null) unset($p['kastId']);
        $result[] = [
            'locatie_extra_id' => (int) $loc['id'],
            'locatie_naam' => $loc['naam'],
            'min_aantal' => $p ? $p['min'] : 0,
            'max_aantal' => $p ? $p['max'] : 0,
            'kastlocatie' => ($p && $p['kast'] !== '') ? $p['kast'] : null,
        ];
    }
    return $result;
}

// ---------------------------------------------------------------------
// Kasten
// ---------------------------------------------------------------------

/** Is dit een locatie waar kasten bij horen? */
function plekLocatieHeeftKasten(string $locatie): bool {
    return plekSleutel($locatie) !== null;
}

/**
 * Kastnamen die op een locatie als vaste kast van een product voorkomen.
 * $zonderAutomatisch: producten met besteltype Automatisch overslaan (een
 * magazijn dat Logistiek beheert, migratie 048).
 * @return list<string>
 */
function plekKastNamen(string $locatie, bool $zonderAutomatisch = false): array {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return [];
    $join = $zonderAutomatisch ? " JOIN artikelen a ON a.ean = p.ean AND a.besteltype <> 'Automatisch'" : '';
    $stmt = db()->prepare(
        "SELECT DISTINCT k.naam FROM product_plek p JOIN kasten k ON k.id = p.kast_id$join
         WHERE p.locatie_sleutel = :s ORDER BY k.naam"
    );
    $stmt->execute([':s' => $sleutel]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Aantal producten per kast op een locatie (alleen kasten met producten).
 * @return list<array{naam:string, aantal:int}>
 */
function plekKastAantallen(string $locatie): array {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return [];
    $stmt = db()->prepare(
        'SELECT k.naam, COUNT(*) AS aantal FROM product_plek p JOIN kasten k ON k.id = p.kast_id
         WHERE p.locatie_sleutel = :s GROUP BY k.id, k.naam'
    );
    $stmt->execute([':s' => $sleutel]);
    return array_map(fn($r) => ['naam' => (string) $r['naam'], 'aantal' => (int) $r['aantal']], $stmt->fetchAll());
}

/** Eans van de producten met deze kast als vaste kast op deze locatie. @return list<string> */
function plekEansInKast(string $locatie, string $kast): array {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return [];
    $stmt = db()->prepare(
        'SELECT p.ean FROM product_plek p JOIN kasten k ON k.id = p.kast_id
         WHERE p.locatie_sleutel = :s AND k.naam = :k'
    );
    $stmt->execute([':s' => $sleutel, ':k' => $kast]);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Alle kastnamen die ergens als vaste kast van een product in gebruik zijn. @return list<string> */
function plekAlleKastNamen(): array {
    return array_map('strval', db()->query(
        'SELECT DISTINCT k.naam FROM product_plek p JOIN kasten k ON k.id = p.kast_id'
    )->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Hernoemt een kast op een locatie. Bestaat de nieuwe naam daar al, dan
 * worden de twee kasten samengevoegd: plekken (min/max opgeteld) en
 * voorraad gaan mee. Geeft het aantal producten terug dat in de kast lag.
 * (Teldatums in kast_tellingen: zie hernoemKast().)
 */
function plekHernoemKast(string $locatie, string $oud, string $nieuw): int {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return 0;
    $pdo = db();
    $zoek = $pdo->prepare('SELECT id FROM kasten WHERE locatie_sleutel = :s AND naam = :n');
    $zoek->execute([':s' => $sleutel, ':n' => $oud]);
    $oudId = $zoek->fetchColumn();
    if ($oudId === false) return 0;
    $oudId = (int) $oudId;
    $st = $pdo->prepare('SELECT DISTINCT ean FROM product_plek WHERE kast_id = :k');
    $st->execute([':k' => $oudId]);
    $eans = array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));

    $zoek->execute([':s' => $sleutel, ':n' => $nieuw]);
    $nieuwId = $zoek->fetchColumn();
    if ($nieuwId !== false && (int) $nieuwId !== $oudId) {
        $nieuwId = (int) $nieuwId;
        // Samenvoegen. Producten met een plek in beide kasten: optellen.
        foreach ($pdo->query("SELECT o.id AS oid, n.id AS nid, o.min_aantal + n.min_aantal AS mi, o.max_aantal + n.max_aantal AS ma, GREATEST(o.is_vast, n.is_vast) AS v
                              FROM product_plek o JOIN product_plek n ON n.ean = o.ean AND n.locatie_sleutel = o.locatie_sleutel AND n.kast_id = $nieuwId
                              WHERE o.kast_id = $oudId")->fetchAll() as $r) {
            $pdo->prepare('UPDATE product_plek SET min_aantal = :mi, max_aantal = :ma, is_vast = :v WHERE id = :id')
                ->execute([':mi' => $r['mi'], ':ma' => $r['ma'], ':v' => $r['v'], ':id' => $r['nid']]);
            $pdo->prepare('DELETE FROM product_plek WHERE id = :id')->execute([':id' => $r['oid']]);
        }
        $pdo->prepare('UPDATE product_plek SET kast_id = :nieuw WHERE kast_id = :oud')->execute([':nieuw' => $nieuwId, ':oud' => $oudId]);
        // De voorraad ligt nu in de samengevoegde kast.
        $pdo->prepare('UPDATE transactielog SET kast_id = :nieuw WHERE kast_id = :oud')->execute([':nieuw' => $nieuwId, ':oud' => $oudId]);
        $pdo->prepare('DELETE FROM kasten WHERE id = :id')->execute([':id' => $oudId]);
    } else {
        $pdo->prepare('UPDATE kasten SET naam = :n WHERE id = :id')->execute([':n' => $nieuw, ':id' => $oudId]);
    }
    plekCache(true);
    return count($eans);
}

// ---------------------------------------------------------------------
// Voorraad per kast (stap 1c, migratie 058: transactielog.kast_id)
// ---------------------------------------------------------------------

/** Id van de vaste kast van een product op een locatie, of null. */
function plekVasteKastId(string $ean, string $locatie): ?int {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return null;
    $eigen = plekCache()[$ean][$sleutel]['kastId'] ?? null;
    if ($eigen !== null || isset(plekCache()[$ean][$sleutel])) return $eigen;
    // v1.1.28: geen eigen plek hier, maar vervangt het een niet-leverbaar
    // artikel dat hier wel een kast heeft: dan komt het in die kast.
    foreach (vervangingVoorgangers()[$ean] ?? [] as $oud) {
        if (($k = plekCache()[$oud][$sleutel]['kastId'] ?? null) !== null) return $k;
    }
    return null;
}

/**
 * Voorraad van één product op één locatie per kast: [kast_id => aantal],
 * met 0 als sleutel voor boekingen zonder kast. $perLot: alleen dit lot
 * (en deze vervaldatum).
 * @return array<int, int>
 */
function plekVoorraadPerKast(string $ean, string $locatie, bool $perLot = false, ?string $lot = null, ?string $vervaldatum = null): array {
    $in = sqlInList(TRANSACTIETYPES_INKOMEND);
    $uit = sqlInList(TRANSACTIETYPES_UITGAAND);
    $waar = 'ean = :ean AND locatie = :loc';
    $params = [':ean' => $ean, ':loc' => $locatie];
    if ($perLot) {
        $waar .= ' AND lot <=> :lot AND vervaldatum <=> :verval';
        $params += [':lot' => $lot, ':verval' => $vervaldatum];
    }
    $st = db()->prepare(
        "SELECT COALESCE(kast_id, 0) AS kast,
                SUM(CASE WHEN transactietype IN ($in) THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN ($uit) THEN hoeveelheid ELSE 0 END) AS huidig
         FROM transactielog WHERE $waar GROUP BY COALESCE(kast_id, 0)"
    );
    $st->execute($params);
    $uitkomst = [];
    foreach ($st->fetchAll() as $r) $uitkomst[(int) $r['kast']] = (int) $r['huidig'];
    return $uitkomst;
}

/**
 * De kasten van een product op een locatie, vaste kast eerst, met de
 * voorraad per kast.
 * @return list<array{kastId:?int, kast:string, min:int, max:int, vast:bool, voorraad:int}>
 */
function plekKastenVan(string $ean, string $locatie): array {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return [];
    $voorraad = plekVoorraadPerKast($ean, $locatie);
    $uit = [];
    foreach (plekCache()[$ean][$sleutel]['kasten'] ?? [] as $k) {
        $uit[] = $k + ['voorraad' => $voorraad[$k['kastId'] ?? 0] ?? 0];
    }
    return $uit;
}

/**
 * Kasten die bij het scannen als eigen keuze verschijnen (kasten.als_scanlocatie,
 * V2 stap 1d), bijvoorbeeld de Noodbak in de Container: de laborant kiest
 * "Noodbak" en Stocuro boekt op die kast van de Container.
 * @return array<string, array{locatie:string, kastId:int, kast:string, nood:bool, volgorde:int}> naam => kast
 */
function plekScanAliassen(): array {
    static $map = null;
    if ($map === null) {
        $map = [];
        $locatieNaam = [];
        foreach (getLocatieInstellingen() as $l) if ($l['actief']) $locatieNaam[$l['slot']] = [$l['naam'], (int) $l['volgorde']];
        foreach (getLocatiesExtra() as $l) if ($l['actief']) $locatieNaam['extra_' . $l['id']] = [$l['naam'], (int) $l['volgorde']];
        try {
            $rows = db()->query('SELECT id, locatie_sleutel, naam, noodvoorraad FROM kasten WHERE als_scanlocatie = 1 ORDER BY naam')->fetchAll();
        } catch (Throwable $e) {
            $rows = []; // migratie 060 nog niet uitgevoerd
        }
        foreach ($rows as $r) {
            if (!isset($locatieNaam[$r['locatie_sleutel']]) || isset($map[$r['naam']])) continue;
            $map[(string) $r['naam']] = ['locatie' => $locatieNaam[$r['locatie_sleutel']][0], 'kastId' => (int) $r['id'], 'kast' => (string) $r['naam'],
                'nood' => (bool) $r['noodvoorraad'], 'volgorde' => $locatieNaam[$r['locatie_sleutel']][1]];
        }
    }
    return $map;
}

/** De kast achter een scankeuze als "Noodset", of null als het een gewone locatie is. */
function plekScanAlias(string $naam): ?array {
    return plekScanAliassen()[$naam] ?? null;
}

/** Voorraad van een product in één kast (optioneel alleen dit lot; null = lot onbekend/leeg). */
function plekVoorraadInKast(string $ean, string $locatie, int $kastId, bool $perLot = false, ?string $lot = null): int {
    $in = sqlInList(TRANSACTIETYPES_INKOMEND);
    $uit = sqlInList(TRANSACTIETYPES_UITGAAND);
    $st = db()->prepare(
        "SELECT SUM(CASE WHEN transactietype IN ($in) THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN ($uit) THEN hoeveelheid ELSE 0 END)
         FROM transactielog WHERE ean = :ean AND locatie = :loc AND kast_id = :k" . ($perLot ? ' AND lot <=> :lot' : '')
    );
    $params = [':ean' => $ean, ':loc' => $locatie, ':k' => $kastId];
    if ($perLot) $params[':lot'] = $lot;
    $st->execute($params);
    return (int) $st->fetchColumn();
}

/**
 * Indeling van de kasten op een locatie (V2 stap 1d): per kastnaam de
 * bovenliggende kast (een kar met laden), het aantal laden eronder en de
 * vlaggen noodvoorraad en scankeuze.
 * @return array<string, array{id:int, ouder:?string, kinderen:int, nood:bool, scan:bool}>
 */
function plekKastIndeling(string $locatie): array {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return [];
    try {
        $st = db()->prepare(
            'SELECT k.id, k.naam, o.naam AS ouder, k.noodvoorraad, k.als_scanlocatie,
                    (SELECT COUNT(*) FROM kasten c WHERE c.ouder_id = k.id) AS kinderen
             FROM kasten k LEFT JOIN kasten o ON o.id = k.ouder_id WHERE k.locatie_sleutel = :s'
        );
        $st->execute([':s' => $sleutel]);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return []; // migratie 060 nog niet uitgevoerd
    }
    $uit = [];
    foreach ($rows as $r) {
        $uit[(string) $r['naam']] = ['id' => (int) $r['id'], 'ouder' => $r['ouder'] !== null ? (string) $r['ouder'] : null,
            'kinderen' => (int) $r['kinderen'], 'nood' => (bool) $r['noodvoorraad'], 'scan' => (bool) $r['als_scanlocatie']];
    }
    return $uit;
}

/**
 * Waar ligt elk lot van een product: per locatie, lot en vervaldatum de
 * kasten met hun aantal (alleen wat niet op 0 staat).
 * @return array<string, list<array{kast:string, aantal:int, nood:bool}>> sleutel locatie|lot|vervaldatum
 */
function plekLotKasten(string $ean): array {
    $in = sqlInList(TRANSACTIETYPES_INKOMEND);
    $uit = sqlInList(TRANSACTIETYPES_UITGAAND);
    $st = db()->prepare(
        "SELECT t.locatie, t.lot, t.vervaldatum, k.naam AS kast, COALESCE(k.noodvoorraad, 0) AS nood,
                SUM(CASE WHEN t.transactietype IN ($in) THEN t.hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN t.transactietype IN ($uit) THEN t.hoeveelheid ELSE 0 END) AS aantal
         FROM transactielog t LEFT JOIN kasten k ON k.id = t.kast_id
         WHERE t.ean = :ean GROUP BY t.locatie, t.lot, t.vervaldatum, t.kast_id, k.naam, k.noodvoorraad HAVING aantal <> 0
         ORDER BY k.noodvoorraad, k.naam"
    );
    $st->execute([':ean' => $ean]);
    $uit = [];
    foreach ($st->fetchAll() as $r) {
        $uit[$r['locatie'] . '|' . $r['lot'] . '|' . $r['vervaldatum']][] = ['kast' => (string) ($r['kast'] ?? ''), 'aantal' => (int) $r['aantal'], 'nood' => (bool) $r['nood']];
    }
    return $uit;
}

/** Ligt een product op een locatie (ook) in een noodvoorraad-kast? (zonder databasevraag) */
function plekHeeftNoodkast(string $ean, string $locatie): bool {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return false;
    foreach (plekCache()[$ean][$sleutel]['kasten'] ?? [] as $k) if ($k['nood']) return true;
    return false;
}

/** In hoeveel kasten ligt een product op een locatie (zonder databasevraag). */
function plekAantalKasten(string $ean, string $locatie): int {
    $sleutel = plekSleutel($locatie);
    return $sleutel === null ? 0 : count(plekCache()[$ean][$sleutel]['kasten'] ?? []);
}

/** Id van een bestaande kast op een locatie, of null. */
function plekBestaandeKastId(string $locatie, string $kast): ?int {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return null;
    $st = db()->prepare('SELECT id FROM kasten WHERE locatie_sleutel = :s AND naam = :n');
    $st->execute([':s' => $sleutel, ':n' => $kast]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int) $id;
}

/**
 * Voorraad in één kast per product en lot (alleen regels die niet op 0 staan).
 * @return list<array{ean:string, lot:?string, vervaldatum_sql:?string, huidig:int}>
 */
function plekKastVoorraadPerLot(string $locatie, string $kast): array {
    $kastId = plekBestaandeKastId($locatie, $kast);
    if ($kastId === null) return [];
    $in = sqlInList(TRANSACTIETYPES_INKOMEND);
    $uit = sqlInList(TRANSACTIETYPES_UITGAAND);
    $st = db()->prepare(
        "SELECT ean, lot, vervaldatum,
                SUM(CASE WHEN transactietype IN ($in) THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN ($uit) THEN hoeveelheid ELSE 0 END) AS huidig
         FROM transactielog WHERE kast_id = :k AND locatie = :loc
         GROUP BY ean, lot, vervaldatum HAVING huidig <> 0"
    );
    $st->execute([':k' => $kastId, ':loc' => $locatie]);
    return array_map(fn($r) => ['ean' => (string) $r['ean'], 'lot' => $r['lot'], 'vervaldatum_sql' => $r['vervaldatum'], 'huidig' => (int) $r['huidig']], $st->fetchAll());
}

/**
 * Verplaatst voorraad binnen een locatie van de ene kast naar de andere
 * (per lot een "Verplaatsing uit" en een "Verplaatsing in" in één batch).
 * $aantalPerLot: null = alle positieve voorraad; anders [lotsleutel => max
 * aantal] met lotsleutel = lot . '|' . vervaldatum. Geeft het aantal stuks terug.
 */
function plekVerplaatsVoorraad(string $ean, string $locatie, ?int $vanKastId, ?int $naarKastId, string $opmerking, ?string $door = null, ?array $aantalPerLot = null): int {
    if ($vanKastId === $naarKastId) return 0;
    require_once __DIR__ . '/transacties.php';
    $in = sqlInList(TRANSACTIETYPES_INKOMEND);
    $uit = sqlInList(TRANSACTIETYPES_UITGAAND);
    $st = db()->prepare(
        "SELECT lot, vervaldatum, MAX(productnaam) AS naam, MAX(prijs_op_moment) AS prijs,
                SUM(CASE WHEN transactietype IN ($in) THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN ($uit) THEN hoeveelheid ELSE 0 END) AS huidig
         FROM transactielog WHERE ean = :ean AND locatie = :loc AND kast_id <=> :kast
         GROUP BY lot, vervaldatum HAVING huidig > 0"
    );
    $st->execute([':ean' => $ean, ':loc' => $locatie, ':kast' => $vanKastId]);
    $rijen = $st->fetchAll();
    if (!$rijen) return 0;
    $naamSt = db()->prepare('SELECT productnaam, prijs FROM artikelen WHERE ean = :ean');
    $naamSt->execute([':ean' => $ean]);
    $artikel = $naamSt->fetch() ?: ['productnaam' => '', 'prijs' => 0];
    $t = date('Y-m-d H:i:s');
    $batch = nieuweBatchId();
    $totaal = 0;
    foreach ($rijen as $r) {
        $aantal = (int) $r['huidig'];
        if ($aantalPerLot !== null) $aantal = min($aantal, (int) ($aantalPerLot[$r['lot'] . '|' . $r['vervaldatum']] ?? 0));
        if ($aantal <= 0) continue;
        foreach ([['Verplaatsing uit', $vanKastId], ['Verplaatsing in', $naarKastId]] as [$type, $kast]) {
            insertTransactieRegel($t, $ean, $r['lot'], $r['vervaldatum'], $locatie, $type, $aantal, (float) $artikel['prijs'],
                null, null, $opmerking, null, (string) $artikel['productnaam'], $door, $batch, $kast);
        }
        $totaal += $aantal;
    }
    return $totaal;
}

/**
 * Over welke kast(en) wordt een boeking verdeeld?
 *   - Inkomend (ontvangst, verplaatsing in, telling: overschot): de vaste kast.
 *   - Uitgaand (verbruik, verplaatsing uit, retour, telling: tekort,
 *     vervallen): uit de kast(en) waar dit lot ligt; eerst de vaste kast,
 *     daarna de kast met de meeste voorraad. Is er nergens genoeg, dan gaat
 *     de rest naar de vaste kast (voorkomNegatieveVoorraad() corrigeert).
 *   - Correctie: negatieve voorraad: de kast die (voor dit lot) negatief staat.
 * Besloten 6 december 2026: de laborant kiest geen kast; Stocuro doet het.
 * @return list<array{0:?int, 1:int}> [kast_id of null, aantal]
 */
function plekKastenVoorBoeking(string $ean, string $locatie, ?string $lot, ?string $vervaldatum, string $type, int $aantal): array {
    $vast = plekVasteKastId($ean, $locatie);
    $uitgaand = in_array($type, TRANSACTIETYPES_UITGAAND, true);
    if (in_array($type, ['Ontvangst', 'Verplaatsing in'], true)) return plekVerdeelInkomend($ean, $locatie, $vast, $aantal);
    if (!$uitgaand && $type !== 'Correctie: negatieve voorraad') return [[$vast, $aantal]];

    $perKast = plekVoorraadPerKast($ean, $locatie, true, $lot, $vervaldatum);
    if (!$uitgaand) {
        // Correctie: de laagste (negatieve) kast.
        asort($perKast);
        $laagste = array_key_first($perKast);
        return ($laagste !== null && $perKast[$laagste] < 0) ? [[$laagste ?: null, $aantal]] : [[$vast, $aantal]];
    }

    $kandidaten = array_filter($perKast, fn($n) => $n > 0);
    // Volgorde: vaste kast, dan de kast met de meeste voorraad; noodvoorraad
    // (bijv. de Noodbak) altijd als laatste.
    $nood = [];
    foreach (plekCache()[$ean][plekSleutel($locatie) ?? ''] ['kasten'] ?? [] as $k) if ($k['nood'] && $k['kastId'] !== null) $nood[$k['kastId']] = true;
    uksort($kandidaten, function ($a, $b) use ($kandidaten, $vast, $nood) {
        $va = isset($nood[$a]) ? 2 : (($vast !== null && $a === $vast) ? 0 : 1);
        $vb = isset($nood[$b]) ? 2 : (($vast !== null && $b === $vast) ? 0 : 1);
        return $va <=> $vb ?: $kandidaten[$b] <=> $kandidaten[$a] ?: $a <=> $b;
    });
    $verdeling = [];
    $rest = $aantal;
    foreach ($kandidaten as $kast => $beschikbaar) {
        if ($rest <= 0) break;
        $deel = min($rest, $beschikbaar);
        $verdeling[] = [$kast ?: null, $deel];
        $rest -= $deel;
    }
    if ($rest > 0) {
        $restKast = $vast ?? (array_key_first($kandidaten) ?: null);
        foreach ($verdeling as &$d) if ($d[0] === $restKast) { $d[1] += $rest; $rest = 0; break; }
        unset($d);
        if ($rest > 0) $verdeling[] = [$restKast, $rest];
    }
    return $verdeling;
}

/**
 * Inkomende voorraad (ontvangst, bijvullen) over de kasten verdelen naar
 * wat er per kast ontbreekt tot de max; eerst de vaste kast. Wat over is
 * (of als er niets ontbreekt) gaat naar de vaste kast.
 * @return list<array{0:?int, 1:int}>
 */
function plekVerdeelInkomend(string $ean, string $locatie, ?int $vast, int $aantal): array {
    $kasten = plekKastenVan($ean, $locatie);
    if (count($kasten) < 2) return [[$vast, $aantal]];
    // Noodvoorraad eerst aanvullen (die moet compleet zijn), dan de vaste
    // kast, dan de rest.
    usort($kasten, fn($a, $b) => ($b['nood'] <=> $a['nood']) ?: ($b['vast'] <=> $a['vast']));
    $verdeling = [];
    $rest = $aantal;
    foreach ($kasten as $k) {
        $tekort = $k['max'] - max(0, $k['voorraad']);
        if ($tekort <= 0 || $rest <= 0) continue;
        $deel = min($rest, $tekort);
        $verdeling[$k['kastId'] ?? 0] = $deel;
        $rest -= $deel;
    }
    if ($rest > 0) $verdeling[$vast ?? 0] = ($verdeling[$vast ?? 0] ?? 0) + $rest;
    $uit = [];
    foreach ($verdeling as $kast => $n) $uit[] = [$kast ?: null, $n];
    return $uit;
}

// ---------------------------------------------------------------------
// Schrijven
// ---------------------------------------------------------------------

/**
 * Klopt min <= max als deze waarden gezet worden? null = huidige waarde
 * houden. Geeft een foutmelding (minMaxFout()) of null.
 */
function plekFout(string $ean, string $locatie, ?int $min, ?int $max): ?string {
    if ($min === null && $max === null) return null;
    $huidig = plekVanEan($ean, $locatie);
    return minMaxFout($locatie, $min ?? $huidig['min'], $max ?? $huidig['max']);
}

/**
 * Schrijft min, max en/of vaste kast voor één product op één locatie (het
 * niveau van het bewerkformulier en de inventarisatie).
 *   - $kast === false: vaste kast ongemoeid. Een kastnaam: die wordt de
 *     vaste kast. Had het product die kast nog niet, dan verhuist de oude
 *     vaste kast (met zijn voorraad) naar de nieuwe. null/'': de vaste kast
 *     vervalt (de voorraad blijft op de locatie, zonder kast).
 *   - $min/$max === null: ongemoeid. Ligt het product in meerdere kasten,
 *     dan gaat het verschil naar de vaste kast (de andere kasten houden hun
 *     eigen min/max; zie zetKastPlek() om een kast los te zetten).
 * Negatieve getallen worden 0. Roep eerst plekFout() aan: de database
 * weigert per kast een min boven de max.
 */
function zetPlek(string $ean, string $locatie, ?int $min, ?int $max, string|null|false $kast, ?string $door = null, bool $zonderNood = false): void {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) throw new RuntimeException('Onbekende locatie');
    $pdo = db();

    if ($kast !== false) {
        $naam = trim((string) $kast);
        $huidig = plekCache()[$ean][$sleutel] ?? null;
        $vasteRij = null;
        foreach ($huidig['kasten'] ?? [] as $k) if ($k['vast']) { $vasteRij = $k; break; }
        if ($naam === '') {
            // Geen vaste kast meer: de vaste plek wordt "zonder kast".
            if ($vasteRij !== null && $vasteRij['kastId'] !== null) {
                plekVerplaatsVoorraad($ean, $locatie, $vasteRij['kastId'], null, "Kast \"{$vasteRij['kast']}\" vervallen", $door);
                plekVoegSamen($ean, $sleutel, $vasteRij['kastId'], null);
            }
        } else {
            $nieuwId = plekKastId($sleutel, $naam);
            $heeftAl = false;
            foreach ($huidig['kasten'] ?? [] as $k) if ($k['kastId'] === $nieuwId) $heeftAl = true;
            if ($heeftAl) {
                plekMaakVast($ean, $sleutel, $nieuwId);
            } elseif ($vasteRij !== null) {
                // Verhuizen: de vaste plek gaat met voorraad en al naar de nieuwe kast.
                plekVerplaatsVoorraad($ean, $locatie, $vasteRij['kastId'], $nieuwId,
                    'Kast gewijzigd: ' . ($vasteRij['kast'] !== '' ? $vasteRij['kast'] : 'zonder kast') . " → $naam", $door);
                plekVoegSamen($ean, $sleutel, $vasteRij['kastId'], $nieuwId);
            } else {
                $pdo->prepare('INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast) VALUES (:e, :s, :k, 1)')
                    ->execute([':e' => $ean, ':s' => $sleutel, ':k' => $nieuwId]);
                // v1.1.11: had het product hier nog geen plek, maar wel voorraad
                // "zonder kast" (bijv. aangemaakt tijdens een scan, of geboekt op
                // een locatie waar het niet lag), dan gaat die voorraad mee naar
                // de nieuwe kast in plaats van los achter te blijven.
                plekVerplaatsVoorraad($ean, $locatie, null, $nieuwId, "Kast toegekend: zonder kast → $naam", $door);
            }
        }
        plekCache(true);
    }

    if ($min !== null || $max !== null) {
        $huidig = plekCache()[$ean][$sleutel] ?? null;
        if ($huidig === null && max(0, (int) $min) === 0 && max(0, (int) $max) === 0) {
            // Niets in te stellen (bijv. een bewerkformulier dat min/max 0 meestuurt
            // voor een locatie waar het product niet ligt): geen lege plek aanmaken.
        } elseif ($huidig === null) {
            $pdo->prepare('INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (:e, :s, NULL, 1, :mi, :ma)')
                ->execute([':e' => $ean, ':s' => $sleutel, ':mi' => max(0, (int) $min), ':ma' => max(0, (int) $max)]);
        } else {
            // $zonderNood (bewerkformulier, v1.1.8): de opgegeven min/max gaan
            // over de kasten zonder noodvoorraad; de Noodset blijft ongemoeid.
            $kasten = $zonderNood ? array_values(array_filter($huidig['kasten'], fn($k) => !$k['nood'])) : $huidig['kasten'];
            if (!$kasten) {
                // Alleen een noodvoorraad-kast: een gewone plek (zonder kast) erbij, als er iets in te stellen is.
                if (max(0, (int) $min) > 0 || max(0, (int) $max) > 0) {
                    $pdo->prepare('INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (:e, :s, NULL, 0, :mi, :ma)')
                        ->execute([':e' => $ean, ':s' => $sleutel, ':mi' => max(0, (int) $min), ':ma' => max(0, (int) $max)]);
                }
                plekCache(true);
                return;
            }
            $vasteRij = null;
            foreach ($kasten as $k) if ($k['vast']) { $vasteRij = $k; break; }
            $vasteRij ??= $kasten[0];
            $overigMin = 0; $overigMax = 0;
            foreach ($kasten as $k) {
                if ($k['kastId'] === $vasteRij['kastId']) continue;
                $overigMin += $k['min']; $overigMax += $k['max'];
            }
            $nieuwMin = $min !== null ? max(0, max(0, $min) - $overigMin) : $vasteRij['min'];
            $nieuwMax = $max !== null ? max(0, max(0, $max) - $overigMax) : $vasteRij['max'];
            $pdo->prepare('UPDATE product_plek SET min_aantal = :mi, max_aantal = :ma WHERE ean = :e AND locatie_sleutel = :s AND kast_id <=> :k')
                ->execute([':mi' => $nieuwMin, ':ma' => $nieuwMax, ':e' => $ean, ':s' => $sleutel, ':k' => $vasteRij['kastId']]);
        }
        plekCache(true);
    }
}

/**
 * Min/max van één kast van een product zetten; maakt de plek aan als het
 * product nog niet in die kast lag (geen vaste kast, tenzij het product op
 * deze locatie nog nergens lag). null = ongemoeid.
 */
function zetKastPlek(string $ean, string $locatie, string $kast, ?int $min, ?int $max): void {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) throw new RuntimeException('Onbekende locatie');
    $kast = trim($kast);
    if ($kast === '') throw new RuntimeException('Kies een kast');
    $kastId = plekKastId($sleutel, $kast);
    $pdo = db();
    $bestaand = null;
    foreach (plekCache()[$ean][$sleutel]['kasten'] ?? [] as $k) if ($k['kastId'] === $kastId) $bestaand = $k;
    if ($bestaand === null) {
        $eerste = empty(plekCache()[$ean][$sleutel]['kasten']);
        $pdo->prepare('INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (:e, :s, :k, :v, :mi, :ma)')
            ->execute([':e' => $ean, ':s' => $sleutel, ':k' => $kastId, ':v' => $eerste ? 1 : 0, ':mi' => max(0, (int) $min), ':ma' => max(0, (int) $max)]);
    } elseif ($min !== null || $max !== null) {
        $pdo->prepare('UPDATE product_plek SET min_aantal = :mi, max_aantal = :ma WHERE ean = :e AND locatie_sleutel = :s AND kast_id = :k')
            ->execute([':mi' => $min !== null ? max(0, $min) : $bestaand['min'], ':ma' => $max !== null ? max(0, $max) : $bestaand['max'],
                ':e' => $ean, ':s' => $sleutel, ':k' => $kastId]);
    }
    plekCache(true);
}

/** Klopt min <= max voor één kast? Geeft een foutmelding of null. */
function kastPlekFout(string $ean, string $locatie, string $kast, ?int $min, ?int $max): ?string {
    $huidig = ['min' => 0, 'max' => 0];
    foreach (plekKastenVan($ean, $locatie) as $k) if (mb_strtolower($k['kast']) === mb_strtolower(trim($kast))) $huidig = $k;
    return minMaxFout($locatie . ' – ' . $kast, $min ?? $huidig['min'], $max ?? $huidig['max']);
}

/** Maak een kast de vaste kast van een product op een locatie (de plek moet bestaan). */
function maakVasteKast(string $ean, string $locatie, string $kast): void {
    $sleutel = plekSleutel($locatie);
    $kastId = plekBestaandeKastId($locatie, $kast);
    if ($sleutel === null || $kastId === null) throw new RuntimeException('Onbekende kast');
    plekMaakVast($ean, $sleutel, $kastId);
    plekCache(true);
}

/**
 * Haal een kast weg bij een product. Ligt er nog voorraad, dan gaat die
 * naar de vaste kast (of, als dit de vaste kast was, naar de volgende
 * kast; zonder andere kast blijft hij op de locatie zonder kast).
 */
function verwijderKastPlek(string $ean, string $locatie, string $kast, ?string $door = null): void {
    $sleutel = plekSleutel($locatie);
    $kastId = plekBestaandeKastId($locatie, $kast);
    if ($sleutel === null || $kastId === null) return;
    $kasten = plekCache()[$ean][$sleutel]['kasten'] ?? [];
    $deze = null; $andere = [];
    foreach ($kasten as $k) { if ($k['kastId'] === $kastId) $deze = $k; else $andere[] = $k; }
    if ($deze === null) return;
    $doel = null;
    foreach ($andere as $k) if ($k['vast']) $doel = $k;
    $doel ??= $andere[0] ?? null;
    plekVerplaatsVoorraad($ean, $locatie, $kastId, $doel['kastId'] ?? null, "Kast \"$kast\" vervallen voor dit product", $door);
    db()->prepare('DELETE FROM product_plek WHERE ean = :e AND locatie_sleutel = :s AND kast_id = :k')->execute([':e' => $ean, ':s' => $sleutel, ':k' => $kastId]);
    if ($deze['vast'] && $doel !== null) plekMaakVast($ean, $sleutel, $doel['kastId']);
    plekCache(true);
}

/** is_vast op precies deze plek (kast_id, null = zonder kast). */
function plekMaakVast(string $ean, string $sleutel, ?int $kastId): void {
    db()->prepare('UPDATE product_plek SET is_vast = (kast_id <=> :k) WHERE ean = :e AND locatie_sleutel = :s')
        ->execute([':k' => $kastId, ':e' => $ean, ':s' => $sleutel]);
}

/**
 * Zet de plek van kast $van om naar kast $naar (null = zonder kast). Had
 * het product al een plek in $naar, dan worden ze samengevoegd (min/max
 * opgeteld, vast als een van beide vast was).
 */
function plekVoegSamen(string $ean, string $sleutel, ?int $van, ?int $naar): void {
    $pdo = db();
    $st = $pdo->prepare('SELECT id, min_aantal, max_aantal, is_vast FROM product_plek WHERE ean = :e AND locatie_sleutel = :s AND kast_id <=> :k');
    $st->execute([':e' => $ean, ':s' => $sleutel, ':k' => $van]);
    $bron = $st->fetch();
    if (!$bron) return;
    $st->execute([':e' => $ean, ':s' => $sleutel, ':k' => $naar]);
    $doel = $st->fetch();
    if ($doel) {
        $pdo->prepare('UPDATE product_plek SET min_aantal = :mi, max_aantal = :ma, is_vast = :v WHERE id = :id')->execute([
            ':mi' => (int) $bron['min_aantal'] + (int) $doel['min_aantal'], ':ma' => (int) $bron['max_aantal'] + (int) $doel['max_aantal'],
            ':v' => max((int) $bron['is_vast'], (int) $doel['is_vast']), ':id' => $doel['id']]);
        $pdo->prepare('DELETE FROM product_plek WHERE id = :id')->execute([':id' => $bron['id']]);
    } else {
        $pdo->prepare('UPDATE product_plek SET kast_id = :k WHERE id = :id')->execute([':k' => $naar, ':id' => $bron['id']]);
    }
}

// ---------------------------------------------------------------------
// Veldsleutels van het bewerkformulier/de API
// ---------------------------------------------------------------------

/**
 * Vertaalt een veldsleutel naar [soort, locatienaam], of null als het
 * geen plekveld is. Soort: 'min', 'max' of 'kast'.
 *   min_ik / max_ik / locatie_ik (en hybok, kar, berging)
 *   extra_min_<id> / extra_max_<id>
 * @return array{0:string, 1:string}|null
 */
function plekVeld(string $sleutel): ?array {
    if (preg_match('/^(min|max|locatie)_(ik|hybok|kar|berging)$/', $sleutel, $m)) {
        $naam = locatieNaamVoorSlot($m[2]);
        return $naam === null ? null : [$m[1] === 'locatie' ? 'kast' : $m[1], $naam];
    }
    if (preg_match('/^extra_(min|max)_(\d+)$/', $sleutel, $m)) {
        $naam = plekExtraLocatieNaam('extra_' . (int) $m[2]);
        return $naam === null ? null : [$m[1], $naam];
    }
    return null;
}

/** Omgekeerde van plekVeld(): de veldsleutel voor een soort op een locatie, of null. */
function plekVeldSleutel(string $soort, string $locatie): ?string {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) return null;
    if (!str_starts_with($sleutel, 'extra_')) return ($soort === 'kast' ? 'locatie' : $soort) . '_' . $sleutel;
    return $soort === 'kast' ? null : 'extra_' . $soort . '_' . substr($sleutel, 6);
}
