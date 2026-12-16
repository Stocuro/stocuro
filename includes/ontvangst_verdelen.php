<?php
/**
 * Ontvangst: automatisch verdelen (v1.1.39). Alles komt binnen op één
 * plek (bijv. een kantoor); wie het inscant hoeft niet te weten waar elk
 * product hoort. Stocuro stelt per product een verdeling over de locaties
 * voor, de gebruiker kan die aanpassen (andere locatie, splitsen) en pas na
 * bevestigen wordt er geboekt, meteen op de uiteindelijke plek. Daarna is
 * de wegleglijst het overzicht om weg te leggen.
 *
 * Standaardvoorstel per product:
 *  1. locaties (geen magazijn) waar het een plek met een max heeft en een
 *     tekort: aanvullen tot de max, het grootste tekort eerst;
 *  2. de rest naar het magazijn als het daar een plek heeft (en Logistiek
 *     het daar niet beheert);
 *  3. anders de rest naar de locatie met een plek waar het het hardst nodig
 *     was (ook boven de max);
 *  4. nergens een plek: geen voorstel, de gebruiker kiest.
 * Zie verwerkScan() in includes/transacties.php ($extra['verdelen']).
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/plekken.php';

/** Waarde van de keuze "Automatisch verdelen" op het ontvangstscherm. */
const ONTVANGST_AUTOMATISCH = '__auto__';

/**
 * Per EAN de locaties waar het product een plek heeft, met min/max/huidig
 * en de vaste kast. Een plek = een rij in product_plek, of een min/max via
 * een vervangen artikel (zie voorraadStatus()).
 * @param list<string> $eans
 * @return array<string, array<string, array{min:int, max:int, huidig:int, kast:string}>>
 */
function ontvangstPlekkenPerEan(array $eans): array {
    $gevraagd = array_flip(array_map('strval', $eans));
    $locaties = actieveLocatieNamen();
    $sleutels = [];
    foreach ($locaties as $l) $sleutels[$l] = plekSleutel($l);
    $netto = transactieNettoPerLocatie();
    $cache = plekCache();
    $uit = [];
    foreach (array_keys($gevraagd) as $ean) {
        $ean = (string) $ean;
        foreach ($locaties as $l) {
            $p = $sleutels[$l] !== null ? ($cache[$ean][$sleutels[$l]] ?? null) : null;
            if ($p === null) continue;
            $uit[$ean][$l] = ['min' => (int) $p['min'], 'max' => (int) $p['max'], 'huidig' => (int) ($netto[$ean][$l] ?? 0), 'kast' => (string) $p['kast']];
        }
    }
    // Min/max zoals de rest van Stocuro ze ziet (o.a. vervanging, v1.1.28).
    foreach (voorraadStatus() as $r) {
        $ean = (string) $r['ean'];
        if (!isset($gevraagd[$ean]) || ((int) $r['max'] <= 0 && !isset($uit[$ean][$r['locatie']]))) continue;
        $uit[$ean][$r['locatie']] = ['min' => (int) $r['min'], 'max' => (int) $r['max'], 'huidig' => (int) $r['huidig'],
            'kast' => $uit[$ean][$r['locatie']]['kast'] ?? (string) $r['kastlocatie']];
    }
    // In de volgorde van de locaties.
    foreach ($uit as $ean => $perLoc) {
        $geordend = [];
        foreach ($locaties as $l) if (isset($perLoc[$l])) $geordend[$l] = $perLoc[$l];
        $uit[$ean] = $geordend;
    }
    return $uit;
}

/**
 * Het standaardvoorstel.
 * @param array<string, array{naam:string, aantal:int}> $perEan
 * @return array{producten: list<array>, locaties: list<string>}
 */
function ontvangstVerdeelVoorstel(array $perEan): array {
    $magazijn = locatieNaamVoorSlot('berging');
    $locaties = actieveLocatieNamen();
    if ($magazijn !== null && !in_array($magazijn, $locaties, true)) $magazijn = null;
    $plekken = ontvangstPlekkenPerEan(array_keys($perEan));
    $producten = [];
    foreach ($perEan as $ean => $p) {
        $ean = (string) $ean;
        $plek = $plekken[$ean] ?? [];
        $rest = (int) $p['aantal'];
        $verdeling = [];
        $voegToe = function (string $loc, int $n, string $reden) use (&$verdeling, $plek) {
            foreach ($verdeling as &$d) if ($d['locatie'] === $loc) { $d['aantal'] += $n; if ($reden === 'bovenMax') $d['reden'] = $reden; return; }
            unset($d);
            $verdeling[] = ['locatie' => $loc, 'aantal' => $n, 'reden' => $reden,
                'huidig' => $plek[$loc]['huidig'] ?? null, 'max' => $plek[$loc]['max'] ?? null, 'kast' => $plek[$loc]['kast'] ?? ''];
        };

        // 1. Tekorten buiten het magazijn, het grootste eerst.
        $tekorten = [];
        foreach ($plek as $loc => $d) {
            if ($loc === $magazijn || $d['max'] <= 0) continue;
            $tekort = $d['max'] - max(0, $d['huidig']);
            if ($tekort > 0) $tekorten[$loc] = $tekort;
        }
        $volgorde = array_flip(array_keys($plek));
        uksort($tekorten, fn($a, $b) => $tekorten[$b] <=> $tekorten[$a] ?: $volgorde[$a] <=> $volgorde[$b]);
        foreach ($tekorten as $loc => $tekort) {
            if ($rest <= 0) break;
            $n = min($rest, $tekort);
            $voegToe($loc, $n, 'tekort');
            $rest -= $n;
        }

        // 2./3. De rest.
        if ($rest > 0) {
            $magazijnPlek = $magazijn !== null && isset($plek[$magazijn]) && !magazijnOnbeperkt($ean);
            if ($magazijnPlek) {
                $voegToe($magazijn, $rest, 'magazijn');
            } else {
                $kandidaten = array_filter(array_keys($plek), fn($l) => $l !== $magazijn);
                if ($tekorten) {
                    $voegToe((string) array_key_first($tekorten), $rest, 'bovenMax');
                } elseif ($kandidaten) {
                    // Geen tekort: de locatie met de grootste max.
                    usort($kandidaten, fn($a, $b) => $plek[$b]['max'] <=> $plek[$a]['max'] ?: $volgorde[$a] <=> $volgorde[$b]);
                    $voegToe($kandidaten[0], $rest, 'bovenMax');
                } elseif ($magazijn !== null && isset($plek[$magazijn])) {
                    $voegToe($magazijn, $rest, 'magazijn');
                }
            }
        }
        $producten[] = ['ean' => $ean, 'naam' => (string) $p['naam'], 'aantal' => (int) $p['aantal'],
            'verdeling' => $verdeling, 'geenPlek' => $plek === []];
    }
    return ['producten' => $producten, 'locaties' => $locaties];
}

/**
 * Controleert een (eventueel aangepaste) verdeling: per product precies
 * het gescande aantal, alleen actieve locaties, positieve aantallen.
 * @param array<string, array{naam:string, aantal:int}> $perEan
 * @param array $verdeling  ean => [ ['locatie' => ..., 'aantal' => ...], ... ]
 * @return array{ok: array<string, list<array{0:string,1:int}>>}|array{fout:string}
 */
function ontvangstVerdelingControleren(array $perEan, array $verdeling): array {
    $locaties = actieveLocatieNamen();
    $ok = [];
    foreach ($perEan as $ean => $p) {
        $ean = (string) $ean;
        $delen = [];
        $som = 0;
        foreach ((array) ($verdeling[$ean] ?? []) as $d) {
            $loc = (string) ($d['locatie'] ?? '');
            $n = (int) ($d['aantal'] ?? 0);
            if ($n <= 0) continue;
            if (!in_array($loc, $locaties, true)) return ['fout' => "Kies een locatie voor {$p['naam']}."];
            $delen[] = [$loc, $n];
            $som += $n;
        }
        if ($som !== (int) $p['aantal']) {
            return ['fout' => "De verdeling van {$p['naam']} klopt niet: $som van {$p['aantal']} stuks verdeeld."];
        }
        $ok[$ean] = $delen;
    }
    return ['ok' => $ok];
}

/**
 * Handmatige ontvangst op één locatie: producten die daar geen plek hebben
 * maar elders wel (bijv. een thrombectomieset die in het magazijn hoort,
 * ontvangen in de Container). Niet voor patiëntgebonden producten.
 * @param array<string, array{naam:string, aantal:int}> $perEan
 * @return list<array{ean:string, naam:string, aantal:int, elders:list<array{locatie:string, kast:string}>}>
 */
function ontvangstGeenPlekHier(array $perEan, string $locatie): array {
    if (plekSleutel($locatie) === null) return []; // bijv. de Noodbak als scankeuze
    $plekken = ontvangstPlekkenPerEan(array_keys($perEan));
    $info = artikelenMap(false);
    $uit = [];
    foreach ($perEan as $ean => $p) {
        $ean = (string) $ean;
        $plek = $plekken[$ean] ?? [];
        if ($plek === [] || isset($plek[$locatie])) continue;
        if ((string) ($info[$ean]['besteltype'] ?? '') === 'Eenmalig') continue;
        $elders = [];
        foreach ($plek as $l => $d) $elders[] = ['locatie' => $l, 'kast' => $d['kast']];
        $uit[] = ['ean' => $ean, 'naam' => (string) $p['naam'], 'aantal' => (int) $p['aantal'], 'elders' => $elders];
    }
    return $uit;
}
