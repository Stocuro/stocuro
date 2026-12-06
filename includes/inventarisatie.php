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
    // Min <= max (zie minMaxFout()); bij een fout draait verwerkInventarisatie() alles terug.
    $fout = plekFout($ean, $locatie, $min, $max);
    if ($fout !== null) {
        $st = db()->prepare('SELECT productnaam FROM artikelen WHERE ean = :ean');
        $st->execute([':ean' => $ean]);
        throw new RuntimeException(($st->fetchColumn() ?: $ean) . ': ' . $fout);
    }
    zetPlek($ean, $locatie, $min, $max, $kast);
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

    // V2 stap 1c: de voorraad van deze kast, niet van de hele locatie.
    $systeem = [];
    foreach (getTellingArtikelen($locatie, $kast) as $r) $systeem[(string) $r['ean']] = (int) $r['systeemAantal'];
    $kastIdHier = plekBestaandeKastId($locatie, $kast);
    $plekHier = function (string $ean) use ($locatie, $kastIdHier): ?array {
        foreach (plekKastenVan($ean, $locatie) as $k) if ($kastIdHier !== null && $k['kastId'] === $kastIdHier) return $k;
        return null;
    };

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
        $huidigeKast = inventarisatieHuidigeKast($artikel, $locatie); // de vaste kast
        $plek = $plekHier($ean);
        // Ligt het product op deze locatie al in een andere kast (en nog niet
        // in deze)? Dan krijgt het deze kast erbij; wat hier ligt wordt uit
        // die andere kast gehaald (v1.1.3). "Verhuizen": alleen nog hier.
        $andereKast = $plek === null && $huidigeKast !== '' && $huidigeKast !== $kast;
        // Aanvullen: stond het product al in deze kast, dan komt de scan
        // bovenop de voorraad van deze kast (zie verwerkTelling()).
        $bijTellen = $aanvullen && $plek !== null;
        $regels[] = [
            'ean' => $ean,
            'naam' => $artikel['productnaam'],
            'geteld' => $bijTellen ? max(0, $systeem[$ean] ?? 0) + $aantal : $aantal,
            'bijgescand' => $aantal,
            'opgeteld' => $bijTellen,
            // Min/max van deze kast (0 als het product hier nog niet lag).
            'huidigeMin' => $plek['min'] ?? 0,
            'huidigeMax' => $plek['max'] ?? 0,
            'huidigeKast' => $huidigeKast,
            'andereKast' => $andereKast,
            'systeemVoorraad' => $systeem[$ean] ?? 0,
        ];
    }
    $regels = sorteerArtikelRijen($regels, $artikelen);

    $nietAangetroffen = [];
    // Aanvullen: niet-gescande producten van de kast blijven ongemoeid.
    if (!$aanvullen) {
        foreach (array_keys($systeem) as $ean) {
            $ean = (string) $ean;
            if (isset($geteld[$ean])) continue;
            $artikel = $artikelen[$ean] ?? null;
            if ($artikel === null || magazijnOnbeperktOp($ean, $locatie, (string) $artikel['besteltype'])) continue;
            $nietAangetroffen[] = [
                'ean' => $ean,
                'naam' => $artikel['productnaam'],
                'huidigeMax' => $plekHier($ean)['max'] ?? 0,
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

        // Aanvullen: welke producten lagen VÓÓR deze ronde al in deze kast?
        // Hun voorraad in deze kast telt als al geteld (zie verwerkTelling()).
        $aanvulEans = null;
        if ($aanvullen) {
            $aanvulEans = [];
            foreach (getTellingArtikelen($locatie, $kast) as $r) $aanvulEans[(string) $r['ean']] = true;
        }

        $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
        $gescand = [];
        foreach (splitsBekendOnbekend($lines)['bekend'] as $item) {
            $ean = (string) $item['artikel']['ean'];
            if (magazijnOnbeperktOp($ean, $locatie)) continue; // Logistiek, migratie 048
            $gescand[$ean] = true;
        }

        // 1. "Verhuizen naar deze kast": het product ligt voortaan alleen
        //    hier. Deze kast wordt de vaste kast; de andere kasten op deze
        //    locatie vervallen en hun voorraad komt hierheen, waarna de
        //    telling hieronder bepaalt wat er echt ligt.
        $verhuisd = 0;
        foreach (array_map('strval', $verhuizen) as $ean) {
            if (!isset($gescand[$ean])) continue;
            zetKastPlek($ean, $locatie, $kast, null, null);
            maakVasteKast($ean, $locatie, $kast);
            foreach (plekKastenVan($ean, $locatie) as $k) {
                if ($k['kast'] !== '' && mb_strtolower($k['kast']) !== mb_strtolower($kast)) verwijderKastPlek($ean, $locatie, $k['kast'], $gebruikerNaam);
            }
            $verhuisd++;
        }

        // 2. Niet-aangetroffen producten die niet meer in deze kast horen:
        //    de kast vervalt voor hen, vóór de telling. Hun voorraad gaat naar
        //    hun andere (vaste) kast en wordt dus niet als tekort geboekt.
        $weggehaald = 0;
        foreach ($weghalen as $ean) {
            $ean = (string) $ean;
            if (isset($gescand[$ean])) continue;
            $voor = count(plekKastenVan($ean, $locatie));
            verwijderKastPlek($ean, $locatie, $kast, $gebruikerNaam);
            if (count(plekKastenVan($ean, $locatie)) < $voor) $weggehaald++;
        }

        // 3. Tellen: vergelijkt met de voorraad van deze kast. Producten uit
        //    een andere kast worden daar weggehaald en krijgen deze kast
        //    erbij (zie verwerkTelling()).
        $telling = verwerkTelling($locatie, $gs1RawBlock, $gebruikerNaam, $omschrijvingen, $kast, $lotInvoer,
            $aanvullen ? 'Inventarisatie (aanvullen)' : 'Inventarisatie', $aanvulEans);
        if (empty($telling['success'])) {
            if ($eigenTransactie) $pdo->rollBack();
            plekCacheLegen();
            return $telling;
        }

        // 4. Min/max van deze kast vastleggen (ook voor net aangemaakte
        //    artikelen). Standaard max = wat hier geteld is; een min alleen
        //    als die is ingevuld.
        $maxGezet = [];
        foreach ($telling['regels'] as $regel) {
            if ((int) $regel['geteld'] <= 0) continue;
            // Aanvullen: alleen wat nu gescand is krijgt een nieuwe max/min.
            if ($aanvullen && (int) ($regel['bijgescand'] ?? 0) <= 0) continue;
            $ean = (string) $regel['ean'];
            $max = array_key_exists($ean, $maxPerEan) ? max(0, (int) $maxPerEan[$ean]) : (int) $regel['geteld'];
            $min = array_key_exists($ean, $minPerEan) && $minPerEan[$ean] !== null && $minPerEan[$ean] !== ''
                ? max(0, (int) $minPerEan[$ean]) : null;
            if ($min !== null && $min > $max) throw new RuntimeException($regel['naam'] . ': de min mag niet hoger zijn dan de max');
            $huidigeMin = 0;
            foreach (plekKastenVan($ean, $locatie) as $k) if (mb_strtolower($k['kast']) === mb_strtolower($kast)) $huidigeMin = $k['min'];
            zetKastPlek($ean, $locatie, $kast, $min ?? min($huidigeMin, $max), $max);
            $maxGezet[] = ['ean' => $ean, 'naam' => $regel['naam'], 'max' => $max, 'min' => $min, 'vasteKast' => inventarisatieHuidigeKast(['ean' => $ean], $locatie)];
        }
        $vasteKast = [];

        $details = 'Locatie ' . $locatie . ', kast ' . $kast . ($aanvullen ? ' (aanvullen)' : '')
            . ': ' . count($maxGezet) . ' product(en) max/kastlocatie gezet'
            . (!empty($telling['verplaatst']) ? ', ' . count($telling['verplaatst']) . ' uit een andere kast hierheen verplaatst' : '')
            . ($verhuisd ? ', ' . $verhuisd . ' verhuisd naar deze kast' : '')
            . (!empty($weggehaald) ? ', ' . $weggehaald . ' kastlocatie(s) weggehaald' : '')
            . ', ' . $telling['verwerkt'] . ' voorraadcorrectie(s).';
        logAudit($gebruikerNaam, 'Inventarisatie', 'locatie', $locatie, $details);

        if ($eigenTransactie) $pdo->commit();
    } catch (Throwable $e) {
        if ($eigenTransactie && $pdo->inTransaction()) $pdo->rollBack();
        plekCacheLegen();
        throw $e;
    }

    return $telling + ['maxGezet' => $maxGezet, 'weggehaald' => $weggehaald ?? 0];
}
