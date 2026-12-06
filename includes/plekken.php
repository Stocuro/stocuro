<?php
/**
 * V2: één toegangslaag voor de "plek" van een product.
 *
 * Een plek = per product per locatie: de min, de max en de vaste kast.
 * Alle code leest en schrijft deze gegevens via de functies in dit
 * bestand. Alleen dit bestand weet hoe ze opgeslagen zijn.
 *
 * Opslag (stap 1b, migratie 057):
 *   - product_plek: één rij per product per locatie (ean, locatie_sleutel,
 *     kast_id, min_aantal, max_aantal);
 *   - kasten: elke kast is een rij (locatie_sleutel, naam), ook als er
 *     (nog) niets in ligt.
 * Een locatie heet hier bij zijn vaste sleutel (locatieSleutel(): 'ik',
 * 'hybok', 'kar', 'berging' of 'extra_<id>'), die een hernoeming overleeft.
 *
 * Overgangsfase: elke schrijfactie wordt daarnaast nog in de V1-opslag
 * bijgehouden (kolommen min_/max_/locatie_<slot> op artikelen en de tabel
 * artikel_locatie_extra), zodat terugdraaien naar v1.1.0 kan. Gelezen wordt
 * alleen nog uit product_plek. In stap 1e verdwijnt de V1-opslag.
 * tests/plekken_test.php controleert dat beide gelijk blijven.
 *
 * Velden in het bewerkformulier en de API heten nog min_ik, max_ik,
 * locatie_ik, extra_min_<id> en extra_max_<id>. Die sleutels worden hier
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
 * [ean][locatie_sleutel] => ['min' => int, 'max' => int, 'kast' => string].
 * $vernieuw = true leegt de cache (zetPlek() en plekHernoemKast() doen dat zelf).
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
            'SELECT p.ean, p.locatie_sleutel, p.min_aantal, p.max_aantal, p.kast_id, k.naam AS kast
             FROM product_plek p LEFT JOIN kasten k ON k.id = p.kast_id'
        )->fetchAll();
        foreach ($rows as $r) {
            $cache[$r['ean']][$r['locatie_sleutel']] = ['min' => (int) $r['min_aantal'], 'max' => (int) $r['max_aantal'], 'kast' => (string) ($r['kast'] ?? ''),
                'kastId' => $r['kast_id'] !== null ? (int) $r['kast_id'] : null];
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
 * worden de twee kasten samengevoegd. Geeft het aantal producten terug
 * dat in de kast lag. (Teldatums in kast_tellingen: zie hernoemKast().)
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
    $tel = $pdo->prepare('SELECT COUNT(*) FROM product_plek WHERE kast_id = :k');
    $tel->execute([':k' => $oudId]);
    $aantal = (int) $tel->fetchColumn();

    $zoek->execute([':s' => $sleutel, ':n' => $nieuw]);
    $nieuwId = $zoek->fetchColumn();
    if ($nieuwId !== false && (int) $nieuwId !== $oudId) {
        // Samenvoegen.
        $pdo->prepare('UPDATE product_plek SET kast_id = :nieuw WHERE kast_id = :oud')->execute([':nieuw' => (int) $nieuwId, ':oud' => $oudId]);
        $pdo->prepare('DELETE FROM kasten WHERE id = :id')->execute([':id' => $oudId]);
    } else {
        $pdo->prepare('UPDATE kasten SET naam = :n WHERE id = :id')->execute([':n' => $nieuw, ':id' => $oudId]);
    }

    plekV1HernoemKast($locatie, $oud, $nieuw);
    plekCache(true);
    return $aantal;
}

// ---------------------------------------------------------------------
// Voorraad per kast (stap 1c, migratie 058: transactielog.kast_id)
// ---------------------------------------------------------------------

/** Id van de vaste kast van een product op een locatie, of null. */
function plekVasteKastId(string $ean, string $locatie): ?int {
    $sleutel = plekSleutel($locatie);
    return $sleutel === null ? null : (plekCache()[$ean][$sleutel]['kastId'] ?? null);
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
    if (!$uitgaand && $type !== 'Correctie: negatieve voorraad') return [[$vast, $aantal]];

    $perKast = plekVoorraadPerKast($ean, $locatie, true, $lot, $vervaldatum);
    if (!$uitgaand) {
        // Correctie: de laagste (negatieve) kast.
        asort($perKast);
        $laagste = array_key_first($perKast);
        return ($laagste !== null && $perKast[$laagste] < 0) ? [[$laagste ?: null, $aantal]] : [[$vast, $aantal]];
    }

    $kandidaten = array_filter($perKast, fn($n) => $n > 0);
    uksort($kandidaten, function ($a, $b) use ($kandidaten, $vast) {
        $va = ($vast !== null && $a === $vast) ? 0 : 1;
        $vb = ($vast !== null && $b === $vast) ? 0 : 1;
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
 * Schrijft min, max en/of vaste kast voor één product op één locatie.
 * $min/$max === null laat die ongemoeid; $kast === false laat de kast
 * ongemoeid, null/'' maakt hem leeg. Negatieve getallen worden 0.
 * Roep eerst plekFout() aan: de database weigert min > max (CHECK).
 */
function zetPlek(string $ean, string $locatie, ?int $min, ?int $max, string|null|false $kast): void {
    $sleutel = plekSleutel($locatie);
    if ($sleutel === null) throw new RuntimeException('Onbekende locatie');
    $huidig = plekCache()[$ean][$sleutel] ?? PLEK_LEEG;
    $nieuwMin = $min !== null ? max(0, $min) : $huidig['min'];
    $nieuwMax = $max !== null ? max(0, $max) : $huidig['max'];
    $nieuweKast = $kast === false ? $huidig['kast'] : trim((string) $kast);
    $kastId = $nieuweKast !== '' ? plekKastId($sleutel, $nieuweKast) : null;

    db()->prepare(
        'INSERT INTO product_plek (ean, locatie_sleutel, kast_id, min_aantal, max_aantal)
         VALUES (:ean, :s, :kast, :min, :max)
         ON DUPLICATE KEY UPDATE kast_id = VALUES(kast_id), min_aantal = VALUES(min_aantal), max_aantal = VALUES(max_aantal)'
    )->execute([':ean' => $ean, ':s' => $sleutel, ':kast' => $kastId, ':min' => $nieuwMin, ':max' => $nieuwMax]);

    plekV1Zet($ean, $locatie, $min, $max, $kast);
    plekCache(true);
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

// ---------------------------------------------------------------------
// V1-opslag, alleen nog bijgeschreven in de overgangsfase (weg in stap 1e)
// ---------------------------------------------------------------------

/** Schrijft dezelfde wijziging als zetPlek() in de V1-kolommen/artikel_locatie_extra. */
function plekV1Zet(string $ean, string $locatie, ?int $min, ?int $max, string|null|false $kast): void {
    $slot = locatieSlotVoorNaam($locatie);
    if ($slot === null) {
        $id = locatieExtraIdVoorNaam($locatie);
        if ($id === null) return;
        $st = db()->prepare('SELECT max_aantal, kastlocatie FROM artikel_locatie_extra WHERE ean = :ean AND locatie_extra_id = :loc');
        $st->execute([':ean' => $ean, ':loc' => $id]);
        $huidig = $st->fetch(PDO::FETCH_ASSOC) ?: ['max_aantal' => 0, 'kastlocatie' => null];
        $nieuweKast = $kast === false ? (($huidig['kastlocatie'] ?? '') !== '' ? $huidig['kastlocatie'] : null) : (($kast ?? '') !== '' ? $kast : null);
        db()->prepare(
            'INSERT INTO artikel_locatie_extra (ean, locatie_extra_id, min_aantal, max_aantal, kastlocatie)
             VALUES (:ean, :loc, :min, :max, :kastlocatie)
             ON DUPLICATE KEY UPDATE max_aantal = VALUES(max_aantal), kastlocatie = VALUES(kastlocatie)'
             . ($min !== null ? ', min_aantal = VALUES(min_aantal)' : '')
        )->execute([
            ':ean' => $ean, ':loc' => $id, ':min' => max(0, (int) $min),
            ':max' => max(0, $max ?? (int) $huidig['max_aantal']), ':kastlocatie' => $nieuweKast,
        ]);
        return;
    }
    if (!in_array($slot, PLEK_VASTE_SLOTS, true)) return;
    $sets = [];
    $params = [':ean' => $ean];
    if ($max !== null) { $sets[] = 'max_' . $slot . ' = :max'; $params[':max'] = max(0, $max); }
    if ($min !== null) { $sets[] = 'min_' . $slot . ' = :min'; $params[':min'] = max(0, $min); }
    if ($kast !== false) { $sets[] = 'locatie_' . $slot . ' = :kast'; $params[':kast'] = ($kast ?? '') !== '' ? $kast : null; }
    if (!$sets) return;
    db()->prepare('UPDATE artikelen SET ' . implode(', ', $sets) . ' WHERE ean = :ean')->execute($params);
}

/** Kast hernoemen in de V1-kolommen/artikel_locatie_extra. */
function plekV1HernoemKast(string $locatie, string $oud, string $nieuw): void {
    $slot = locatieSlotVoorNaam($locatie);
    if ($slot !== null) {
        if (!in_array($slot, PLEK_VASTE_SLOTS, true)) return;
        db()->prepare("UPDATE artikelen SET locatie_$slot = :nieuw WHERE locatie_$slot = :oud")->execute([':nieuw' => $nieuw, ':oud' => $oud]);
        return;
    }
    $id = locatieExtraIdVoorNaam($locatie);
    if ($id === null) return;
    db()->prepare('UPDATE artikel_locatie_extra SET kastlocatie = :nieuw WHERE locatie_extra_id = :loc AND kastlocatie = :oud')
        ->execute([':nieuw' => $nieuw, ':oud' => $oud, ':loc' => $id]);
}
