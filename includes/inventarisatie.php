<?php
/**
 * Inventarisatie (Beheerder-takenscherm): één kast in één locatie
 * leegscannen om in één keer vast te leggen hoe het HOORT te zijn.
 *
 * Verschil met de kastcontrole (includes/telling.php): de kastcontrole
 * vergelijkt de scan met wat er volgens het systeem in de kast hoort te
 * liggen en corrigeert de voorraad. De inventarisatie doet dat óók
 * (verwerkTelling() wordt gewoon hergebruikt), maar legt daarnaast voor
 * elk gescand product vast:
 *   - de kastlocatie = de gekozen kast;
 *   - de max = het getelde aantal, tenzij in de controlestap aangepast.
 *
 * Product dat ook in een andere kast ligt (v1.0.75): een product heeft per
 * locatie maar één kastlocatie (de vaste kast) en de voorraad telt per
 * locatie, niet per kast. Staat een gescand product al in een ANDERE kast
 * van deze locatie, dan blijft die vaste kast staan en komt het gescande
 * aantal BIJ de bestaande voorraad (net als bij aanvullen); de max/min
 * worden standaard huidige max/min + gescand. Alleen als de beheerder in
 * de controlestap "verhuizen" aanvinkt, gaat het zoals vroeger: het
 * product verhuist naar deze kast en de voorraad wordt het getelde aantal
 * (de oude kast was dan kennelijk niet meer juist). Vóór v1.0.75 werd
 * altijd verhuisd, waardoor de voorraad in de eerste kast wegviel.
 * De min wordt alleen gezet als die in de controlestap is ingevuld (leeg =
 * huidige min blijft staan), zie locatieHeeftGat() in voorraad.php. Het
 * min-veld staat in de controlestap standaard op de nieuwe max en volgt
 * die tot de beheerder de min zelf aanpast (v1.0.73).
 *
 * Twee stappen, zelfde scanblok:
 *   1. inventarisatieVoorbeeld(): niets opslaan, alleen tonen wat er zou
 *      veranderen (getelde aantallen, huidige max/kast, producten die wel
 *      in deze kast geregistreerd staan maar niet gescand zijn).
 *   2. verwerkInventarisatie(): alles opslaan in één DB-transactie.
 *
 * Niet-aangetroffen producten (kastlocatie = deze kast, niet gescand):
 *   - "kastlocatie weghalen" aangevinkt -> kastlocatie wordt leeg gemaakt
 *     VÓÓR de telling, dus de telling laat hun voorraad ongemoeid (ligt
 *     kennelijk ergens anders);
 *   - niet aangevinkt -> ze horen in deze kast maar zijn op: de telling
 *     boekt hun voorraad op deze locatie naar 0 (zelfde gedrag als de
 *     kastcontrole).
 *
 * Elke locatie heeft kasten, ook de kar (migratie 047).
 *
 * Aanvullen (v1.0.74): een grote kast in delen doen (bv. eerst de bovenste
 * planken, daarna de onderste). Met $aanvullen = true geldt voor producten
 * die vóór deze ronde al in deze kast stonden: voorraad = bestaande
 * voorraad + gescand, max = dat nieuwe totaal. Niet-gescande producten van
 * de kast blijven helemaal ongemoeid (geen "niet aangetroffen", niets
 * weggeboekt). Producten die nog niet in deze kast stonden, gaan als
 * gewoonlijk: kastlocatie = deze kast, voorraad en max = het getelde aantal.
 * Zie $aanvulEans in verwerkTelling() (includes/telling.php).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/transacties.php';
require_once __DIR__ . '/telling.php';
require_once __DIR__ . '/audit.php';

/** Valideert locatie + kast; geeft de genormaliseerde kast terug. Elke locatie heeft kasten, ook de kar. */
function inventarisatieValideer(string $locatie, ?string $kastlocatie): string {
    if (!in_array($locatie, actieveLocatieNamen(), true)) {
        throw new RuntimeException('Onbekende of inactieve locatie');
    }
    $kast = trim((string) $kastlocatie);
    if ($kast === '') throw new RuntimeException('Kies of maak een kastlocatie');
    if (mb_strlen($kast) > 100) throw new RuntimeException('Kastlocatie is te lang');
    return $kast;
}

/** Huidige max voor één artikel op een locatie (vaste slot-kolom of artikel_locatie_extra). */
function inventarisatieHuidigeMax(array $artikel, string $locatie): int {
    return artikelMinMax($artikel, $locatie)[1];
}

function inventarisatieHuidigeMin(array $artikel, string $locatie): int {
    return artikelMinMax($artikel, $locatie)[0];
}

function inventarisatieHuidigeKast(array $artikel, string $locatie): string {
    return artikelKastlocatie($artikel, $locatie);
}

/**
 * Schrijft min, max en/of kastlocatie voor één artikel op één locatie.
 * $max/$min === null laat die ongemoeid; $kast === false laat de
 * kastlocatie ongemoeid, null/'' maakt hem leeg.
 */
function inventarisatieZet(string $ean, string $locatie, ?int $max, string|null|false $kast, ?int $min = null): void {
    $slot = locatieSlotVoorNaam($locatie);
    // Min <= max (zie minMaxFout()); bij een fout draait verwerkInventarisatie() alles terug.
    if ($min !== null || $max !== null) {
        $st = db()->prepare('SELECT ean, productnaam, min_ik, max_ik, min_hybok, max_hybok, min_kar, max_kar, min_berging, max_berging FROM artikelen WHERE ean = :ean');
        $st->execute([':ean' => $ean]);
        $artikel = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        [$huidigMin, $huidigMax] = $artikel ? artikelMinMax($artikel, $locatie) : [0, 0];
        $fout = minMaxFout($locatie, $min ?? $huidigMin, $max ?? $huidigMax);
        if ($fout !== null) throw new RuntimeException(($artikel['productnaam'] ?? $ean) . ': ' . $fout);
    }
    if ($slot === null) {
        $id = locatieExtraIdVoorNaam($locatie);
        if ($id === null) throw new RuntimeException('Onbekende locatie');
        $huidig = artikelLocatieExtraCache()[$ean][$locatie] ?? ['max' => 0, 'kast' => ''];
        $nieuweKast = $kast === false ? ($huidig['kast'] !== '' ? $huidig['kast'] : null) : (($kast ?? '') !== '' ? $kast : null);
        setArtikelLocatieExtra($ean, $id, $max ?? $huidig['max'], $nieuweKast, $min);
        artikelLocatieExtraCache(true);
        return;
    }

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
 * Stap 1: wat zou er veranderen? Slaat niets op.
 *
 * Onbekende regels zonder omschrijving -> zelfde 'onbekend'-antwoord als
 * verwerkTelling(), zodat de frontend hetzelfde omschrijvingenpaneel kan
 * tonen. Onbekende regels MET omschrijving worden pas bij stap 2
 * aangemaakt; hier staan ze als 'nieuweArtikelen' (max = getelde aantal).
 */
function inventarisatieVoorbeeld(string $locatie, ?string $kastlocatie, string $gs1RawBlock, array $omschrijvingen = [], bool $aanvullen = false): array {
    $kast = inventarisatieValideer($locatie, $kastlocatie);

    $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
    $split = splitsBekendOnbekend($lines);

    $ontbrekend = ontbrekendeOmschrijvingen($split['onbekend'], $omschrijvingen);
    if (!empty($ontbrekend)) {
        return ['success' => false, 'onbekend' => true, 'onbekendeRegels' => $ontbrekend];
    }

    $artikelen = artikelenMap();
    $geteld = [];
    foreach ($split['bekend'] as $item) {
        $ean = (string) $item['artikel']['ean'];
        $geteld[$ean] = ($geteld[$ean] ?? 0) + (int) $item['artikel']['hoeveelheid'];
    }

    $systeem = [];
    foreach (voorraadStatus() as $r) {
        if ($r['locatie'] === $locatie) $systeem[(string) $r['ean']] = (int) $r['huidig'];
    }

    $regels = [];
    $logistiekBeheerd = [];
    foreach ($geteld as $ean => $aantal) {
        $ean = (string) $ean;
        $artikel = $artikelen[$ean] ?? null;
        if ($artikel === null) continue;
        // Magazijn beheerd door Logistiek (migratie 048): geen kast/max/telling voor ons.
        if (magazijnOnbeperktOp($ean, $locatie, (string) $artikel['besteltype'])) {
            $logistiekBeheerd[] = ['ean' => $ean, 'naam' => $artikel['productnaam']];
            continue;
        }
        $huidigeKast = inventarisatieHuidigeKast($artikel, $locatie);
        $andereKast = $huidigeKast !== '' && $huidigeKast !== $kast;
        // Aanvullen: stond het product al in deze kast, dan komt de scan
        // bovenop de bestaande voorraad (zie verwerkTelling()). Een product
        // uit een andere kast wordt standaard ook bijgeteld (v1.0.75); de
        // frontend rekent terug naar alleen 'bijgescand' bij "verhuizen".
        $bijTellen = ($aanvullen && $huidigeKast === $kast) || $andereKast;
        $regels[] = [
            'ean' => $ean,
            'naam' => $artikel['productnaam'],
            'geteld' => $bijTellen ? max(0, $systeem[$ean] ?? 0) + $aantal : $aantal,
            'bijgescand' => $aantal,
            'opgeteld' => $bijTellen,
            'huidigeMin' => inventarisatieHuidigeMin($artikel, $locatie),
            'huidigeMax' => inventarisatieHuidigeMax($artikel, $locatie),
            'huidigeKast' => $huidigeKast,
            'andereKast' => $andereKast,
            'systeemVoorraad' => $systeem[$ean] ?? 0,
        ];
    }
    $regels = sorteerArtikelRijen($regels, $artikelen);

    $nietAangetroffen = [];
    // Aanvullen: niet-gescande producten van de kast blijven ongemoeid.
    if (!$aanvullen) {
        foreach ($artikelen as $ean => $artikel) {
            $ean = (string) $ean;
            if (isset($geteld[$ean])) continue;
            if (artikelKastlocatie($artikel, $locatie) !== $kast) continue;
            $nietAangetroffen[] = [
                'ean' => $ean,
                'naam' => $artikel['productnaam'],
                'huidigeMax' => inventarisatieHuidigeMax($artikel, $locatie),
                'systeemVoorraad' => $systeem[$ean] ?? 0,
            ];
        }
        $nietAangetroffen = sorteerArtikelRijen($nietAangetroffen, $artikelen);
    }

    $nieuw = [];
    foreach ($split['onbekend'] as $item) {
        $sleutel = trim($item['line']);
        $oms = trim((string) ($omschrijvingen[$sleutel] ?? ''));
        $id = $item['parsed']['ean'] !== '' ? $item['parsed']['ean'] : $sleutel;
        if (!isset($nieuw[$id])) $nieuw[$id] = ['code' => $id, 'omschrijving' => $oms, 'geteld' => 0];
        $nieuw[$id]['geteld']++;
    }

    return [
        'success' => true,
        'locatie' => $locatie,
        'kastlocatie' => $kast,
        'regels' => $regels,
        'nietAangetroffen' => $nietAangetroffen,
        'nieuweArtikelen' => array_values($nieuw),
        'logistiekBeheerd' => $logistiekBeheerd,
        'aanvullen' => $aanvullen,
    ];
}

/**
 * Stap 2: opslaan. $maxPerEan: ean -> max uit de controlestap (ontbreekt
 * een ean, dan geldt het getelde aantal). $minPerEan: ean -> min (alleen
 * ingevulde velden; ontbreekt een ean, dan blijft de min staan). $weghalen: eans uit
 * 'nietAangetroffen' waarvan de kastlocatie leeg moet.
 *
 * Alles in één transactie: geeft de telling een 'onbekend'/'lotOntbrekend'
 * terug (frontend vraagt dan om aanvulling en dient opnieuw in), dan
 * wordt alles teruggedraaid zodat er geen half verwerkte inventarisatie
 * achterblijft.
 */
function verwerkInventarisatie(
    string $locatie, ?string $kastlocatie, string $gs1RawBlock, string $gebruikerNaam,
    array $omschrijvingen = [], array $lotInvoer = [], array $maxPerEan = [], array $weghalen = [],
    array $minPerEan = [], bool $aanvullen = false, array $verhuizen = []
): array {
    $kast = inventarisatieValideer($locatie, $kastlocatie);
    if ($aanvullen) $weghalen = []; // aanvullen: niets weghalen
    foreach ($minPerEan as $ean => $min) {
        $max = $maxPerEan[$ean] ?? null;
        if ($max !== null && (int) $min > (int) $max) {
            throw new RuntimeException('De min mag niet hoger zijn dan de max');
        }
    }

    $pdo = db();
    $eigenTransactie = !$pdo->inTransaction();
    if ($eigenTransactie) $pdo->beginTransaction();

    try {
        $artikelen = artikelenMap();

        // Aanvullen: welke producten stonden VÓÓR deze ronde al in deze kast?
        // Vastleggen vóór stap 1, die gescande producten naar deze kast zet.
        $aanvulEans = null;
        if ($aanvullen) {
            $aanvulEans = [];
            foreach ($artikelen as $ean => $artikel) {
                if (artikelKastlocatie($artikel, $locatie) === $kast) $aanvulEans[(string) $ean] = true;
            }
        }

        $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
        $gescand = [];
        foreach (splitsBekendOnbekend($lines)['bekend'] as $item) {
            $ean = (string) $item['artikel']['ean'];
            if (magazijnOnbeperktOp($ean, $locatie)) continue; // Logistiek, migratie 048
            $gescand[$ean] = true;
        }

        // Gescande producten met een andere vaste kast (v1.0.75): bijtellen
        // en de vaste kast terugzetten, tenzij "verhuizen" is aangevinkt.
        $verhuisSet = array_fill_keys(array_map('strval', $verhuizen), true);
        $vasteKast = []; // ean -> oorspronkelijke kast + max/min
        $verhuisd = 0;
        foreach (array_keys($gescand) as $ean) {
            $ean = (string) $ean;
            $artikel = $artikelen[$ean] ?? null;
            if ($artikel === null) continue;
            $huidig = artikelKastlocatie($artikel, $locatie);
            if ($huidig === '' || $huidig === $kast) continue;
            if (isset($verhuisSet[$ean])) { $verhuisd++; continue; }
            $vasteKast[$ean] = [
                'kast' => $huidig,
                'max' => inventarisatieHuidigeMax($artikel, $locatie),
                'min' => inventarisatieHuidigeMin($artikel, $locatie),
            ];
            $aanvulEans ??= [];
            $aanvulEans[$ean] = true;
        }

        // 1. Kastlocatie van de gescande (bekende) producten alvast op deze
        //    kast zetten, zodat verwerkTelling() ze niet als "hoort in een
        //    andere kast" overslaat en ze aan de systeemkant meetelt. Voor
        //    producten in $vasteKast wordt dat in stap 4 teruggedraaid.
        {
            foreach (array_keys($gescand) as $ean) {
                inventarisatieZet((string) $ean, $locatie, null, $kast);
            }
            // 2. Niet-aangetroffen producten waarvan de kast weg moet --
            //    vóór de telling, dan blijft hun voorraad ongemoeid.
            $weggehaald = 0;
            foreach ($weghalen as $ean) {
                $ean = (string) $ean;
                $artikel = $artikelen[$ean] ?? null;
                if ($artikel === null || isset($gescand[$ean])) continue;
                if (artikelKastlocatie($artikel, $locatie) !== $kast) continue;
                inventarisatieZet($ean, $locatie, null, null);
                $weggehaald++;
            }
        }

        // 3. Voorraad boeken via de gewone kastcontrole-logica.
        $telling = verwerkTelling($locatie, $gs1RawBlock, $gebruikerNaam, $omschrijvingen, $kast, $lotInvoer,
            $aanvullen ? 'Inventarisatie (aanvullen)' : 'Inventarisatie', $aanvulEans);
        if (empty($telling['success'])) {
            if ($eigenTransactie) $pdo->rollBack();
            artikelLocatieExtraCache(true);
            return $telling;
        }

        // 4. Max (en kast, ook voor net aangemaakte artikelen) vastleggen.
        $maxGezet = [];
        foreach ($telling['regels'] as $regel) {
            if ((int) $regel['geteld'] <= 0) continue;
            // Aanvullen: alleen wat nu gescand is krijgt een nieuwe max/min;
            // de rest van de kast blijft ongemoeid.
            if ($aanvullen && (int) ($regel['bijgescand'] ?? 0) <= 0) continue;
            $ean = (string) $regel['ean'];
            $vast = $vasteKast[$ean] ?? null;
            // Ook in een andere kast: standaard max/min = huidig + gescand.
            $standaardMax = $vast !== null ? $vast['max'] + (int) ($regel['bijgescand'] ?? 0) : (int) $regel['geteld'];
            $max = array_key_exists($ean, $maxPerEan) ? max(0, (int) $maxPerEan[$ean]) : $standaardMax;
            $min = array_key_exists($ean, $minPerEan) && $minPerEan[$ean] !== null && $minPerEan[$ean] !== ''
                ? max(0, (int) $minPerEan[$ean]) : null;
            if ($min === null && $vast !== null) $min = min($max, $vast['min'] + (int) ($regel['bijgescand'] ?? 0));
            inventarisatieZet($ean, $locatie, $max, $vast !== null ? $vast['kast'] : $kast, $min);
            $maxGezet[] = ['ean' => $ean, 'naam' => $regel['naam'], 'max' => $max, 'min' => $min, 'vasteKast' => $vast['kast'] ?? null];
        }
        // Vangnet: vaste kast terugzetten voor producten zonder regel.
        foreach ($vasteKast as $ean => $vast) {
            if (!in_array((string) $ean, array_column($maxGezet, 'ean'), true)) inventarisatieZet((string) $ean, $locatie, null, $vast['kast']);
        }

        $details = 'Locatie ' . $locatie . ', kast ' . $kast . ($aanvullen ? ' (aanvullen)' : '')
            . ': ' . count($maxGezet) . ' product(en) max/kastlocatie gezet'
            . ($vasteKast ? ', ' . count($vasteKast) . ' bijgeteld bij hun vaste kast' : '')
            . ($verhuisd ? ', ' . $verhuisd . ' verhuisd naar deze kast' : '')
            . (!empty($weggehaald) ? ', ' . $weggehaald . ' kastlocatie(s) weggehaald' : '')
            . ', ' . $telling['verwerkt'] . ' voorraadcorrectie(s).';
        logAudit($gebruikerNaam, 'Inventarisatie', 'locatie', $locatie, $details);

        if ($eigenTransactie) $pdo->commit();
    } catch (Throwable $e) {
        if ($eigenTransactie && $pdo->inTransaction()) $pdo->rollBack();
        artikelLocatieExtraCache(true);
        throw $e;
    }

    return $telling + ['maxGezet' => $maxGezet, 'weggehaald' => $weggehaald ?? 0];
}
