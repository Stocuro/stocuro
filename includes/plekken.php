<?php
/**
 * V2, stap 1: één toegangslaag voor de "plek" van een product.
 *
 * Een plek = per product per locatie: de min, de max en de vaste kast.
 * Alle code leest en schrijft deze gegevens via de functies in dit
 * bestand. Alleen dit bestand weet hoe ze opgeslagen zijn.
 *
 * De opslag is nu nog die van V1:
 *   - vaste locaties (slots ik/hybok/kar/berging): kolommen min_<slot>,
 *     max_<slot> en locatie_<slot> op artikelen;
 *   - extra locaties: de tabel artikel_locatie_extra.
 * In de volgende stap komt daar één echte tabel onder (product_plek, met
 * kasten als eigen rijen). Dan verandert alleen dit bestand; de rest van
 * de code merkt het niet. Zie V2-NOTITIES.md, §1.1 en §1.6.
 *
 * Velden in het bewerkformulier en de API heten nog min_ik, max_ik,
 * locatie_ik, extra_min_<id> en extra_max_<id>. Die sleutels worden hier
 * vertaald (plekVeld() en plekVeldSleutel()), zodat de rest van de code
 * die vorm niet hoeft te kennen.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php'; // minMaxFout()

const PLEK_VASTE_SLOTS = ['ik', 'hybok', 'kar', 'berging'];

// ---------------------------------------------------------------------
// Lezen
// ---------------------------------------------------------------------

/**
 * Min, max en vaste kast van een product op een locatie.
 * $artikel is een rij uit artikelen (SELECT * of artikelenMap()).
 * @return array{min:int, max:int, kast:string}
 */
function plekVan(array $artikel, string $locatie): array {
    $slot = locatieSlotVoorNaam($locatie);
    if ($slot === null) {
        // Extra locatie (door de gebruiker toegevoegd).
        $rij = artikelLocatieExtraCache()[$artikel['ean']][$locatie] ?? null;
        return ['min' => $rij ? $rij['min'] : 0, 'max' => $rij ? $rij['max'] : 0, 'kast' => $rij['kast'] ?? ''];
    }
    if (!in_array($slot, PLEK_VASTE_SLOTS, true)) return ['min' => 0, 'max' => 0, 'kast' => ''];
    return [
        'min' => (int) ($artikel['min_' . $slot] ?? 0),
        'max' => (int) ($artikel['max_' . $slot] ?? 0),
        'kast' => (string) ($artikel['locatie_' . $slot] ?? ''),
    ];
}

/** Zelfde als plekVan(), maar opgezocht op ean (voor schrijvers die geen artikelrij hebben). */
function plekVanEan(string $ean, string $locatie): array {
    $st = db()->prepare('SELECT ean, min_ik, max_ik, min_hybok, max_hybok, min_kar, max_kar, min_berging, max_berging,
                                locatie_ik, locatie_hybok, locatie_kar, locatie_berging FROM artikelen WHERE ean = :ean');
    $st->execute([':ean' => $ean]);
    $rij = $st->fetch(PDO::FETCH_ASSOC);
    return $rij ? plekVan($rij, $locatie) : ['min' => 0, 'max' => 0, 'kast' => ''];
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

/**
 * Plekken op extra locaties die voor dit product echt zijn ingesteld
 * (een rij bestaat), per locatienaam.
 * @return array<string, array{min:int, max:int, kast:string}>
 */
function plekkenExtraVan(string $ean): array {
    $uit = [];
    foreach (artikelLocatieExtraCache()[$ean] ?? [] as $locatie => $rij) $uit[(string) $locatie] = $rij;
    return $uit;
}

/**
 * Heeft een product ergens een min/max en ergens een kast? Voor de
 * compleetheidscontrole (Taken -> Onvolledige productgegevens).
 * Vaste locaties tellen altijd mee (ook als ze uit staan), extra locaties
 * alleen als ze actief zijn. Bij kamers telt alleen de max (de min is
 * daar optioneel), bij het magazijn ook de min.
 * @return array{heeftMinMax:bool, heeftKastlocatie:bool}
 */
function plekCompleetheid(array $artikel): array {
    $heeftMinMax = false;
    $heeftKast = false;
    foreach (PLEK_VASTE_SLOTS as $slot) {
        $max = (int) ($artikel['max_' . $slot] ?? 0);
        $min = (int) ($artikel['min_' . $slot] ?? 0);
        if ($max > 0 || ($slot === 'berging' && $min > 0)) $heeftMinMax = true;
        if (trim((string) ($artikel['locatie_' . $slot] ?? '')) !== '') $heeftKast = true;
    }
    if (!$heeftMinMax || !$heeftKast) {
        $actief = [];
        foreach (getLocatiesExtra() as $l) if ($l['actief']) $actief[$l['naam']] = true;
        foreach (artikelLocatieExtraCache()[$artikel['ean']] ?? [] as $locatie => $rij) {
            if (!isset($actief[$locatie])) continue;
            if ($rij['max'] > 0) $heeftMinMax = true;
            if (trim($rij['kast']) !== '') $heeftKast = true;
        }
    }
    return ['heeftMinMax' => $heeftMinMax, 'heeftKastlocatie' => $heeftKast];
}

// ---------------------------------------------------------------------
// Kasten (afgeleid uit de plekken)
// ---------------------------------------------------------------------

/**
 * Waar staat de kast van een locatie opgeslagen? Alleen voor intern
 * gebruik in dit bestand.
 * @return array{tabel:string, kolom:string, waar:string, params:array}|null
 */
function plekKastOpslag(string $locatie): ?array {
    $slot = locatieSlotVoorNaam($locatie);
    if ($slot !== null) {
        if (!in_array($slot, PLEK_VASTE_SLOTS, true)) return null;
        return ['tabel' => 'artikelen', 'kolom' => 'locatie_' . $slot, 'waar' => '1 = 1', 'params' => []];
    }
    $id = locatieExtraIdVoorNaam($locatie);
    if ($id === null) return null;
    return ['tabel' => 'artikel_locatie_extra', 'kolom' => 'kastlocatie', 'waar' => 'locatie_extra_id = :loc', 'params' => [':loc' => $id]];
}

/**
 * Kastnamen die op een locatie als vaste kast van een product voorkomen.
 * $zonderAutomatisch: producten met besteltype Automatisch overslaan (een
 * magazijn dat Logistiek beheert, migratie 048). Alleen voor vaste slots;
 * extra locaties hebben geen besteltype-filter.
 * @return list<string>
 */
function plekKastNamen(string $locatie, bool $zonderAutomatisch = false): array {
    $o = plekKastOpslag($locatie);
    if ($o === null) return [];
    $filter = ($zonderAutomatisch && $o['tabel'] === 'artikelen') ? " AND besteltype <> 'Automatisch'" : '';
    $stmt = db()->prepare(
        "SELECT DISTINCT {$o['kolom']} AS v FROM {$o['tabel']}
         WHERE {$o['waar']} AND {$o['kolom']} IS NOT NULL AND {$o['kolom']} <> ''$filter ORDER BY {$o['kolom']}"
    );
    $stmt->execute($o['params']);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Aantal producten per kast op een locatie.
 * @return list<array{naam:string, aantal:int}>
 */
function plekKastAantallen(string $locatie): array {
    $o = plekKastOpslag($locatie);
    if ($o === null) return [];
    $stmt = db()->prepare(
        "SELECT {$o['kolom']} AS naam, COUNT(*) AS aantal FROM {$o['tabel']}
         WHERE {$o['waar']} AND {$o['kolom']} IS NOT NULL AND {$o['kolom']} <> ''
         GROUP BY {$o['kolom']}"
    );
    $stmt->execute($o['params']);
    return array_map(fn($r) => ['naam' => (string) $r['naam'], 'aantal' => (int) $r['aantal']], $stmt->fetchAll());
}

/** Eans van de producten met deze kast als vaste kast op deze locatie. @return list<string> */
function plekEansInKast(string $locatie, string $kast): array {
    $o = plekKastOpslag($locatie);
    if ($o === null) return [];
    $stmt = db()->prepare("SELECT ean FROM {$o['tabel']} WHERE {$o['waar']} AND {$o['kolom']} = :k");
    $stmt->execute($o['params'] + [':k' => $kast]);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Alle kastnamen die ergens in gebruik zijn (alle locaties). @return list<string> */
function plekAlleKastNamen(): array {
    $waardes = [];
    foreach (PLEK_VASTE_SLOTS as $slot) {
        $kolom = 'locatie_' . $slot;
        foreach (db()->query("SELECT DISTINCT $kolom AS v FROM artikelen WHERE $kolom IS NOT NULL AND $kolom <> ''")->fetchAll(PDO::FETCH_COLUMN) as $v) {
            $waardes[$v] = true;
        }
    }
    foreach (db()->query("SELECT DISTINCT kastlocatie AS v FROM artikel_locatie_extra WHERE kastlocatie IS NOT NULL AND kastlocatie <> ''")->fetchAll(PDO::FETCH_COLUMN) as $v) {
        $waardes[$v] = true;
    }
    return array_map('strval', array_keys($waardes));
}

/** Zet de vaste kast van alle producten op een locatie van $oud naar $nieuw. Geeft het aantal producten terug. */
function plekHernoemKast(string $locatie, string $oud, string $nieuw): int {
    $o = plekKastOpslag($locatie);
    if ($o === null) return 0;
    $stmt = db()->prepare("UPDATE {$o['tabel']} SET {$o['kolom']} = :nieuw WHERE {$o['waar']} AND {$o['kolom']} = :oud");
    $stmt->execute($o['params'] + [':nieuw' => $nieuw, ':oud' => $oud]);
    artikelLocatieExtraCache(true);
    return $stmt->rowCount();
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
 * Controleert min <= max niet zelf: roep eerst plekFout() aan.
 */
function zetPlek(string $ean, string $locatie, ?int $min, ?int $max, string|null|false $kast): void {
    $slot = locatieSlotVoorNaam($locatie);
    if ($slot === null) {
        $id = locatieExtraIdVoorNaam($locatie);
        if ($id === null) throw new RuntimeException('Onbekende locatie');
        $huidig = artikelLocatieExtraCache()[$ean][$locatie] ?? ['max' => 0, 'kast' => ''];
        $nieuweKast = $kast === false ? ($huidig['kast'] !== '' ? $huidig['kast'] : null) : (($kast ?? '') !== '' ? $kast : null);
        setArtikelLocatieExtra($ean, $id, $max ?? $huidig['max'], $nieuweKast, $min);
        artikelLocatieExtraCache(true);
        return;
    }
    if (!in_array($slot, PLEK_VASTE_SLOTS, true)) throw new RuntimeException('Onbekende locatie');

    $sets = [];
    $params = [':ean' => $ean];
    if ($max !== null) {
        $sets[] = 'max_' . $slot . ' = :max';
        $params[':max'] = max(0, $max);
    }
    if ($min !== null) {
        $sets[] = 'min_' . $slot . ' = :min';
        $params[':min'] = max(0, $min);
    }
    if ($kast !== false) {
        $sets[] = 'locatie_' . $slot . ' = :kast';
        $params[':kast'] = ($kast ?? '') !== '' ? $kast : null;
    }
    if (!$sets) return;
    db()->prepare('UPDATE artikelen SET ' . implode(', ', $sets) . ' WHERE ean = :ean')->execute($params);
}

/**
 * Gecachete plekgegevens vergeten. Nodig als in hetzelfde verzoek buiten
 * zetPlek() om iets aan producten is veranderd (bijv. een nieuw product
 * dat de inventarisatie aanmaakt) en daarna weer gelezen wordt.
 */
function plekCacheLegen(): void {
    artikelLocatieExtraCache(true);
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
        foreach (getLocatiesExtra() as $l) if ((int) $l['id'] === (int) $m[2]) return [$m[1], (string) $l['naam']];
        return null;
    }
    return null;
}

/** Omgekeerde van plekVeld(): de veldsleutel voor een soort op een locatie, of null. */
function plekVeldSleutel(string $soort, string $locatie): ?string {
    $slot = locatieSlotVoorNaam($locatie);
    if ($slot !== null) {
        if (!in_array($slot, PLEK_VASTE_SLOTS, true)) return null;
        return ($soort === 'kast' ? 'locatie' : $soort) . '_' . $slot;
    }
    $id = locatieExtraIdVoorNaam($locatie);
    if ($id === null || $soort === 'kast') return null;
    return 'extra_' . $soort . '_' . $id;
}

// ---------------------------------------------------------------------
// Opslag extra locaties (V1). Wordt in de volgende stap vervangen.
// ---------------------------------------------------------------------

/**
 * Per-request cache van artikel_locatie_extra (min, max en kast per
 * ean + locatienaam). $vernieuw = true leegt de cache: nodig na een
 * schrijfactie die in hetzelfde verzoek nog gelezen wordt (zetPlek()
 * doet dat zelf).
 */
function artikelLocatieExtraCache(bool $vernieuw = false): array {
    static $cache = null;
    if ($vernieuw) {
        $cache = null;
        return [];
    }
    if ($cache === null) {
        $cache = [];
        $rows = db()->query(
            'SELECT ale.ean, le.naam AS locatie_naam, ale.min_aantal, ale.max_aantal, ale.kastlocatie
             FROM artikel_locatie_extra ale
             JOIN locaties_extra le ON le.id = ale.locatie_extra_id'
        )->fetchAll();
        foreach ($rows as $r) {
            $cache[$r['ean']][$r['locatie_naam']] = ['min' => (int) $r['min_aantal'], 'max' => (int) $r['max_aantal'], 'kast' => (string) ($r['kastlocatie'] ?? '')];
        }
    }
    return $cache;
}

/**
 * Alle actieve extra locaties voor één artikel, met min/max (0 als er
 * nog geen rij bestaat) -- voor het bewerkformulier.
 */
function getArtikelLocatieExtraOverzicht(string $ean): array {
    $stmt = db()->prepare(
        'SELECT locatie_extra_id, min_aantal, max_aantal, kastlocatie FROM artikel_locatie_extra WHERE ean = :ean'
    );
    $stmt->execute([':ean' => $ean]);
    $bestaand = [];
    foreach ($stmt->fetchAll() as $r) $bestaand[(int) $r['locatie_extra_id']] = $r;

    $result = [];
    foreach (getLocatiesExtra() as $loc) {
        if (!$loc['actief']) continue;
        $b = $bestaand[(int) $loc['id']] ?? null;
        $result[] = [
            'locatie_extra_id' => (int) $loc['id'],
            'locatie_naam' => $loc['naam'],
            'min_aantal' => $b ? (int) $b['min_aantal'] : 0,
            'max_aantal' => $b ? (int) $b['max_aantal'] : 0,
            'kastlocatie' => $b['kastlocatie'] ?? null,
        ];
    }
    return $result;
}

// $min (migratie 044, optionele kamer-min): null = bestaande min
// ongemoeid laten (0 bij een nieuwe rij). Alleen via zetPlek() aanroepen.
function setArtikelLocatieExtra(string $ean, int $locatieExtraId, int $max, ?string $kastlocatie, ?int $min = null): void {
    db()->prepare(
        'INSERT INTO artikel_locatie_extra (ean, locatie_extra_id, min_aantal, max_aantal, kastlocatie)
         VALUES (:ean, :loc, :min, :max, :kastlocatie)
         ON DUPLICATE KEY UPDATE max_aantal = VALUES(max_aantal), kastlocatie = VALUES(kastlocatie)'
         . ($min !== null ? ', min_aantal = VALUES(min_aantal)' : '')
    )->execute([
        ':ean' => $ean, ':loc' => $locatieExtraId, ':min' => max(0, (int) $min),
        ':max' => max(0, $max), ':kastlocatie' => $kastlocatie,
    ]);
}
