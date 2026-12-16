<?php
/**
 * Verwerking van scans, verplaatsingen en retouren. Poort van
 * onFormSubmit_Transactielog, onFormSubmit_Verplaatsing_Retournering,
 * handleVerplaatsing, handleRetournering, addToTransactionLog en
 * lookupArtikelen uit Code.gs.
 *
 * addToVoorraadStatus(), addToVoorraadLot_Simple() en
 * controleerVoorraadStatus() zijn vervallen: Voorraad-Status/
 * Voorraad-Lot zijn geen tabellen meer maar live berekeningen
 * (voorraad.php) -- er is dus niets meer om "bij te vullen" of te
 * controleren op ontbrekende rijen (migratieplan hoofdstuk 4.5).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/gs1_parser.php';
require_once __DIR__ . '/logging.php';
require_once __DIR__ . '/orders.php';
// HuidigeVoorraadPerLocatie() voor de "slimme ruimte"-
// omleiding bij Verbruik hieronder.
require_once __DIR__ . '/voorraad.php';
// LocatieNaamVoorSlot('berging') voor
// de "algemene voorraad"-omleiding bij Retourneren hieronder.
require_once __DIR__ . '/locaties.php';
// AddArtikel() voor
// maakArtikelenVoorOnbekendeRegels() hieronder.
require_once __DIR__ . '/artikelen.php';
require_once __DIR__ . '/ontvangst_verdelen.php';
// PasGs1CorrectieToe() in
// splitsBekendOnbekend() hieronder.
require_once __DIR__ . '/lot_correcties.php';
require_once __DIR__ . '/schap_leeg.php';

/**
 * $ean kan het stuk-EAN, het doos-EAN, een
 * alternatieve code, OF de handmatige interne logistiek_code van een
 * artikel zijn -- sommige producten (bijv. voerdraden, PICC-lijnen)
 * hebben zowel een stuk- als een doos-barcode, sommige hebben meerdere
 * losstaande barcodes/QR-codes die allemaal naar hetzelfde fysieke stuk
 * verwijzen (artikel_alternatieve_codes, zie includes/artikelen.php::
 * voegAlternatieveCodeToe() -- "ik heb ook sommige producten die hebben
 * meerdere barcodes/qr codes... niet qua omdozen of andere voorraad,
 * gewoon meerdere codes"), en een product kan daarnaast nog een eigen
 * geprint schaplabel (logistiek_code) hebben. Een stuk-EAN matcht met
 * hoeveelheid 1; een doos-EAN matcht met hoeveelheid =
 * artikelen.eenheden_per_doos; een alternatieve code matcht met
 * hoeveelheid 1 (een productidentiteit, geen doos). Een logistiek_code
 * matcht met hoeveelheid = artikelen.logistiek_eenheden (migratie 054):
 * een interne code kan voor een doos/pak staan (bv. het interne
 * artikelnummer van een ziekenhuismagazijn, "doos à 25"); leeg = 1 stuk. Alle vier geven ALTIJD het stuk-EAN terug (voorraad wordt nooit
 * in "dozen" of onder een andere code bijgehouden) -- de aanroeper
 * (verwerkScan()/verplaatsing()/retournering() hieronder) hoeft dus niet
 * te weten welke van de vier gescand is, alleen hoeveel stuks het
 * voorstelt.
 *
 * logistiek_code is bewust NIET genormaliseerd via normalizeEAN(): dat
 * pad verwacht een numerieke, 14-cijferige GS1-code, en een
 * logistiek_code is vrije alfanumerieke tekst (bijv. "STK-00042") --
 * alleen trimmen, exacte match. Een alternatieve code kan allebei zijn
 * (opgeslagen als genormaliseerde GTIN als die geparst kon worden, anders
 * als vrije tekst), dus daar wordt op beide vormen gematcht.
 *
 * @return array{ean:string, naam:string, prijs:float, hoeveelheid:int}|null
 */
function lookupArtikelen(string $ean): ?array {
    // Gemeld praktijkprobleem: een verpakking kan naast de echte
    // productbarcode ook een QR-code hebben die niets met het product
    // zelf te maken heeft (bijv. een link naar de gebruiksaanwijzing,
    // "http://www.merit.com/ifu/?i=583054") -- scant iemand die per
    // ongeluk, dan is dat GEEN geldige EAN (veel te lang, geen
    // herkenbare GTIN) en normalizeEAN() WEIGERT zo'n waarde terecht
    // (gooit een InvalidArgumentException -- zie includes/ean.php, waar
    // dat voor het HANDMATIGE EAN-invoerveld precies de bedoeling is).
    // Hier, bij het herkennen van een willekeurige scan, mag dat de hele
    // scan-indiening niet laten vastlopen: zo'n regel moet gewoon verder
    // behandeld worden als "geen stuk-/doos-EAN", en kan nog altijd een
    // alternatieve code of logistiek_code zijn (zie hieronder) voordat
    // hij als écht onbekend geldt.
    try {
        $eanNorm = normalizeEAN($ean);
    } catch (InvalidArgumentException $e) {
        $eanNorm = null;
    }

    if ($eanNorm !== null) {
        $stmt = db()->prepare('SELECT ean, productnaam, prijs FROM artikelen WHERE ean = :ean');
        $stmt->execute([':ean' => $eanNorm]);
        $row = $stmt->fetch();
        if ($row) {
            return ['ean' => $row['ean'], 'naam' => $row['productnaam'], 'prijs' => (float) $row['prijs'], 'hoeveelheid' => 1];
        }

        // Niet gevonden als stuk-EAN -- proberen als doos-EAN.
        $stmt = db()->prepare('SELECT ean, productnaam, prijs, eenheden_per_doos FROM artikelen WHERE doos_ean = :ean');
        $stmt->execute([':ean' => $eanNorm]);
        $row = $stmt->fetch();
        if ($row) {
            // max(1, ...) als bescherming tegen een inconsistente/lege
            // eenheden_per_doos -- dan toch 1 stuk boeken i.p.v. 0.
            $hoeveelheid = max(1, (int) $row['eenheden_per_doos']);
            return ['ean' => $row['ean'], 'naam' => $row['productnaam'], 'prijs' => (float) $row['prijs'], 'hoeveelheid' => $hoeveelheid];
        }
    }

    $codeTrimmed = trim($ean);

    // Ook niet als doos-EAN -- proberen als alternatieve
    // barcode/QR-code (zie includes/artikelen.php::voegAlternatieveCodeToe()):
    // sommige producten hebben meerdere, losstaande codes die allemaal naar
    // hetzelfde fysieke stuk verwijzen, altijd hoeveelheid 1 (geen
    // doosvariant). Een alternatieve code kan zelf zowel een genormaliseerde
    // GTIN als vrije tekst zijn (zelfde opslagkeuze als logistiek_code
    // hieronder), dus hier allebei de vormen proberen in één query.
    if ($codeTrimmed !== '') {
        $stmt = db()->prepare(
            'SELECT ar.ean, ar.productnaam, ar.prijs FROM artikel_alternatieve_codes a
             JOIN artikelen ar ON ar.ean = a.ean
             WHERE a.code = :norm OR a.code = :raw'
        );
        $stmt->execute([':norm' => $eanNorm ?? $codeTrimmed, ':raw' => $codeTrimmed]);
        $row = $stmt->fetch();
        if ($row) {
            return ['ean' => $row['ean'], 'naam' => $row['productnaam'], 'prijs' => (float) $row['prijs'], 'hoeveelheid' => 1];
        }
    }

    // Ook niet als alternatieve code -- proberen als interne
    // logistiek_code. Geen normalizeEAN(): exacte, getrimde tekstmatch.
    if ($codeTrimmed !== '') {
        $stmt = db()->prepare('SELECT ean, productnaam, prijs, logistiek_eenheden FROM artikelen WHERE logistiek_code = :code');
        $stmt->execute([':code' => $codeTrimmed]);
        $row = $stmt->fetch();
        if ($row) {
            // Stuks per interne code (migratie 054); leeg/0 = 1 stuk.
            $hoeveelheid = max(1, (int) $row['logistiek_eenheden']);
            return ['ean' => $row['ean'], 'naam' => $row['productnaam'], 'prijs' => (float) $row['prijs'], 'hoeveelheid' => $hoeveelheid];
        }
    }

    logError('EAN_NOT_IN_ARTIKELEN', $ean, 'Product niet gevonden in artikelen');
    return null;
}

// =====================================================================
// ONBEKENDE SCANS : een barcode die
// bij geen van de drie paden in lookupArtikelen() een match oplevert,
// werd voorheen stilzwijgend in de tijdelijke $fouten-array van die ene
// aanroep gezet -- de scanner zag "regel overgeslagen" en daarna was de
// informatie weg, geen enkele beheerder kreeg dit ooit te zien. Nieuwe
// Gedrag, bewust BLOKKEREND : een indiening met
// onbekende regels wordt pas verwerkt als er per onbekende regel een
// korte omschrijving is meegegeven ("wat voor product is dit?"). Zonder
// omschrijving wordt er NIETS geboekt (ook niet de wel-herkende regels
// in dezelfde indiening) en komt de aanroeper terug met precies welke
// regels nog een omschrijving nodig hebben, zodat de frontend die
// kan tonen en de gebruiker opnieuw kan indienen met de tekst erbij.
// Gedeeld door verwerkScan()/verplaatsing()/retournering() hieronder en
// verwerkTelling() in telling.php.
// =====================================================================

/**
 * Splitst een blok scanregels in bekende (klaar om te boeken) en
 * onbekende artikelen. Bewust ná parseGS1Raw() óók de RUWE regel zelf
 * proberen als lookupArtikelen()-zoekterm wanneer er geen GS1-GTIN uit
 * Te halen viel: een geprint logistiek_code-label is geen
 * GS1-128-barcode maar gewone tekst, en zou anders nooit bij
 * lookupArtikelen() aankomen.
 *
 * @return array{bekend: array<int, array{line:string, parsed:array, artikel:array}>, onbekend: array<int, array{line:string, parsed:array}>}
 */
function splitsBekendOnbekend(array $lines, bool $koppelen = true): array {
    $bekend = [];
    $onbekend = [];

    // v1.1.16: aan elkaar geplakte scans eerst uit elkaar halen (2x de kale
    // EAN = 2 stuks), zie gs1SplitsGeplakteScans(). Het scanveld doet dit
    // ook al (splitsGeplakteScans() in app.js); dit is het vangnet.
    foreach (gs1SplitsGeplakteRegels($lines) as $line) {
        $line = trim($line);
        if ($line === '') continue;

        // v1.1.34: productcode + losse "lot jaar"-code, zie gs1SplitsLotJaarRegel().
        $lotJaar = gs1SplitsLotJaarRegel($line);
        $productDeel = $lotJaar ? $lotJaar['product'] : $line;
        $parsed = parseGS1Raw($productDeel);
        $zoekterm = $parsed['ean'] !== '' ? $parsed['ean'] : $productDeel;
        $artikel = lookupArtikelen($zoekterm);
        if ($lotJaar && $artikel && $parsed['lot'] === null) {
            $parsed['lot'] = $lotJaar['lot'];
            $parsed['vervalJaar'] = $lotJaar['jaar'];
            // Hetzelfde lot al eens met een volledige vervaldatum geboekt
            // (in dat jaar): die datum, dan hoeft niemand hem opnieuw in te vullen.
            $parsed['expiry'] = bekendeVervaldatumVanLot((string) $artikel['ean'], $lotJaar['lot'], $lotJaar['jaar']);
        }
        // Als deze exacte barcode al
        // eens handmatig gecorrigeerd is (zie includes/lot_correcties.php),
        // gebruik dan meteen de gecorrigeerde lot/vervaldatum i.p.v.
        // opnieuw de (bekend foute) parse van parseGS1Raw() hierboven.
        $parsed = pasGs1CorrectieToe($line, $parsed);
        // Onbekende barcode met een catalogusnummer erin (GS1 AI 240, zo doet
        // GORE het) dat hoort bij een product met een tijdelijke EAN: dat is
        // dit product (v1.1.10). Bij het echte boeken ($koppelen) krijgt het
        // product meteen deze barcode; in het voorbeeld alleen herkennen.
        if (!$artikel) {
            $artikel = $koppelen ? koppelBarcodeViaCatalogusnummer($parsed) : artikelViaCatalogusnummer($parsed);
        }

        if ($artikel) {
            $bekend[] = ['line' => $line, 'parsed' => $parsed, 'artikel' => $artikel];
        } else {
            $onbekend[] = ['line' => $line, 'parsed' => $parsed];
        }
    }

    return ['bekend' => $bekend, 'onbekend' => $onbekend];
}

/**
 * Vervaldatum ('d-m-Y') waarmee dit lot van dit product eerder geboekt is,
 * als die in het opgegeven jaar valt; anders null (v1.1.34).
 */
function bekendeVervaldatumVanLot(string $ean, string $lot, int $jaar): ?string {
    $st = db()->prepare('SELECT vervaldatum FROM transactielog WHERE ean = :ean AND lot = :lot AND vervaldatum IS NOT NULL AND YEAR(vervaldatum) = :jaar ORDER BY id DESC LIMIT 1');
    $st->execute([':ean' => $ean, ':lot' => $lot, ':jaar' => $jaar]);
    $d = $st->fetchColumn();
    return $d ? date('d-m-Y', strtotime((string) $d)) : null;
}

// -----------------------------------------------------------------
// Producten zonder barcode, aangemaakt op catalogusnummer (v1.1.10): hun EAN
// is tijdelijk ("TIJD" + catalogusnummer). Bevat een gescande barcode het
// catalogusnummer (GS1 AI 240) en is de GTIN nog onbekend, dan is dat
// aantoonbaar hetzelfde product: de tijdelijke EAN wordt de echte barcode.
// -----------------------------------------------------------------
const TIJDELIJKE_EAN_PREFIX = 'TIJD';

function isTijdelijkeEan(string $ean): bool {
    return str_starts_with($ean, TIJDELIJKE_EAN_PREFIX);
}

/** Product met tijdelijke EAN waarvan het catalogusnummer in deze scan staat (alleen bij precies één). */
function artikelViaCatalogusnummer(array $parsed): ?array {
    $ref = strtoupper(trim((string) ($parsed['interneRef'] ?? '')));
    if ($ref === '' || ($parsed['ean'] ?? '') === '') return null;
    $st = db()->prepare("SELECT ean, productnaam, prijs FROM artikelen WHERE UPPER(TRIM(artikelref)) = :r AND ean LIKE :p");
    $st->execute([':r' => $ref, ':p' => TIJDELIJKE_EAN_PREFIX . '%']);
    $rijen = $st->fetchAll();
    if (count($rijen) !== 1) return null;
    return ['ean' => $rijen[0]['ean'], 'naam' => $rijen[0]['productnaam'], 'prijs' => (float) $rijen[0]['prijs'], 'hoeveelheid' => 1, 'viaCatalogusnummer' => true];
}

/** Als artikelViaCatalogusnummer(), en zet meteen de echte barcode op het product (met alle verwijzingen). */
function koppelBarcodeViaCatalogusnummer(array $parsed): ?array {
    $a = artikelViaCatalogusnummer($parsed);
    if (!$a) return null;
    $nieuw = normalizeEAN($parsed['ean']);
    $pdo = db();
    $eigen = !$pdo->inTransaction();
    if ($eigen) $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE artikelen SET ean = :n WHERE ean = :o')->execute([':n' => $nieuw, ':o' => $a['ean']]);
        foreach (ARTIKEL_EAN_CASCADE_TABELLEN as $tabel) {
            $pdo->prepare("UPDATE $tabel SET ean = :n WHERE ean = :o")->execute([':n' => $nieuw, ':o' => $a['ean']]);
        }
        if ($eigen) $pdo->commit();
    } catch (Throwable $e) {
        if ($eigen) $pdo->rollBack();
        logError('KOPPEL_VIA_CATALOGUSNUMMER', $nieuw, $e->getMessage());
        return null;
    }
    if (function_exists('plekCacheLegen')) plekCacheLegen();
    logAudit('systeem', 'barcode_gekoppeld_via_catalogusnummer', 'artikel', $nieuw,
        "'{$a['naam']}': tijdelijke EAN {$a['ean']} vervangen door gescande barcode $nieuw (catalogusnummer " . ($parsed['interneRef'] ?? '') . ')');
    return lookupArtikelen($nieuw);
}

/**
 * $omschrijvingen: map van getrimde ruwe regel -> door de gebruiker
 * ingevulde omschrijving. Retourneert de ruwe regels uit $onbekend die
 * nog GEEN (niet-lege) omschrijving hebben -- lege array betekent: alles
 * heeft er een, de indiening mag doorgaan.
 */
function ontbrekendeOmschrijvingen(array $onbekend, array $omschrijvingen): array {
    $ontbrekend = [];
    foreach ($onbekend as $item) {
        $tekst = trim((string) ($omschrijvingen[$item['line']] ?? ''));
        if ($tekst === '') $ontbrekend[] = $item['line'];
    }
    return $ontbrekend;
}

/**
 * Best-effort EAN-achtige sleutel voor een ruwe scanregel waar geen GTIN
 * uit geparst kon worden. Gemeld praktijkprobleem: een verpakking kan
 * naast de echte productbarcode ook een QR-code hebben die niets met het
 * product te maken heeft (bijv. een link naar de gebruiksaanwijzing) --
 * scant iemand die per ongeluk, dan gooit normalizeEAN() terecht een
 * InvalidArgumentException (veel te lang, geen herkenbare GTIN -- zie
 * includes/ean.php). Hier, bij het afhandelen van een onbekende scan, mag
 * dat de hele indiening niet laten vastlopen met een rauwe PHP-fout.
 *
 * Bij zo'n onnormaliseerbare regel wordt een deterministische 14-tekens
 * plaatshouder teruggegeven (crc32-hash van de ruwe regel) i.p.v. een
 * exception -- dezelfde foutscan levert dus altijd dezelfde plaatshouder
 * op, zodat herhaalde scans van hetzelfde "verkeerde label" in Onbekende
 * Producten nog steeds netjes samen gegroepeerd worden. 'geldig' => false
 * laat de aanroeper weten dat dit GEEN echte EAN is -- zie
 * maakArtikelenVoorOnbekendeRegels() hieronder, die hierom bewust GEEN
 * artikel aanmaakt voor zo'n regel (dat zou een zinloos "product" met een
 * plaatshouder-EAN opleveren).
 *
 * @return array{ean:string, geldig:bool}
 */
function veiligeEanOfPlaatshouder(string $line): array {
    try {
        return ['ean' => normalizeEAN($line), 'geldig' => true];
    } catch (InvalidArgumentException $e) {
        return ['ean' => str_pad(substr(hash('crc32b', $line), 0, 14), 14, '0'), 'geldig' => false];
    }
}

/**
 * Schrijft elke onbekende regel weg naar onbekende_scans, met de
 * omschrijving die de gebruiker ervoor heeft ingevuld -- alleen aan te
 * roepen nadat ontbrekendeOmschrijvingen() een lege array teruggaf.
 * ean = de geparste GTIN indien beschikbaar, anders een best-effort
 * plaatshouder (zie veiligeEanOfPlaatshouder() hierboven) -- puur voor
 * latere herkenning in het Admin-scherm "Onbekende Producten", geen
 * garantie dat dit een geldig GS1-EAN is.
 */
function loggeOnbekendeScans(array $onbekend, array $omschrijvingen, ?string $locatie, string $transactieType, ?string $gebruikerNaam): void {
    if (empty($onbekend)) return;

    $stmt = db()->prepare(
        'INSERT INTO onbekende_scans (ean, gs1_raw, omschrijving, locatie, transactietype, gebruiker_naam)
         VALUES (:ean, :gs1_raw, :omschrijving, :locatie, :type, :gebruiker)'
    );
    foreach ($onbekend as $item) {
        $ean = $item['parsed']['ean'] !== '' ? $item['parsed']['ean'] : veiligeEanOfPlaatshouder($item['line'])['ean'];
        $stmt->execute([
            ':ean' => $ean, ':gs1_raw' => $item['line'],
            ':omschrijving' => trim((string) ($omschrijvingen[$item['line']] ?? '')),
            ':locatie' => $locatie, ':type' => $transactieType, ':gebruiker' => $gebruikerNaam,
        ]);
    }
}

/**
 * "ik wil dat dit product direct wordt
 * aangemaakt met de tijdelijke naam die de laborant op dat moment
 * invult. Het systeem kan dan namelijk direct met dit product gaan
 * werken en tonen." Voorheen bleef een onbekende regel, ook ná het
 * invullen van een omschrijving, uitsluitend een logregel in
 * onbekende_scans -- het product zelf bestond nog nergens (niet in de
 * catalogus, niet in de voorraad) totdat een beheerder later handmatig
 * naar "Onbekende Producten" ging en het volledige aanmaakformulier
 * invulde. Nu wordt er, zodra ontbrekendeOmschrijvingen() leeg is (dus
 * elke onbekende regel een omschrijving heeft), METEEN een echt artikel
 * aangemaakt via addArtikel() -- met de omschrijving als tijdelijke
 * productnaam, verder alle standaardwaarden (prijs 0, besteltype
 * Automatisch, geen categorie) -- zodat de huidige indiening dit
 * product meteen als BEKEND kan boeken, precies zoals elk ander
 * artikel.
 *
 * loggeOnbekendeScans() hierboven blijft door de aanroeper ONVERANDERD
 * aangeroepen met de oorspronkelijke $onbekend-lijst: het product blijft
 * dus gewoon zichtbaar op het Admin-scherm "Onbekende Producten" (nu als
 * "nog af te ronden" i.p.v. "nog aan te maken"), totdat een beheerder
 * daar de echte naam/categorie/prijs/etc. invult -- zie
 * markeerOnbekendeScanVerwerkt() in api/product_edit.php.
 *
 * Idempotent: bestaat er al een artikel met dit EAN (bijv. twee regels
 * met dezelfde onbekende barcode in één indiening, of een eerdere scan
 * die 'm al aanmaakte), dan wordt dat artikel gewoon hergebruikt i.p.v.
 * een dubbele aanmaak-poging (die toch zou stuklopen op de UNIQUE-
 * constraint op artikelen.ean).
 *
 * $lotloos: map ruwe regel -> bool, "dit product heeft geen lotnummer/
 * vervaldatum" -- het vinkje dat toonOnbekendeBarcodesPaneel()
 * (assets/js/app.js) bij het omschrijven van een onbekende scan aanbiedt.
 * Alleen van toepassing als er hier daadwerkelijk een NIEUW artikel wordt
 * aangemaakt (zie addArtikel() hieronder): een al bestaand artikel
 * (`$bestaand` hieronder) behoudt zijn eigen, al eerder vastgelegde
 * lot_tracking-waarde.
 *
 * @return array{nieuwBekend: array<int, array{line:string, parsed:array, artikel:array}>, nogOnbekend: array<int, array{line:string, parsed:array}>}
 *   nieuwBekend heeft dezelfde vorm als splitsBekendOnbekend()['bekend']
 *   en is bedoeld om daar meteen aan toegevoegd te worden (array_merge).
 *   nogOnbekend is in de praktijk vrijwel altijd leeg -- alleen gevuld als
 *   addArtikel() zelf onverhoopt faalt, OF als de ruwe regel niet eens
 *   als EAN genormaliseerd kon worden (zie veiligeEanOfPlaatshouder()
 *   hierboven -- bijv. een per ongeluk gescande QR-code met een URL
 *   i.p.v. een productbarcode; daar wordt dan BEWUST geen artikel voor
 *   aangemaakt).
 */
function maakArtikelenVoorOnbekendeRegels(array $onbekend, array $omschrijvingen, ?string $gebruikerNaam, array $lotloos = []): array {
    if (empty($onbekend)) return ['nieuwBekend' => [], 'nogOnbekend' => []];

    $nieuwBekend = [];
    $nogOnbekend = [];

    foreach ($onbekend as $item) {
        if ($item['parsed']['ean'] !== '') {
            $ean = $item['parsed']['ean'];
        } else {
            $sleutel = veiligeEanOfPlaatshouder($item['line']);
            if (!$sleutel['geldig']) {
                // Geen bruikbare EAN uit te halen -- blijft onbekend
                // (zichtbaar in "Onbekende Producten" via
                // loggeOnbekendeScans(), die wél een plaatshouder
                // gebruikt voor de weergave) i.p.v. hier een zinloos
                // "product" met een plaatshouder-EAN aan te maken.
                $nogOnbekend[] = $item;
                continue;
            }
            $ean = $sleutel['ean'];
        }
        $omschrijving = trim((string) ($omschrijvingen[$item['line']] ?? ''));

        $stmt = db()->prepare('SELECT productnaam, prijs FROM artikelen WHERE ean = :ean');
        $stmt->execute([':ean' => $ean]);
        $bestaand = $stmt->fetch();

        if ($bestaand) {
            $naam = $bestaand['productnaam'];
            $prijs = (float) $bestaand['prijs'];
        } else {
            $lotTracking = !empty($lotloos[$item['line']]) ? 'zonder_lot' : 'automatisch';
            $result = addArtikel(['productnaam' => $omschrijving, 'ean' => $ean, 'lot_tracking' => $lotTracking], $gebruikerNaam);
            if (!$result['success']) {
                // Zeer onwaarschijnlijk (addArtikel() heeft hier al een
                // niet-lege naam en EAN) -- als het toch misgaat, blijft de
                // regel gewoon "onbekend" zoals voorheen i.p.v. de hele
                // indiening te laten mislukken.
                $nogOnbekend[] = $item;
                continue;
            }
            $naam = $omschrijving;
            $prijs = 0.0;
        }

        $nieuwBekend[] = [
            'line' => $item['line'], 'parsed' => $item['parsed'],
            'artikel' => ['ean' => $ean, 'naam' => $naam, 'prijs' => $prijs, 'hoeveelheid' => 1],
        ];
    }

    return ['nieuwBekend' => $nieuwBekend, 'nogOnbekend' => $nogOnbekend];
}

/**
 * "de hele registratie rondom
 * eenmalige bestellingen ook rond maken" -- zodra iemand later een
 * eerder ontvangen eenmalige-bestelling-item gewoon via het BESTAANDE
 * Verbruik- of Verplaatsing+Retouren-scherm scant (géén nieuw veld, géén
 * aparte koppelstap: "als deze barcode overeen komt met de eenmalige
 * bestelling dan moet hij uit deze bestelling worden verwijderd"), moet
 * dat item op de bestelling zelf zichtbaar overgaan naar 'verbruikt' of
 * 'retour'. Matcht op EAN + exact hetzelfde lot (null-veilig via <=>,
 * MySQL/MariaDB's null-safe gelijkheidsoperator) tegen de OUDSTE nog
 * openstaande ('ontvangen') regel -- dat is een bewust lichte, niet-
 * verplichte koppeling: geen match (geen eenmalige bestelling met dat
 * EAN+lot openstaand) betekent gewoon een normale scan zoals altijd,
 * geen foutmelding, geen blokkade.
 *
 * $bekendeItems heeft dezelfde vorm als splitsBekendOnbekend()['bekend']
 * hierboven, MAAR dan met een extra sleutel 'transactielog_id' per regel
 * -- het id van de transactielog-rij die deze specifieke
 * scanregel heeft geboekt (zie verwerkScan()/retournering() hieronder).
 * $nieuweStatus is 'verbruikt' (vanuit verwerkScan() bij transactietype
 * 'Verbruik') of 'retour' (vanuit retournering()).
 *
 * De vastgelegde transactielog_id is wat verwijderTransactieRegel() straks
 * gebruikt om deze koppeling weer terug te draaien als de gebruiker die
 * transactie via Recente Transacties verwijdert -- zie
 * ontkoppelEenmaligeBestellingItem() hieronder.
 */
function koppelScanAanEenmaligeBestellingItems(array $bekendeItems, string $nieuweStatus, ?string $gebruikerNaam, ?array $alleenBestellingIds = null): void {
    if (empty($bekendeItems)) return;

    // $alleenBestellingIds (v1.1.10): retour van één patiëntorder -- dan alleen
    // stukken van die order, niet het oudste stuk met hetzelfde lot uit een andere.
    $beperk = $alleenBestellingIds ? ' AND eenmalige_bestelling_id IN (' . implode(',', array_map('intval', $alleenBestellingIds)) . ')' : '';
    $vind = db()->prepare(
        "SELECT id, eenmalige_bestelling_id FROM eenmalige_bestelling_items
         WHERE ean = :ean AND status = 'ontvangen' AND lot <=> :lot$beperk
         ORDER BY aangemaakt_op ASC LIMIT 1"
    );
    $bijwerken = db()->prepare(
        'UPDATE eenmalige_bestelling_items
         SET status = :status, transactielog_id = :transactielog_id, afgehandeld_op = NOW(), afgehandeld_door = :door
         WHERE id = :id'
    );

    foreach ($bekendeItems as $item) {
        // Verwerkscan() (includes/transacties.php) kan het lotnummer van
        // deze regel inmiddels opgelost/overschreven hebben (zie
        // isLotVerwacht()/lotenOpVoorraadVoorEanLocatie() in
        // includes/voorraad.php) -- dan is 'lot' het werkelijk geboekte
        // lotnummer, en moet DAT gebruikt worden i.p.v. de originele
        // (mogelijk lege) geparste waarde. Verplaatsing()/retournering()
        // kennen dit niet en geven gewoon de parsed-waarde door, zoals altijd.
        $lot = array_key_exists('lot', $item)
            ? $item['lot']
            : (($item['parsed']['lot'] ?? '') !== '' ? $item['parsed']['lot'] : null);
        $vind->execute([':ean' => $item['artikel']['ean'], ':lot' => $lot]);
        $rij = $vind->fetch();
        if ($rij) {
            $bijwerken->execute([
                ':status' => $nieuweStatus, ':transactielog_id' => $item['transactielog_id'] ?? null,
                ':door' => $gebruikerNaam, ':id' => (int) $rij['id'],
            ]);
            herbereekenEenmaligeBestellingStatusNaScan((int) $rij['eenmalige_bestelling_id']);
        }
    }
}

/**
 * "de hele registratie ook rond" --
 * na het bijwerken van een enkel item hierboven, zodra GEEN item van die
 * eenmalige bestelling meer op 'ontvangen' staat (alles is inmiddels
 * verbruikt of geretourneerd), mag de bestelling zelf ook als afgerond
 * gemarkeerd worden: uitsluitend 'verbruikt' -> status 'Gebruikt'; een
 * MIX van verbruikt/retour (of uitsluitend retour) -> status
 * 'Retourneren' ("het andere deel is geretourneerd... mag de hele status
 * worden afgerond naar Retourneren"). Rechtstreeks met SQL i.p.v. via
 * updateEenmaligeBestelling()/EENMALIGE_BESTELLING_STATUSSEN (includes/
 * eenmalige_bestellingen.php) om een circulaire require met dat bestand
 * (dat DIT bestand al required) te vermijden. De WHERE status NOT IN
 * (...)-guard voorkomt dat een al handmatig afgeronde bestelling
 * overschreven wordt, en dat dit bij een volgende matching regel opnieuw
 * (nutteloos) wordt weggeschreven.
 */
function herbereekenEenmaligeBestellingStatusNaScan(int $bestellingId): void {
    $stmt = db()->prepare('SELECT status FROM eenmalige_bestelling_items WHERE eenmalige_bestelling_id = :id');
    $stmt->execute([':id' => $bestellingId]);
    $statussen = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (empty($statussen) || in_array('ontvangen', $statussen, true)) return;

    // v1.1.10: 'voorraad' = bewust als gewone voorraad gehouden. Alleen
    // voorraad (geen verbruik, geen retour) -> 'Op voorraad'.
    $nieuweStatus = in_array('retour', $statussen, true) ? 'Retourneren'
        : (in_array('verbruikt', $statussen, true) ? 'Gebruikt' : 'Op voorraad');
    db()->prepare(
        "UPDATE eenmalige_bestellingen SET status = :status WHERE id = :id AND status NOT IN ('Gebruikt', 'Retourneren', 'Op voorraad')"
    )->execute([':status' => $nieuweStatus, ':id' => $bestellingId]);
}

/**
 * Genereert een nieuwe batch_id: één willekeurige hex-string per
 * Ingediende scanactie, zodat alle regels die uit die ene
 * indiening voortkomen (elke gescande barcode bij Ontvangst/Verbruik/
 * Vervallen Afboeken/Retournering, of het uit+in-paar per gescand
 * artikel bij Verplaatsing) achteraf als één geheel herkend en
 * gecorrigeerd kunnen worden -- zie getRecenteTransactiesGegroepeerd()
 * en bewerkTransactieBatch()/verwijderTransactieBatch() verderop.
 */
function nieuweBatchId(): string {
    return bin2hex(random_bytes(16));
}

/**
 * $prijsOpMoment: de artikelprijs op het moment van deze transactie,
 * vastgelegd als onveranderlijke snapshot. Rapportages
 * over verbruik in het verleden moeten deze kolom gebruiken, niet de
 * (mogelijk inmiddels gewijzigde) actuele artikelen.prijs.
 */
function insertTransactieRegel(
    string $tijdstempel, string $ean, ?string $lot, ?string $vervaldatumSql, string $locatie,
    string $type, int $hoeveelheid, ?float $prijsOpMoment, ?string $specialist, ?string $procedureType,
    ?string $opmerking, ?string $gs1Raw, string $productnaam, ?string $aangemaaktDoor = null, ?string $batchId = null,
    int|false|null $kastId = false
): int {
    // V2 stap 1d: een scankeuze als "Noodbak" is een kast van een locatie.
    $alias = plekScanAlias($locatie);
    if ($alias !== null) {
        $locatie = $alias['locatie'];
        if ($kastId === false) $kastId = $alias['kastId'];
    }
    // V2 stap 1c: elke boeking hoort bij een kast. false = Stocuro kiest
    // (vaste kast bij inkomend, de kast waar het lot ligt bij uitgaand; zie
    // plekKastenVoorBoeking()). Een uitgaande boeking kan zo over twee
    // kasten verdeeld worden: dan worden het twee regels in dezelfde batch.
    $verdeling = $kastId === false
        ? plekKastenVoorBoeking($ean, $locatie, $lot, $vervaldatumSql, $type, $hoeveelheid)
        : [[$kastId, $hoeveelheid]];
    $stmt = db()->prepare(
        'INSERT INTO transactielog
            (tijdstempel, batch_id, ean, lot, vervaldatum, locatie, kast_id, transactietype, hoeveelheid, prijs_op_moment, specialist, procedure_type, aangemaakt_door, opmerking, gs1_raw, productnaam)
         VALUES (:tijdstempel, :batch_id, :ean, :lot, :vervaldatum, :locatie, :kast, :type, :hoeveelheid, :prijs, :specialist, :procedure, :door, :opmerking, :gs1raw, :naam)'
    );
    $eersteId = 0;
    foreach ($verdeling as [$kast, $aantal]) {
        $stmt->execute([
            ':tijdstempel' => $tijdstempel, ':batch_id' => $batchId, ':ean' => $ean, ':lot' => $lot, ':vervaldatum' => $vervaldatumSql,
            ':locatie' => $locatie, ':kast' => $kast, ':type' => $type, ':hoeveelheid' => $aantal, ':prijs' => $prijsOpMoment,
            ':specialist' => $specialist, ':procedure' => $procedureType, ':door' => $aangemaaktDoor, ':opmerking' => $opmerking,
            ':gs1raw' => $gs1Raw, ':naam' => $productnaam,
        ]);
        // Het teruggegeven id wordt gebruikt om (bij Verbruik/
        // Retournering) de koppeling met een eenmalige-bestelling-item vast te
        // leggen -- zie koppelScanAanEenmaligeBestellingItems() hieronder.
        if ($eersteId === 0) $eersteId = (int) db()->lastInsertId();
    }
    // "Schap leeg" (v1.1.10): weer uit deze locatie gehaald of daar ontvangen
    // = weer beschikbaar, de open periode sluit. Zie includes/schap_leeg.php.
    if (in_array($type, ['Verplaatsing uit', 'Ontvangst'], true) && $hoeveelheid > 0) {
        sluitSchapLeeg($ean, $locatie);
    }
    return $eersteId;
}

/**
 * "een voorraad van -1 kan niet. Stel
 * dit punt bereik je toch dan heeft dit te maken met een telfout in de
 * voorraad. Blijf dan gewoon op 0 maar registreer wel dat het product
 * verbruikt is." Roep dit aan VLAK NA elke uitgaande boeking (Verbruik,
 * Vervallen, Verplaatsing uit, Retournering) die de berekende voorraad
 * van een (ean, locatie[, lot]) negatief zou kunnen laten worden -- de
 * scan zelf is dan al onvoorwaardelijk geboekt (nooit geweigerd/
 * geblokkeerd, dat is hier expliciet niet gewenst), dit controleert
 * alleen wat de RESULTERENDE voorraad nu is.
 *
 * Boekt zo nodig een compenserende correctie zodat de weergegeven
 * voorraad nooit onder 0 zakt. Eigen transactietype 'Correctie:
 * negatieve voorraad' (migratie 043_negatieve_voorraad_correctie_type.sql)
 * -- NIET hergebruikt 'Telling: overschot' (de oude aanpak, tot
 * gemeld praktijkprobleem): die laatste is voor een ECHTE,
 * gebruiker-geïnitieerde kastcontrole-afwijking (verwerkTelling() in
 * includes/telling.php), die óók lot=NULL kan hebben voor een
 * genuinely lotloos product. Op (transactietype, lot) alleen waren de
 * twee dus niet te onderscheiden, waardoor deze automatische correctie
 * als een nep "lot" verscheen in Loten op Voorraad/Vervaldatums &
 * Lotbeheer (voorraadLot(), includes/voorraad.php) en in de
 * "Ontbrekende Batch"-takenlijst (getOntbrekendeBatchTaken(), includes/
 * taken.php) -- een melding die niemand kan oplossen, want er is geen
 * fysiek lot dat ontbreekt, puur een boekhoudkundige bijstelling. Dit
 * eigen type telt nog wél mee in TRANSACTIETYPES_INKOMEND (het
 * EAN+locatie-totaal moet wél kloppen), maar voorraadLot()/
 * getOntbrekendeBatchTaken() sluiten dit type nu expliciet uit van hun
 * per-lot-weergave. De opmerking maakt het verschil met een echte,
 * fysieke kastcontrole ook in Recente Transacties duidelijk herkenbaar.
 *
 * Lot-specifiek i.p.v. alleen het EAN+locatie-totaal (sinds v1.0.29):
 * gemeld dat bij één lot op voorraad, overconsumptie van dat lot alleen
 * het EAN-totaal corrigeerde -- het specifieke lot zelf bleef zichtbaar
 * negatief ("TEKORT"-badge) in Loten op Voorraad, terwijl Overzicht/
 * Voorraad al netjes 0 toonde. Verwarrend (twee schermen die elkaar
 * tegenspreken) en in strijd met het uitgangspunt "voorraad kan nooit
 * negatief zijn" -- dat moet ook op lotniveau gelden, niet alleen
 * aggregaatniveau. Is $lot bekend (de boeking die net plaatsvond had een
 * lotnummer), dan wordt nu PRECIES DAT lot gecontroleerd/gecorrigeerd
 * (huidigeVoorraadVoorLot()) i.p.v. het bredere EAN+locatie-totaal --
 * dat corrigeert vanzelf ook het totaal mee (de correctieregel telt mee
 * in TRANSACTIETYPES_INKOMEND), én is preciezer: de correctie zelf krijgt
 * nu het echte lotnummer mee, dus in Recente Transacties is meteen
 * zichtbaar WELK lot de afwijking had, niet alleen dat er iets afwijkt.
 * Dit vangt ook het oudere, bewust gebouwde multi-lot-scenario
 * (verbruik per ongeluk tegen het verkeerde van twee lotten geboekt,
 * EAN-totaal bleef toen kloppend) nu automatisch op -- de TEKORT-badge
 * in voorraadLot() blijft bestaan als defensief vangnet (bv. voor data
 * van vóór deze fix, of een handmatige lot-correctie elders), maar is
 * via deze drie aanroeppaden niet meer normaal bereikbaar. Is $lot
 * NULL (scan zonder lot, genuinely lotloos product of bevestigd
 * "geen lot"), dan blijft de oude aggregaat-correctie ongewijzigd --
 * daar IS het EAN+locatie-totaal het enige zinvolle niveau.
 */
/**
 * v1.1.21: scanregels (Verbruik) waarvan het GESCANDE lot nergens meer op
 * voorraad ligt -- ook niet na eerdere scans van hetzelfde lot in deze
 * ronde -- terwijl het al eens verbruikt is (eerder, of eerder in deze
 * ronde). Per regel: de regel, productnaam, lot en het laatste verbruik
 * (wanneer en waar). Lege lijst = niets aan de hand.
 */
function alVerbruikteLotten(array $items): array {
    $uit = [];
    $inRonde = []; // ean|lot -> aantal keer al in deze ronde
    $laatste = db()->prepare("SELECT tijdstempel, locatie FROM transactielog WHERE ean = ? AND lot = ? AND transactietype = 'Verbruik' ORDER BY tijdstempel DESC, id DESC LIMIT 1");
    foreach ($items as $item) {
        $lot = trim((string) ($item['parsed']['lot'] ?? ''));
        if ($lot === '') continue;
        $ean = $item['artikel']['ean'];
        $k = $ean . '|' . $lot;
        $eerderInRonde = $inRonde[$k] ?? 0;
        $inRonde[$k] = $eerderInRonde + 1;
        $voorraad = array_sum(array_map(fn($n) => max(0, (int) $n), huidigeVoorraadPerLocatie($ean, $lot)));
        if ($voorraad - $eerderInRonde > 0) continue;
        $laatste->execute([$ean, $lot]);
        $vorig = $laatste->fetch();
        if (!$vorig && $eerderInRonde === 0) continue; // nooit verbruikt: geen dubbele scan
        $uit[] = ['line' => $item['line'], 'naam' => $item['artikel']['naam'], 'lot' => $lot,
            'op' => $vorig['tijdstempel'] ?? null, 'locatie' => $vorig ? actueleNaam('locatie', (string) $vorig['locatie']) : null,
            'zelfdeRonde' => $eerderInRonde > 0];
    }
    return $uit;
}

/** Besteltype van een artikel (v1.1.29), voor de afboekregel bij Verbruik. */
function verbruikBesteltype(string $ean): string {
    static $cache = [];
    if (!array_key_exists($ean, $cache)) {
        $st = db()->prepare('SELECT besteltype FROM artikelen WHERE ean = :e');
        $st->execute([':e' => $ean]);
        $cache[$ean] = (string) $st->fetchColumn();
    }
    return $cache[$ean];
}

function voorkomNegatieveVoorraad(string $ean, string $locatie, ?string $lot, ?string $vervaldatumSql, string $artikelNaam, ?float $prijsOpMoment, ?string $gebruikerNaam = null): void {
    $huidig = huidigeVoorraadVoorLot($ean, $locatie, $lot);
    if ($huidig >= 0) return;

    $tekort = abs($huidig);
    $wat = $lot !== null ? "van lot $lot van dit product" : "van dit product";
    $opmerking = "Automatische correctie: deze boeking zou de voorraad $wat op $locatie op $huidig hebben gebracht, wat niet kan. "
        . "Voorraad teruggezet naar 0 -- wijst op een telfout, controleer de kastvoorraad op deze locatie.";
    // v1.1.29: het magazijn dat Logistiek beheert telt Stocuro niet; verbruik
    // daaruit is geen telfout.
    if (magazijnOnbeperktOp($ean, $locatie)) {
        $opmerking = "Verbruik uit $locatie, dat Logistiek beheert: Stocuro telt die voorraad niet, dus teruggezet naar 0 (geen telfout).";
    }
    insertTransactieRegel(
        date('Y-m-d H:i:s'), $ean, $lot, $vervaldatumSql, $locatie, 'Correctie: negatieve voorraad', $tekort,
        $prijsOpMoment, null, null, $opmerking, null, $artikelNaam, $gebruikerNaam
    );
}

/**
 * Lost ontbrekende lotnummers op voor een lijst "bekende" scanregels
 * (zelfde vorm als splitsBekendOnbekend()['bekend']) -- gedeeld door
 * verwerkScan() (Ontvangst/Verbruik), verplaatsing(), retournering() en
 * verwerkTelling(), zodat alle vijf scanformulieren dezelfde
 * lot-veiligheid hebben i.p.v. dat alleen Ontvangst/Verbruik 'm kregen.
 *
 * Gemeld praktijkprobleem: sommige producten hebben naast de GS1-
 * combinatiebarcode (GTIN+lot+vervaldatum) nog een losse, "armere"
 * barcode zonder die gegevens. Scan je die per ongeluk, dan werd een
 * scan zonder lot voorheen altijd stilzwijgend geboekt, ook als dit
 * product normaal wél een lotnummer heeft (traceerbaarheidsprobleem,
 * vooral bij implantaten). isLotVerwacht() (includes/voorraad.php)
 * onderscheidt dat geval van een product dat ÜBERHAUPT geen lotnummer
 * heeft (daar is lot=null altijd gewoon correct).
 *
 * Elk item in $items moet al een 'effectieveLocatie'-sleutel hebben --
 * de aanroeper bepaalt die vooraf (bv. de "slimme ruimte"-omleiding bij
 * Verbruik, of de "omleiden naar Berging"-logica bij Retournering),
 * deze functie weet daar zelf niets van, ze gebruikt 'm alleen om de
 * lot-resolutie-queries (lotenOpVoorraadVoorEanLocatie()) op de juiste
 * locatie te richten.
 *
 * $gebruiktVoorraadResolutie: of lotenOpVoorraadVoorEanLocatie()/FEFO
 * overhaupt geprobeerd mag worden. Bij Ontvangst (en alleen daar): nee
 * -- je VOEGT net voorraad toe, er is nog niets om op te varen, dus
 * blijft daar altijd een echte vraag over als er geen lot elders in
 * dezelfde indiening te vinden is.
 *
 * $lotInvoer: handmatige/scan-oplossingen van een eerder geblokkeerde
 * ronde van DEZE indiening (zie toonLotOntbrekendPaneel() in
 * assets/js/app.js) -- map ruwe regel -> ['bevestigd'=>true] of
 * ['lot'=>?, 'vervaldatum'=>? (SQL 'Y-m-d' of null)].
 *
 * $altijdOplossen (v1.1.12): afboeken uit voorraad (Verbruik, Vervallen,
 * Verplaatsen, Retour) blokkeert nooit meer op een ontbrekend lot. De
 * laborant krijgt tijdens het scannen een melding en kan de volledige
 * barcode alsnog scannen; doet hij dat niet, dan is dat geaccepteerd. Lukt
 * het hierboven niet (geen lot met vervaldatum op voorraad), dan: bij
 * meerdere lotten het lot met de meeste stuks, zonder lot op voorraad
 * gewoon zonder lot. Het gaat om een kloppende voorraad per product.
 * Ontvangst en tellingen geven $altijdOplossen niet mee: daar blijft het
 * een vraag (je voegt voorraad toe c.q. telt per lot). Producten op
 * 'met_lot' (bijv. implantaten, zie lotAltijdVerplicht()) krijgen nooit
 * een aangenomen lot: geen FEFO, geen grootste partij, geen "zonder lot".
 *
 * Alles-of-niets: bij één of meer onopgeloste regels is 'resolved' leeg
 * en bevat 'lotProblemen' precies welke regels nog een keuze nodig
 * hebben -- de aanroeper boekt dan NIETS (ook niet de regels zonder
 * probleem) en stuurt 'lotProblemen' terug naar de frontend.
 *
 * @param list<array{line:string, parsed:array, artikel:array, effectieveLocatie:string}> $items
 * @return array{resolved: list<array>, lotProblemen: list<array>}
 *   resolved heeft dezelfde items als $items, aangevuld met 'lot',
 *   'expirySql' en 'lotNotitie'.
 */
function losLottenOp(array $items, bool $gebruiktVoorraadResolutie, array $lotInvoer, bool $altijdOplossen = false): array {
    // Lotten die in DEZE indiening zelf al voor een EAN zijn meegescand --
    // bijv. twee combi-barcodes (met lot) plus een kale barcode (zonder
    // lot) van dezelfde levering, allemaal in één indiening. isLotVerwacht()
    // hieronder kijkt alleen naar al EERDER VASTGELEGDE (gecommitte)
    // transacties, dus deze indiening zelf levert daar nog geen
    // geschiedenis voor op -- zonder dit zou identiek gedrag op de EERSTE
    // keer (nog geen voorgeschiedenis) dus "gewoon doorgaan" opleveren,
    // maar op een LATERE, losse scan van alleen de kale barcode (nu wél
    // voorgeschiedenis) alsnog geblokkeerd worden. Dat is logisch correct
    // maar voelt inconsistent -- dit lost het meteen op binnen één
    // indiening: alleen gebruikt als er voor dit EAN precies ÉÉN
    // onderscheidend lot in deze indiening voorkomt (bij twee verschillende
    // lotten in dezelfde indiening -- bv. een levering met twee batches
    // tegelijk -- blijft het een echte vraag).
    $lotPerEanInIndiening = [];
    foreach ($items as $item) {
        if ($item['parsed']['lot'] === null) continue;
        $lotPerEanInIndiening[$item['artikel']['ean']][$item['parsed']['lot']] = gs1ExpiryToSqlDate($item['parsed']['expiry']);
    }

    $resolved = [];
    $lotProblemen = [];
    $lotenCache = [];
    // v1.1.38: resterende voorraad zonder lot per EAN|locatie binnen deze
    // indiening (lot via de doos), zodat twee losse stuks niet allebei de
    // laatste stuk zonder lot "pakken".
    $zonderLotRest = [];
    // v1.1.39: idem bij telling/hertelling (zonder lot, daarna doos-lotten).
    $telPool = [];
    foreach ($items as $item) {
        $parsed = $item['parsed'];
        $artikel = $item['artikel'];
        $line = $item['line'];
        $effectieveLocatie = $item['effectieveLocatie'];

        $lot = $parsed['lot'];
        $expirySql = gs1ExpiryToSqlDate($parsed['expiry']);
        $lotNotitie = null;

        // v1.1.34: lot gescand, maar van de vervaldatum alleen het jaar (zie
        // gs1SplitsLotJaarRegel()). De maand staat op de verpakking: vragen,
        // behalve bij afboeken uit voorraad (dan telt het lot).
        if ($lot !== null && $expirySql === null && !empty($parsed['vervalJaar'])) {
            $invoer = $lotInvoer[$line] ?? null;
            if ($invoer !== null && !empty($invoer['vervaldatum'])) {
                $expirySql = (string) $invoer['vervaldatum'];
                if (!empty($invoer['lot'])) $lot = trim((string) $invoer['lot']);
                $lotNotitie = '(vervaldatum handmatig aangevuld: in de barcode alleen het jaar)';
            } elseif ($invoer !== null && !empty($invoer['bevestigd'])) {
                $lotNotitie = '(bevestigd: zonder vervaldatum geboekt)';
            } elseif (!$altijdOplossen) {
                $lotProblemen[] = [
                    'line' => $line, 'ean' => $artikel['ean'], 'naam' => $artikel['naam'],
                    'lot' => $lot, 'vervalJaar' => (int) $parsed['vervalJaar'], 'lotenOpVoorraad' => [],
                ];
                continue;
            }
            $resolved[] = $item + ['lot' => $lot, 'expirySql' => $expirySql, 'lotNotitie' => $lotNotitie];
            continue;
        }

        if ($lot === null && isLotVerwacht($artikel['ean'])) {
            $invoer = $lotInvoer[$line] ?? null;
            if ($invoer !== null && !empty($invoer['bevestigd'])) {
                // Expliciet bevestigd dat deze scan terecht geen lot heeft
                // (bv. een beschadigd label) -- toch boeken, niet opnieuw vragen.
                $lotNotitie = '(bevestigd: geen lotnummer op deze scan)';
            } elseif ($invoer !== null && (!empty($invoer['lot']) || !empty($invoer['vervaldatum']))) {
                // Handmatig ingevoerd lot/vervaldatum (vervaldatum al in
                // SQL-vorm 'Y-m-d', zie toonLotOntbrekendPaneel()).
                $lot = !empty($invoer['lot']) ? trim((string) $invoer['lot']) : null;
                $expirySql = !empty($invoer['vervaldatum']) ? (string) $invoer['vervaldatum'] : null;
                $lotNotitie = '(lot/vervaldatum handmatig ingevoerd na ontbrekende scangegevens)';
            } else {
                // Eerst proberen op te lossen met een lot dat al ELDERS in
                // deze indiening voor hetzelfde EAN is meegescand (zie
                // $lotPerEanInIndiening hierboven) -- gaat voor op de
                // voorraad-check hieronder (even ondubbelzinnig, en
                // directer: dit komt van dezelfde fysieke scanactie).
                $kandidatenInIndiening = $lotPerEanInIndiening[$artikel['ean']] ?? [];
                // Daarna, als voorraad-resolutie voor dit transactietype
                // zinvol is: staat er nu precies één lot van dit product
                // op de effectieve locatie, dan is dat ondubbelzinnig het
                // juiste (geen gok, er is geen alternatief).
                // Eén keer per product+locatie per indiening (v1.1.12,
                // performance): voorraadLot() rekent de hele voorraad door.
                $lotenHier = $gebruiktVoorraadResolutie
                    ? ($lotenCache[$artikel['ean'] . '|' . $effectieveLocatie] ??= lotenOpVoorraadVoorEanLocatie($artikel['ean'], $effectieveLocatie)) : [];
                // v1.1.38, lot via de doos: een los stuk (1 per scan) heeft
                // zelf nooit een lot. Ontvangst: zonder lot boeken, niet
                // vragen. Afboeken uit voorraad: eerst de voorraad zonder lot
                // op deze locatie (de oudste, van vóór de doos-lotten), pas
                // daarna een doos-lot. Telling/hertelling: zie hieronder.
                $losStukViaDoos = (int) $artikel['hoeveelheid'] === 1 && lotViaDoos((string) $artikel['ean']);
                $zonderLotPartij = null;
                if ($losStukViaDoos && $altijdOplossen) {
                    $sleutel = $artikel['ean'] . '|' . $effectieveLocatie;
                    $zonderLotRest[$sleutel] ??= voorraadZonderLotVoorEanLocatie((string) $artikel['ean'], $effectieveLocatie);
                    foreach ($zonderLotRest[$sleutel] as $k => $partij) {
                        if ($partij['aantal'] <= 0) continue;
                        $zonderLotRest[$sleutel][$k]['aantal']--;
                        $zonderLotPartij = $partij;
                        break;
                    }
                }
                // v1.1.39, lot via de doos bij telling/hertelling: het losse
                // stuk wordt nooit om een lot gevraagd. De getelde stuks
                // vullen eerst de voorraad zonder lot op deze locatie, dan
                // de doos-lotten (oudste vervaldatum eerst), tot hun aantal
                // in het systeem; wat daarboven komt telt als zonder lot.
                // Zo geeft een telling die klopt geen verschillen per lot.
                $telPartij = null;
                if ($losStukViaDoos && $gebruiktVoorraadResolutie && !$altijdOplossen) {
                    $sleutel = $artikel['ean'] . '|' . $effectieveLocatie;
                    if (!isset($telPool[$sleutel])) {
                        $doosLotten = $lotenHier;
                        usort($doosLotten, fn($a, $b) => ($a['vervaldatum_sql'] === null) <=> ($b['vervaldatum_sql'] === null) ?: strcmp((string) $a['vervaldatum_sql'], (string) $b['vervaldatum_sql']));
                        $telPool[$sleutel] = [];
                        foreach (voorraadZonderLotVoorEanLocatie((string) $artikel['ean'], $effectieveLocatie) as $p) {
                            $telPool[$sleutel][] = ['lot' => null, 'vervaldatum_sql' => $p['vervaldatum_sql'], 'aantal' => (int) $p['aantal']];
                        }
                        foreach ($doosLotten as $l) {
                            $telPool[$sleutel][] = ['lot' => (string) $l['lot'], 'vervaldatum_sql' => $l['vervaldatum_sql'], 'aantal' => (int) $l['aantal']];
                        }
                    }
                    $telPartij = ['lot' => null, 'vervaldatum_sql' => null];
                    foreach ($telPool[$sleutel] as $k => $partij) {
                        if ($partij['aantal'] <= 0) continue;
                        $telPool[$sleutel][$k]['aantal']--;
                        $telPartij = $partij;
                        break;
                    }
                }
                if ($losStukViaDoos && !$gebruiktVoorraadResolutie && !$altijdOplossen) {
                    $lotNotitie = '(lot via de doos: los stuk zonder lot ontvangen)';
                } elseif ($telPartij !== null) {
                    $lot = $telPartij['lot'];
                    $expirySql = $telPartij['vervaldatum_sql'];
                    $lotNotitie = $lot === null
                        ? '(lot via de doos: los stuk geteld als voorraad zonder lot)'
                        : '(lot via de doos: los stuk geteld bij doos-lot ' . $lot . ')';
                } elseif ($zonderLotPartij !== null) {
                    $expirySql = $zonderLotPartij['vervaldatum_sql'];
                    $lotNotitie = '(lot via de doos: los stuk afgeboekt van de voorraad zonder lot op deze locatie)';
                } elseif (count($kandidatenInIndiening) === 1) {
                    // (string) cast is nodig: een puur numeriek lotnummer
                    // (bv. "2026050903") wordt door PHP automatisch als
                    // INTEGER array-sleutel opgeslagen -- zonder deze cast
                    // geeft array_key_first() hier een int terug, wat
                    // verderop een TypeError gaf op insertTransactieRegel()'s
                    // ?string $lot-parameter (gevonden via een test tegen
                    // een echte database).
                    $lot = (string) array_key_first($kandidatenInIndiening);
                    $expirySql = $kandidatenInIndiening[$lot];
                    $lotNotitie = '(lot automatisch overgenomen van een andere regel in deze indiening)';
                } elseif (count($lotenHier) === 1) {
                    $lot = $lotenHier[0]['lot'];
                    $expirySql = $lotenHier[0]['vervaldatum_sql'];
                    $lotNotitie = '(lot automatisch afgeleid: enige partij van dit product op voorraad op deze locatie)';
                } elseif (count($lotenHier) > 1 && !lotAltijdVerplicht($artikel['ean']) && ($fefoKeuze = fefoKiesLot($lotenHier)) !== null) {
                    // Meerdere lotten op voorraad -- geen onontkoombare
                    // vraag meer nodig als er een vervaldatum-gebaseerd
                    // "meest voor de hand liggende" lot is: FEFO
                    // (first-expiry-first-out, de gangbare, verwachte
                    // voorraadrotatie) kiest het eerst-vervallende lot. Dit
                    // is een bewuste snelheid-voor-precisie-afweging --
                    // het boekt een ECHT lotnummer (geen gok naar "geen
                    // lot"), maar wel zonder bevestiging. Alleen lotten
                    // MET een vervaldatum komen in aanmerking: zonder een
                    // enkele vervaldatum in de kandidatenlijst is er geen
                    // FEFO-signaal en blijft het, terecht, een echte vraag
                    // (zie de else hieronder).
                    $lot = $fefoKeuze['lot'];
                    $expirySql = $fefoKeuze['vervaldatum_sql'];
                    $lotNotitie = '(lot automatisch gekozen via FEFO: eerst-vervallende van ' . count($lotenHier) . ' lotten op voorraad op deze locatie)';
                } elseif ($altijdOplossen && count($lotenHier) > 1 && !lotAltijdVerplicht($artikel['ean'])) {
                    // Geen vervaldatums om op te sorteren: het lot met de meeste stuks.
                    $grootste = $lotenHier;
                    usort($grootste, fn($a, $b) => $b['aantal'] <=> $a['aantal']);
                    $lot = $grootste[0]['lot'];
                    $expirySql = $grootste[0]['vervaldatum_sql'];
                    $lotNotitie = '(geen lot gescand: lot automatisch gekozen, grootste partij van ' . count($lotenHier) . ' lotten op deze locatie)';
                } elseif ($altijdOplossen && !lotAltijdVerplicht($artikel['ean'])) {
                    $lotNotitie = '(geen lot gescand en geen lot op voorraad op deze locatie: zonder lot geboekt)';
                } else {
                    $lotProblemen[] = [
                        'line' => $line, 'ean' => $artikel['ean'], 'naam' => $artikel['naam'],
                        'lotenOpVoorraad' => array_map(fn($l) => [
                            'lot' => $l['lot'], 'vervaldatum' => $l['vervaldatum'],
                            'vervaldatum_sql' => $l['vervaldatum_sql'], 'aantal' => $l['aantal'],
                        ], $lotenHier),
                    ];
                    continue;
                }
            }
        }

        $resolved[] = $item + ['lot' => $lot, 'expirySql' => $expirySql, 'lotNotitie' => $lotNotitie];
    }

    if (!empty($lotProblemen)) {
        return ['resolved' => [], 'lotProblemen' => $lotProblemen];
    }
    return ['resolved' => $resolved, 'lotProblemen' => []];
}

/**
 * Verwerkt een blok GS1-scans (meerdere regels, één per gescand
 * artikel -- zelfde patroon als het oude Google Forms-textveld) voor
 * Ontvangst of Verbruik. Poort van onFormSubmit_Transactielog().
 *
 * @param string $transactieType 'Ontvangst' of 'Verbruik'
 * @param string $locatie
 * @param string $gs1RawBlock meerdere GS1-regels, gescheiden door newlines
 * @param array $extra ['specialist'=>?, 'procedureType'=>?, 'opmerking'=>?, 'gebruikerNaam'=>?, 'omschrijvingen'=>?]
 * @return array{verwerkt:int, overgeslagen:int, fouten:array}|array{success:false, onbekend:true, onbekendeRegels:array, verwerkt:0}|array{success:false, lotOntbrekend:true, lotProblemen:array, verwerkt:0}
 */
function verwerkScan(string $transactieType, string $locatie, string $gs1RawBlock, array $extra = []): array {
    $tijdstempel = date('Y-m-d H:i:s');
    $batchId = nieuweBatchId();
    $opmerking = $extra['opmerking'] ?? '';
    $specialist = $transactieType === 'Verbruik' ? ($extra['specialist'] ?? null) : null;
    $procedureType = $transactieType === 'Verbruik' ? ($extra['procedureType'] ?? null) : null;
    $gebruikerNaam = $extra['gebruikerNaam'] ?? null;
    $omschrijvingen = $extra['omschrijvingen'] ?? [];
    // "Dit product heeft geen lotnummer/
    // vervaldatum" -- vinkje per ruwe regel bij het omschrijven van een
    // onbekende scan, zie maakArtikelenVoorOnbekendeRegels() hieronder.
    $lotloos = $extra['lotloos'] ?? [];
    // Handmatige oplossing voor een regel die bij een eerdere indiening
    // van dezelfde scan als "lot ontbrekend" werd geblokkeerd (zie de
    // lot-resolutie hieronder) -- map ruwe regel -> ['bevestigd' => true]
    // (toch zonder lot boeken) of ['lot' => ?, 'vervaldatum' => ? (SQL
    // 'Y-m-d' of null)] (handmatig ingevoerd). Zie
    // toonLotOntbrekendPaneel() in assets/js/app.js.
    $lotInvoer = $extra['lotInvoer'] ?? [];

    // PICC-regel : de ingelogde
    // gebruiker die dit formulier indient is NIET per se degene die de
    // procedure heeft uitgevoerd -- dat is losstaand het 'specialist'-veld
    // hierboven (wie de procedure heeft gedaan). Een Laborant mag alleen
    // als uitvoerder gekozen worden bij een procedure_type dat daarvoor is
    // aangevinkt (procedure_typen.laborant_toegestaan, in de praktijk nu
    // PICC-lijn); bij elke andere procedure moet de uitvoerder een
    // Specialist zijn. Dit wordt hier server-side afgedwongen (niet alleen
    // client-side, zie renderScanVerbruikForm()) omdat dit direct om
    // klinische verantwoordelijkheid gaat. Bij een overtreding wordt de
    // hele indiening geweigerd (geen enkele regel verwerkt), vóór er ook
    // maar één GS1-regel wordt geparsed. Als de procedure- of
    // uitvoerdersnaam niet herkend wordt (geen match in procedure_typen
    // resp. users), wordt niet geblokkeerd -- dat is geen bevoegd
    // ontworpen restrictie maar een onbekende invoer, en zou anders
    // legitieme scans onterecht kunnen blokkeren.
    if ($transactieType === 'Verbruik' && $specialist !== null && $specialist !== '' && $procedureType !== null && $procedureType !== '') {
        $procStmt = db()->prepare('SELECT laborant_toegestaan FROM procedure_typen WHERE naam = :naam');
        $procStmt->execute([':naam' => $procedureType]);
        $procedure = $procStmt->fetch();

        if ($procedure && !$procedure['laborant_toegestaan']) {
            $performerStmt = db()->prepare("SELECT rol FROM users WHERE naam = :naam AND rol IN ('specialist', 'laborant')");
            $performerStmt->execute([':naam' => $specialist]);
            $performer = $performerStmt->fetch();

            if ($performer && $performer['rol'] === 'laborant') {
                return ['success' => false, 'error' => 'Deze procedure mag alleen door een specialist worden uitgevoerd, niet door een laborant'];
            }
        }
    }

    // Licentiecontrole ("Licentiemodel: geen naam-
    // registratie zonder licentie"): materiaalverbruik mag niet op naam
    // van een specialist/laborant geboekt worden als dat account geen
    // geldige licentie heeft -- anders blijft die persoon onzichtbaar in
    // de verbruiksrapportage, wat het juist onaantrekkelijk maakt om
    // alsnog een licentie aan te schaffen. users.licentie_geblokkeerd is
    // een cache-kolom, bijgewerkt bij elke login/periodieke hercontrole
    // (zie includes/license.php::controleerLicentieGebruiker()) -- hier
    // wordt bewust niet opnieuw live geverifieerd, dat hoort puur bij
    // authenticatie zelf. Ook hier geldt (net als bij de PICC-regel
    // hierboven): een onherkende naam blokkeert niet, dat is geen
    // bevoegdheidsbeslissing maar onbekende invoer.
    if ($transactieType === 'Verbruik' && $specialist !== null && $specialist !== '') {
        $licStmt = db()->prepare("SELECT licentie_geblokkeerd FROM users WHERE naam = :naam AND rol IN ('specialist', 'laborant')");
        $licStmt->execute([':naam' => $specialist]);
        $licRij = $licStmt->fetch();
        if ($licRij && (int) $licRij['licentie_geblokkeerd'] === 1) {
            return ['success' => false, 'error' => "Voor '" . $specialist . "' ontbreekt een geldige licentie -- koppel eerst een activatiecode aan dit account voordat er materiaalverbruik op naam geboekt kan worden."];
        }
    }

    $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
    $split = splitsBekendOnbekend($lines);

    // Magazijn beheerd door Logistiek (migratie 048): een Automatisch-
    // product dat jullie niet zelf in bestelling hebben, werd hier vroeger
    // geweigerd. Sinds v1.1.10 mag het wel (het team bestelt soms extra, en
    // die bestelling staat niet altijd in Stocuro): het wordt geboekt als
    // extra voorraad in het magazijn, met een melding. De magazijnvoorraad
    // van zulke producten telt elders niet mee (magazijnOnbeperkt()), dus
    // dit zit niets in de weg.
    $meldingen = [];
    if ($transactieType === 'Ontvangst' && locatieSlotVoorNaam($locatie) === 'berging' && logistiekBeheertMagazijn()) {
        $onderweg = openOrderResterendPerEan();
        $extra = [];
        foreach ($split['bekend'] as $item) {
            $ean = (string) $item['artikel']['ean'];
            if (magazijnOnbeperkt($ean) && ($onderweg[$ean] ?? 0) <= 0) $extra[$ean] = $item['artikel']['naam'];
        }
        if ($extra) {
            $meldingen[] = 'Geboekt als extra voorraad in ' . $locatie . ': ' . implode(', ', $extra)
                . '. Normaal beheert Logistiek dit product daar; er stond geen bestelling van jullie voor open.';
        }
    }

    // Blokkerend : pas boeken als elke
    // onbekende regel een omschrijving heeft. Anders niets verwerken en
    // teruggeven welke regels dat nog missen.
    $ontbrekend = ontbrekendeOmschrijvingen($split['onbekend'], $omschrijvingen);
    if (!empty($ontbrekend)) {
        return ['success' => false, 'onbekend' => true, 'onbekendeRegels' => $ontbrekend, 'verwerkt' => 0];
    }

    // Elke onbekende regel heeft nu een
    // omschrijving -- maak er meteen een echt artikel van (zie
    // maakArtikelenVoorOnbekendeRegels() hierboven) zodat het in DEZE
    // indiening al meeboekt, i.p.v. pas na een latere handmatige
    // "aanmaken"-stap. $split['onbekend'] zelf blijft ongewijzigd (voor
    // loggeOnbekendeScans() verderop, zodat het product zichtbaar blijft
    // in "Onbekende Producten" om af te ronden).
    $aangemaakt = maakArtikelenVoorOnbekendeRegels($split['onbekend'], $omschrijvingen, $gebruikerNaam, $lotloos);
    $split['bekend'] = array_merge($split['bekend'], $aangemaakt['nieuwBekend']);

    // "Slimme ruimte" bij Verbruik Scannen -- pre-pass die elk item zijn
    // 'effectieveLocatie' meegeeft vóór de lot-resolutie hieronder (die is
    // namelijk per locatie, zie losLottenOp()). Sommige producten horen
    // niet thuis in de gescande ruimte zelf -- bijv. een uniek, eenmalig
    // besteld artikel dat rechtstreeks in Berging of op een kar staat, in
    // plaats van in de kamer waar het gebruikt wordt. Als dit artikel GEEN
    // voorraad heeft in de gescande ruimte, maar wél in PRECIES ÉÉN andere
    // ruimte, wordt het verbruik daar automatisch uit afgeschreven --
    // ondubbelzinnig, dus veilig om automatisch te doen. Staat het in nul
    // of in meerdere andere ruimtes, dan blijft het gewoon de gescande
    // ruimte: bij nul is er sowieso iets mis (nergens voorraad) en bij
    // meerdere zou gokken een verkeerde ruimte kunnen leegboeken.
    // v1.1.29: een Automatisch-product (gewoon verbruiksmateriaal) wordt
    // nooit van een andere kamer of kar afgeboekt, alleen van het Magazijn:
    // daar ligt het op voorraad (ook als Logistiek het beheert en Stocuro die
    // voorraad niet telt). Gemeld: Illumena Neo was in de Container gebruikt
    // maar werd van de OK Kar afgeboekt. Een gescand lot/serienummer van een
    // Handmatig- of Eenmalig-product (implantaten, bijv. op de EVAR Kar)
    // wordt wel gevolgd naar de plek waar het ligt.
    $magazijnNaam = locatieNaamVoorSlot('berging');
    if ($magazijnNaam !== null && !in_array($magazijnNaam, actieveLocatieNamen(), true)) $magazijnNaam = null;
    $omgeleid = [];
    $itemsMetLocatie = [];
    foreach ($split['bekend'] as $item) {
        $artikel = $item['artikel'];
        $effectieveLocatie = $locatie;
        $besteltype = verbruikBesteltype((string) $artikel['ean']);
        $automatisch = str_contains($besteltype, 'Automatisch');
        // v1.1.21: eerst op lot. Een gescand lot (bij implantaten vaak een
        // serienummer) dat hier niet ligt maar op precies één andere plek
        // wél, komt van die plek -- ook als het product verder op meer
        // plekken ligt (bijv. een patiëntgebonden trunk in het Magazijn
        // terwijl er een ander lot op de EVAR Kar staat, verbruikt in de
        // Container). Anders de bestaande regel hieronder, per product.
        $scanLot = trim((string) ($item['parsed']['lot'] ?? ''));
        if ($transactieType === 'Verbruik' && $scanLot !== '' && huidigeVoorraadVoorLot($artikel['ean'], $locatie, $scanLot) <= 0) {
            $lotElders = array_keys(array_filter(huidigeVoorraadPerLocatie($artikel['ean'], $scanLot), fn($n, $loc) => $n > 0 && $loc !== $locatie, ARRAY_FILTER_USE_BOTH));
            if (count($lotElders) === 1 && (!$automatisch || $lotElders[0] === $magazijnNaam)) {
                $effectieveLocatie = $lotElders[0];
                $omgeleid[] = ['ean' => $artikel['ean'], 'naam' => $artikel['naam'], 'van' => $locatie, 'naar' => $effectieveLocatie];
                $itemsMetLocatie[] = $item + ['effectieveLocatie' => $effectieveLocatie];
                continue;
            }
        }
        if ($transactieType === 'Verbruik') {
            $perLocatie = huidigeVoorraadPerLocatie($artikel['ean']);
            $huidigHier = scanLocatieVoorraad($artikel['ean'], $locatie, $perLocatie);
            if ($huidigHier <= 0 && $automatisch) {
                // Alleen het Magazijn: als daar eigen voorraad ligt of als
                // Logistiek het beheert. Anders blijft het de gescande plek.
                if ($magazijnNaam !== null && $magazijnNaam !== $locatie
                    && (($perLocatie[$magazijnNaam] ?? 0) > 0 || magazijnOnbeperkt((string) $artikel['ean'], $besteltype))) {
                    $effectieveLocatie = $magazijnNaam;
                    $omgeleid[] = ['ean' => $artikel['ean'], 'naam' => $artikel['naam'], 'van' => $locatie, 'naar' => $effectieveLocatie];
                }
            } elseif ($huidigHier <= 0) {
                $andereMetVoorraad = [];
                foreach ($perLocatie as $loc => $aantal) {
                    if ($loc !== $locatie && $aantal > 0) $andereMetVoorraad[] = $loc;
                }
                if (count($andereMetVoorraad) === 1) {
                    $effectieveLocatie = $andereMetVoorraad[0];
                    $omgeleid[] = ['ean' => $artikel['ean'], 'naam' => $artikel['naam'], 'van' => $locatie, 'naar' => $effectieveLocatie];
                }
            }
        }
        $itemsMetLocatie[] = $item + ['effectieveLocatie' => $effectieveLocatie];
    }

    // Lot-resolutie, VOORDAT er iets geboekt wordt -- gedeelde logica, zie
    // losLottenOp() hierboven. Alleen bij Verbruik is er al bestaande
    // voorraad om op te varen (lotenOpVoorraadVoorEanLocatie()/FEFO); bij
    // Ontvangst VOEG je net toe, dus blijft een onopgeloste regel daar
    // altijd een echte vraag.
    $uitVoorraad = in_array($transactieType, ['Verbruik', 'Vervallen'], true); // v1.1.12: ook Vervallen afboeken
    $lotUitkomst = losLottenOp($itemsMetLocatie, $uitVoorraad, $lotInvoer, $uitVoorraad);
    if (!empty($lotUitkomst['lotProblemen'])) {
        return ['success' => false, 'lotOntbrekend' => true, 'lotProblemen' => $lotUitkomst['lotProblemen'], 'verwerkt' => 0];
    }
    $resolved = $lotUitkomst['resolved'];

    // v1.1.21: waarschuwing bij een lot dat al verbruikt is en nergens meer
    // op voorraad ligt -- bij stents/implantaten vrijwel altijd dezelfde
    // stent die twee keer gescand is. Niets boeken; de gebruiker kiest
    // "toch boeken" ($extra['bevestigAlVerbruikt']) of laat de scan weg.
    if ($transactieType === 'Verbruik' && empty($extra['bevestigAlVerbruikt'])) {
        $alVerbruikt = alVerbruikteLotten($resolved);
        if ($alVerbruikt) return ['success' => false, 'alVerbruikt' => true, 'alVerbruiktRegels' => $alVerbruikt, 'verwerkt' => 0];
    }

    // v1.1.39: ontvangst automatisch verdelen (zie includes/ontvangst_verdelen.php).
    // Zonder verdeling: niets boeken, het voorstel teruggeven. Met een
    // (eventueel aangepaste) verdeling: controleren en per product de
    // delen klaarzetten. Handmatige locatie: eerst melden welke producten
    // hier geen plek hebben maar elders wel.
    $verdelen = $transactieType === 'Ontvangst' && !empty($extra['verdelen']);
    $delenPerItem = [];
    if ($transactieType === 'Ontvangst') {
        $perEan = [];
        foreach ($resolved as $item) {
            $e = (string) $item['artikel']['ean'];
            $perEan[$e] ??= ['naam' => (string) $item['artikel']['naam'], 'aantal' => 0];
            $perEan[$e]['aantal'] += (int) $item['artikel']['hoeveelheid'];
        }
        if ($verdelen) {
            if (empty($extra['verdeling'])) {
                return ['success' => false, 'verdeelVoorstel' => true, 'voorstel' => ontvangstVerdeelVoorstel($perEan), 'verwerkt' => 0];
            }
            $controle = ontvangstVerdelingControleren($perEan, (array) $extra['verdeling']);
            if (isset($controle['fout'])) {
                return ['success' => false, 'verdeelVoorstel' => true, 'voorstel' => ontvangstVerdeelVoorstel($perEan), 'verdeelFout' => $controle['fout'], 'verwerkt' => 0];
            }
            // Per product: de vroegst vervallende scans naar de eerste
            // bestemming (de tekorten), de rest verder in de rij.
            $volgorde = array_keys($resolved);
            usort($volgorde, fn($a, $b) => strcmp((string) $resolved[$a]['artikel']['ean'], (string) $resolved[$b]['artikel']['ean'])
                ?: (($resolved[$a]['expirySql'] === null) <=> ($resolved[$b]['expirySql'] === null))
                ?: strcmp((string) $resolved[$a]['expirySql'], (string) $resolved[$b]['expirySql']) ?: $a <=> $b);
            $rij = $controle['ok'];
            foreach ($volgorde as $idx) {
                $e = (string) $resolved[$idx]['artikel']['ean'];
                $nog = (int) $resolved[$idx]['artikel']['hoeveelheid'];
                while ($nog > 0 && $rij[$e]) {
                    $n = min($nog, $rij[$e][0][1]);
                    $delenPerItem[$idx][] = [$rij[$e][0][0], $n];
                    $nog -= $n;
                    $rij[$e][0][1] -= $n;
                    if ($rij[$e][0][1] === 0) array_shift($rij[$e]);
                }
            }
        } elseif (!empty($extra['controleerPlek']) && empty($extra['bevestigGeenPlek']) && ($geenPlek = ontvangstGeenPlekHier($perEan, $locatie))) {
            return ['success' => false, 'geenPlekHier' => true, 'geenPlekRegels' => $geenPlek, 'locatie' => $locatie, 'verwerkt' => 0];
        }
    }

    // v1.1.25: het magazijn is overloop. Bij een Ontvangst op een andere
    // locatie wordt per product eerst die locatie tot haar max gevuld; wat
    // er niet meer bij past, wordt meteen in het magazijn geboekt. Niet
    // voor producten zonder max op deze locatie, patiëntgebonden producten
    // (Eenmalig) en producten die Logistiek in het magazijn beheert.
    $overloopNaar = null;
    $ruimte = [];
    $overloop = [];
    $wegleg = []; // v1.1.26: [transactielog_id, ean, naam, locatie, aantal, overloop] per ontvangstboeking
    if ($transactieType === 'Ontvangst' && !$verdelen) {
        $magazijn = locatieNaamVoorSlot('berging');
        if ($magazijn !== null && $magazijn !== $locatie && in_array($magazijn, actieveLocatieNamen(), true)) {
            $overloopNaar = $magazijn;
            $artikelInfo = artikelenMap();
            foreach (voorraadStatus() as $r) {
                $e = (string) $r['ean'];
                if ($r['locatie'] !== $locatie || (int) $r['max'] <= 0) continue;
                $bt = (string) ($artikelInfo[$e]['besteltype'] ?? '');
                if ($bt === 'Eenmalig' || magazijnOnbeperkt($e, $bt)) continue;
                $ruimte[$e] = max(0, (int) $r['max'] - (int) $r['huidig']);
            }
        }
    }

    $verwerkt = 0;
    $verwerkteItems = []; // $item + transactielog_id per regel
    foreach ($resolved as $idx => $item) {
        $artikel = $item['artikel'];
        $line = $item['line'];
        $effectieveLocatie = $item['effectieveLocatie'];

        // Opmerking krijgt een korte, doorzoekbare aantekening mee zodat
        // dit ook achteraf in Recente Transacties navolgbaar blijft, niet
        // alleen in de eenmalige melding die de gebruiker nu te zien
        // krijgt (zie renderScanVerbruikForm() in assets/js/app.js).
        $notities = [];
        if ($effectieveLocatie !== $locatie) {
            $notities[] = "(automatisch afgeschreven uit $effectieveLocatie i.p.v. $locatie -- daar lag dit product" . ($item['parsed']['lot'] ?? '' ? ' (dit lot)' : '') . " niet)";
        }
        if ($item['lotNotitie'] !== null) {
            $notities[] = $item['lotNotitie'];
        }
        $regelOpmerking = empty($notities) ? $opmerking : trim($opmerking !== '' ? ($opmerking . ' ' . implode(' ', $notities)) : implode(' ', $notities));

        // v1.1.39: automatisch verdeeld -- elk deel meteen op zijn bestemming.
        if ($verdelen) {
            $transactielogId = null;
            foreach ($delenPerItem[$idx] ?? [] as [$naar, $n]) {
                $id = insertTransactieRegel(
                    $tijdstempel, $artikel['ean'], $item['lot'], $item['expirySql'], $naar,
                    $transactieType, $n, $artikel['prijs'], $specialist, $procedureType, trim($regelOpmerking . ' (ontvangst automatisch verdeeld)'), $line, $artikel['naam'], $gebruikerNaam, $batchId
                );
                updateOrdersWithFIFO($artikel['ean'], $n, $id);
                $wegleg[] = [$id, (string) $artikel['ean'], $artikel['naam'], $naar, $n, false];
                $transactielogId ??= $id;
            }
            $verwerkteItems[] = $item + ['transactielog_id' => $transactielogId];
            $verwerkt++;
            continue;
        }

        // $artikel['hoeveelheid']: 1 bij een los stuk-EAN,
        // of eenheden_per_doos bij een herkende doos-EAN -- zie
        // lookupArtikelen(). Eén gescande barcode kan dus meerdere stuks
        // tegelijk boeken.
        // Overloop (zie hierboven): hoeveel hier, hoeveel naar het magazijn.
        $eanStr = (string) $artikel['ean'];
        $naarMagazijn = 0;
        if ($overloopNaar !== null && $effectieveLocatie === $locatie && isset($ruimte[$eanStr])) {
            $hier = min($ruimte[$eanStr], (int) $artikel['hoeveelheid']);
            $ruimte[$eanStr] -= $hier;
            $naarMagazijn = (int) $artikel['hoeveelheid'] - $hier;
        }
        $hierAantal = (int) $artikel['hoeveelheid'] - $naarMagazijn;
        $transactielogId = null;
        if ($hierAantal > 0) {
            $transactielogId = insertTransactieRegel(
                $tijdstempel, $artikel['ean'], $item['lot'], $item['expirySql'], $effectieveLocatie,
                $transactieType, $hierAantal, $artikel['prijs'], $specialist, $procedureType, $regelOpmerking, $line, $artikel['naam'], $gebruikerNaam, $batchId
            );
            if ($transactieType === 'Ontvangst') {
                updateOrdersWithFIFO($artikel['ean'], $hierAantal, $transactielogId);
                $wegleg[] = [$transactielogId, $eanStr, $artikel['naam'], $effectieveLocatie, $hierAantal, false];
            }
        }
        if ($naarMagazijn > 0) {
            $overloopOpmerking = trim($regelOpmerking . " (overloop: $locatie zat op maximum)");
            $magazijnId = insertTransactieRegel(
                $tijdstempel, $artikel['ean'], $item['lot'], $item['expirySql'], $overloopNaar,
                $transactieType, $naarMagazijn, $artikel['prijs'], $specialist, $procedureType, $overloopOpmerking, $line, $artikel['naam'], $gebruikerNaam, $batchId
            );
            updateOrdersWithFIFO($artikel['ean'], $naarMagazijn, $magazijnId);
            $wegleg[] = [$magazijnId, $eanStr, $artikel['naam'], $overloopNaar, $naarMagazijn, true];
            $transactielogId ??= $magazijnId;
            // De kast waar Stocuro het in het magazijn heeft geboekt.
            $kastSt = db()->prepare('SELECT k.naam FROM transactielog t LEFT JOIN kasten k ON k.id = t.kast_id WHERE t.id = ?');
            $kastSt->execute([$magazijnId]);
            $overloop[$eanStr] ??= ['ean' => $eanStr, 'naam' => $artikel['naam'], 'aantal' => 0, 'kast' => (string) ($kastSt->fetchColumn() ?: '')];
            $overloop[$eanStr]['aantal'] += $naarMagazijn;
        }
        $verwerkteItems[] = $item + ['transactielog_id' => $transactielogId];

        if ($transactieType === 'Ontvangst') {
            // al gekoppeld aan de bestellingen hierboven, per boeking
        } elseif ($transactieType === 'Verbruik' || $transactieType === 'Vervallen') {
            // Zie voorkomNegatieveVoorraad() hierboven --
            // de scan is hierboven al onvoorwaardelijk geboekt, dit
            // corrigeert alleen de resulterende voorraad als die door
            // deze boeking onder 0 zou zijn gezakt.
            voorkomNegatieveVoorraad($artikel['ean'], $effectieveLocatie, $item['lot'], $item['expirySql'], $artikel['naam'], $artikel['prijs'], $gebruikerNaam);
        }

        $verwerkt++;
    }

    loggeOnbekendeScans($split['onbekend'], $omschrijvingen, $locatie !== '' ? $locatie : null, $transactieType, $gebruikerNaam);

    // v1.1.26: wegleglijst -- per product, locatie en kast hoeveel er heen
    // moet (de kast is die van de boeking zelf). De frontend toont dit als
    // gekleurde lijst; overloop naar het magazijn valt extra op.
    $wegleggen = [];
    if ($wegleg) {
        $ids = implode(',', array_map(fn($w) => (int) $w[0], $wegleg));
        $kasten = db()->query("SELECT t.id, k.naam FROM transactielog t LEFT JOIN kasten k ON k.id = t.kast_id WHERE t.id IN ($ids)")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($wegleg as [$id, $e, $naam, $loc, $aantal, $isOverloop]) {
            $kast = (string) ($kasten[$id] ?? '');
            $sleutel = "$e|$loc|$kast";
            $wegleggen[$sleutel] ??= ['ean' => $e, 'naam' => $naam, 'locatie' => $loc, 'kast' => $kast, 'aantal' => 0, 'overloop' => $isOverloop, 'verdeeld' => $verdelen];
            $wegleggen[$sleutel]['aantal'] += $aantal;
        }
    }

    // Alleen bij Verbruik (niet bij
    // Ontvangst of Vervallen) matchen tegen openstaande eenmalige-
    // bestelling-items -- zie koppelScanAanEenmaligeBestellingItems()
    // hierboven. $verwerkteItems (i.p.v. $split['bekend'])
    // draagt per regel het bijbehorende transactielog_id mee.
    if ($transactieType === 'Verbruik') {
        koppelScanAanEenmaligeBestellingItems($verwerkteItems, 'verbruikt', $gebruikerNaam);
    }

    return [
        // 'overgeslagen'/'fouten' tellen alleen nog regels
        // die ook na maakArtikelenVoorOnbekendeRegels() niet verwerkt
        // konden worden (in de praktijk vrijwel altijd 0) -- alle overige
        // onbekende regels zijn hierboven al meegeboekt als nieuw
        // aangemaakt artikel.
        'success' => true, 'verwerkt' => $verwerkt, 'overgeslagen' => count($aangemaakt['nogOnbekend']),
        'fouten' => array_column($aangemaakt['nogOnbekend'], 'line'),
        // Welke regels (indien van toepassing) automatisch
        // naar een andere ruimte zijn omgeleid -- de frontend toont dit
        // als een informatieve melding na het indienen.
        'omgeleid' => $omgeleid,
        // Informatieve meldingen, bijv. extra voorraad in een door Logistiek beheerd magazijn (v1.1.10).
        'meldingen' => $meldingen,
        'overloop' => array_values($overloop),
        'wegleggen' => array_values($wegleggen),
    ];
}

// =====================================================================
// RECENTE TRANSACTIES: overzicht + bewerken/verwijderen (scherm "Recent
// Transactions"). Alleen bedoeld om snel een vergissing recht te zetten
// (bijv. 20 regels per abuis vanuit de verkeerde locatie gescand) -- niet
// als algemene manier om de historie te herschrijven. Daarom hard
// begrensd tot de laatste TRANSACTIELOG_BEWERKBAAR_DAGEN dagen, zowel in
// de lijst zelf als (nogmaals, server-side) bij elke bewerk/verwijder-
// aanroep. Elke wijziging wordt vóór het doorvoeren gelogd in
// transactielog_wijzigingen, als audit-tabel i.p.v. een "verwijderd_op"-
// vlag op transactielog zelf -- zo blijft de oorspronkelijke rij intact
// en is elke wijziging los terug te vinden.
// =====================================================================
const TRANSACTIELOG_BEWERKBAAR_DAGEN = 7;

/**
 * Zelfde ruwe rijen als voorheen getRecenteTransacties(), maar gegroepeerd
 * per scanactie (batch_id, of -- voor oudere rijen zonder batch_id -- de
 * rij zelf) i.p.v. platte, losse regels: een foutieve
 * actie (bijv. 20 gescande barcodes in één Verbruik-indiening, of een
 * Verplaatsing met een uit- én in-boeking) moet in het scherm als één
 * geheel getoond en gecorrigeerd kunnen worden, niet regel voor regel.
 *
 * Elke groep krijgt, naast de samenvattende velden, een 'regels'-array
 * (alle onderliggende transactielog-rijen, alleen-lezen -- voor het
 * "bekijk regels"-uitklapper op het scherm) en een 'type' dat voor een
 * Verplaatsing altijd 'Verplaatsing' is (i.p.v. het per-rij onderscheid
 * 'Verplaatsing in'/'Verplaatsing uit', dat voor de samenvatting niet
 * relevant is -- de rij-specifieke waarde blijft wel gewoon aanwezig in
 * elk element van 'regels').
 */
function getRecenteTransactiesGegroepeerd(): array {
    $stmt = db()->prepare(
        'SELECT id, tijdstempel, batch_id, ean, productnaam, lot, vervaldatum, locatie, transactietype,
                hoeveelheid, specialist, procedure_type, opmerking, bewerkt_op, bewerkt_door, aangemaakt_door
         FROM transactielog
         WHERE tijdstempel >= (NOW() - INTERVAL :dagen DAY)
         ORDER BY tijdstempel DESC, id DESC
         LIMIT 1000'
    );
    $stmt->bindValue(':dagen', TRANSACTIELOG_BEWERKBAAR_DAGEN, PDO::PARAM_INT);
    $stmt->execute();
    $rijen = $stmt->fetchAll();

    $groepen = [];
    $volgorde = [];

    foreach ($rijen as $rij) {
        $key = $rij['batch_id'] !== null ? $rij['batch_id'] : ('row-' . $rij['id']);

        if (!isset($groepen[$key])) {
            $groepen[$key] = [
                'batch_id' => $key,
                'tijdstempel' => $rij['tijdstempel'],
                'type' => $rij['transactietype'],
                'specialist' => $rij['specialist'],
                'procedure_type' => $rij['procedure_type'],
                'opmerking' => $rij['opmerking'],
                'aangemaakt_door' => $rij['aangemaakt_door'] !== null ? actueleNaam('specialist', (string) $rij['aangemaakt_door']) : null,
                'bewerkt_op' => null,
                'bewerkt_door' => null,
                'locaties' => [],
                'van_locatie' => null,
                'naar_locatie' => null,
                'regels' => [],
                'bewerkbaar' => isTransactieBewerkbaar($rij),
            ];
            $volgorde[] = $key;
        }

        if ($rij['bewerkt_op'] !== null
            && ($groepen[$key]['bewerkt_op'] === null || $rij['bewerkt_op'] > $groepen[$key]['bewerkt_op'])) {
            $groepen[$key]['bewerkt_op'] = $rij['bewerkt_op'];
            $groepen[$key]['bewerkt_door'] = $rij['bewerkt_door'];
        }

        // (locatie-hernoemen cascade-bug):
        // actueleNaam() vertaalt de op transactiemoment opgeslagen naam
        // naar de huidige naam, puur voor weergave -- dit is geen
        // aggregatie/GROUP BY zoals in includes/voorraad.php, dus hier is
        // alleen relabelen nodig, geen merge.
        $locatie = actueleNaam('locatie', $rij['locatie']);
        if ($rij['transactietype'] === 'Verplaatsing uit') {
            $groepen[$key]['type'] = 'Verplaatsing';
            $groepen[$key]['van_locatie'] = $locatie;
        } elseif ($rij['transactietype'] === 'Verplaatsing in') {
            $groepen[$key]['type'] = 'Verplaatsing';
            $groepen[$key]['naar_locatie'] = $locatie;
        } elseif (!in_array($locatie, $groepen[$key]['locaties'], true)) {
            $groepen[$key]['locaties'][] = $locatie;
        }

        $groepen[$key]['regels'][] = [
            'id' => $rij['id'], 'ean' => $rij['ean'], 'productnaam' => $rij['productnaam'],
            'lot' => $rij['lot'], 'vervaldatum' => $rij['vervaldatum'], 'hoeveelheid' => $rij['hoeveelheid'],
            'transactietype' => $rij['transactietype'], 'locatie' => $locatie,
        ];
    }

    return array_map(function (string $key) use ($groepen): array {
        $g = $groepen[$key];
        $g['aantal_regels'] = count($g['regels']);
        $g['locatie'] = $g['locaties'][0] ?? null;
        unset($g['locaties']);
        return $g;
    }, $volgorde);
}

/**
 * Transactiehistorie groeperen per scanmoment: zelfde groepeer-aanpak
 * als getRecenteTransactiesGegroepeerd() hierboven (batch_id, of
 * 'row-<id>' voor oudere data zonder batch_id), maar dan geschikt voor de
 * "Transactiehistorie"-tabel op de productdetailpagina -- die is altijd
 * al voor ÉÉN ean, dus geen productnaam/bewerkbaar-vlag nodig (bewerken
 * gebeurt daar toch niet, alleen bekijken). $limit telt RUWE regels (zoals
 * voorheen), dus na groeperen kunnen er minder dan $limit rijen
 * overblijven als er scans met meerdere lots tussen zaten.
 */
function getTransactieHistorieVoorEanGeclusterd(string $ean, int $limit = 20): array {
    $stmt = db()->prepare(
        'SELECT id, tijdstempel, batch_id, lot, vervaldatum, locatie, transactietype,
                hoeveelheid, specialist, procedure_type, opmerking, aangemaakt_door
         FROM transactielog
         WHERE ean = :ean
         ORDER BY tijdstempel DESC, id DESC
         LIMIT ' . max(1, $limit)
    );
    $stmt->execute([':ean' => $ean]);
    $rijen = $stmt->fetchAll();

    $groepen = [];
    $volgorde = [];

    foreach ($rijen as $rij) {
        $key = $rij['batch_id'] !== null ? $rij['batch_id'] : ('row-' . $rij['id']);

        if (!isset($groepen[$key])) {
            $groepen[$key] = [
                'timestamp' => $rij['tijdstempel'],
                'type' => $rij['transactietype'],
                'specialist' => $rij['specialist'],
                'opmerking' => $rij['opmerking'],
                'gescandDoor' => $rij['aangemaakt_door'] !== null ? actueleNaam('specialist', (string) $rij['aangemaakt_door']) : null,
                'locaties' => [],
                'van_locatie' => null,
                'naar_locatie' => null,
                'regels' => [],
            ];
            $volgorde[] = $key;
        }

        // (locatie-hernoemen cascade-bug):
        // zie zelfde toelichting bij getRecenteTransactiesGegroepeerd()
        // hierboven -- pure weergave-relabeling, geen aggregatie hier.
        $locatie = actueleNaam('locatie', $rij['locatie']);
        if ($rij['transactietype'] === 'Verplaatsing uit') {
            $groepen[$key]['type'] = 'Verplaatsing';
            $groepen[$key]['van_locatie'] = $locatie;
        } elseif ($rij['transactietype'] === 'Verplaatsing in') {
            $groepen[$key]['type'] = 'Verplaatsing';
            $groepen[$key]['naar_locatie'] = $locatie;
        } elseif (!in_array($locatie, $groepen[$key]['locaties'], true)) {
            $groepen[$key]['locaties'][] = $locatie;
        }

        $groepen[$key]['regels'][] = [
            'lot' => $rij['lot'], 'vervaldatum' => $rij['vervaldatum'], 'hoeveelheid' => (int) $rij['hoeveelheid'],
            'transactietype' => $rij['transactietype'], 'locatie' => $locatie,
        ];
    }

    return array_map(function (string $key) use ($groepen): array {
        $g = $groepen[$key];
        $g['aantalRegels'] = count($g['regels']);
        $g['hoeveelheid'] = $g['aantalRegels'] === 1 ? $g['regels'][0]['hoeveelheid'] : null;
        $g['locatie'] = $g['type'] === 'Verplaatsing'
            ? (($g['van_locatie'] ?? '-') . ' → ' . ($g['naar_locatie'] ?? '-'))
            : ($g['locaties'][0] ?? null);
        unset($g['locaties'], $g['van_locatie'], $g['naar_locatie']);
        return $g;
    }, $volgorde);
}

function isTransactieBewerkbaar(array $regel): bool {
    return strtotime((string) $regel['tijdstempel']) >= strtotime('-' . TRANSACTIELOG_BEWERKBAAR_DAGEN . ' days');
}

function logTransactieWijziging(int $transactielogId, string $actie, string $gebruikerNaam, array $oud, ?array $nieuw): void {
    db()->prepare(
        'INSERT INTO transactielog_wijzigingen (transactielog_id, actie, gebruiker_naam, oude_waarden, nieuwe_waarden)
         VALUES (:id, :actie, :naam, :oud, :nieuw)'
    )->execute([
        ':id' => $transactielogId,
        ':actie' => $actie,
        ':naam' => $gebruikerNaam,
        ':oud' => json_encode($oud, JSON_UNESCAPED_UNICODE),
        ':nieuw' => $nieuw !== null ? json_encode($nieuw, JSON_UNESCAPED_UNICODE) : null,
    ]);
}

function vindTransactieRegel(int $id): array {
    $stmt = db()->prepare('SELECT * FROM transactielog WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $regel = $stmt->fetch();
    if (!$regel) throw new RuntimeException('Transactie niet gevonden');
    return $regel;
}

/**
 * $updates: ['hoeveelheid'=>?, 'locatie'=>?, 'specialist'=>?,
 * 'procedure_type'=>?, 'opmerking'=>?] -- ontbrekende sleutels laten het
 * bestaande veld ongewijzigd. ean/lot/vervaldatum/transactietype zijn
 * bewust NIET bewerkbaar: bij een verkeerd gescand product/type is
 * verwijderen + opnieuw scannen betrouwbaarder dan "omzetten".
 */
function bewerkTransactieRegel(int $id, array $updates, string $gebruikerNaam): array {
    $regel = vindTransactieRegel($id);
    if (!isTransactieBewerkbaar($regel)) {
        throw new RuntimeException('Deze transactie is ouder dan ' . TRANSACTIELOG_BEWERKBAAR_DAGEN . ' dagen en kan niet meer bewerkt worden');
    }

    $hoeveelheid = isset($updates['hoeveelheid']) && $updates['hoeveelheid'] !== ''
        ? max(1, (int) $updates['hoeveelheid']) : (int) $regel['hoeveelheid'];
    $locatie = isset($updates['locatie']) && $updates['locatie'] !== '' ? (string) $updates['locatie'] : $regel['locatie'];
    $specialist = array_key_exists('specialist', $updates) ? ($updates['specialist'] !== '' ? $updates['specialist'] : null) : $regel['specialist'];
    $procedureType = array_key_exists('procedure_type', $updates) ? ($updates['procedure_type'] !== '' ? $updates['procedure_type'] : null) : $regel['procedure_type'];
    $opmerking = array_key_exists('opmerking', $updates) ? ($updates['opmerking'] !== '' ? $updates['opmerking'] : null) : $regel['opmerking'];

    // Andere locatie: ook een kast op die locatie (V2 stap 1c). Een
    // scankeuze als "Noodbak" is een kast van een locatie (stap 1d).
    $kastId = $regel['kast_id'] ?? null;
    $alias = plekScanAlias($locatie);
    if ($alias !== null) {
        $locatie = $alias['locatie'];
        $kastId = $alias['kastId'];
    } elseif ($locatie !== $regel['locatie']) {
        $kastId = plekKastenVoorBoeking((string) $regel['ean'], $locatie, $regel['lot'], $regel['vervaldatum'], (string) $regel['transactietype'], $hoeveelheid)[0][0];
    }

    db()->prepare(
        'UPDATE transactielog
         SET hoeveelheid = :hoeveelheid, locatie = :locatie, kast_id = :kast, specialist = :specialist,
             procedure_type = :procedure, opmerking = :opmerking, bewerkt_op = NOW(), bewerkt_door = :bewerker
         WHERE id = :id'
    )->execute([
        ':hoeveelheid' => $hoeveelheid, ':locatie' => $locatie, ':kast' => $kastId, ':specialist' => $specialist,
        ':procedure' => $procedureType, ':opmerking' => $opmerking, ':bewerker' => $gebruikerNaam, ':id' => $id,
    ]);

    $nieuw = array_merge($regel, [
        'hoeveelheid' => $hoeveelheid, 'locatie' => $locatie, 'specialist' => $specialist,
        'procedure_type' => $procedureType, 'opmerking' => $opmerking,
    ]);
    logTransactieWijziging($id, 'bewerkt', $gebruikerNaam, $regel, $nieuw);

    // Ontvangst: een ander aantal ook op de orders doorvoeren -- minder ->
    // terugdraaien, meer -> het extra deel FIFO afboeken (zie orders.php).
    if ($regel['transactietype'] === 'Ontvangst') {
        $verschil = $hoeveelheid - (int) $regel['hoeveelheid'];
        if ($verschil < 0) draaiOntvangstTerug($regel, -$verschil);
        elseif ($verschil > 0) updateOrdersWithFIFO((string) $regel['ean'], $verschil, $id);
    }

    return ['success' => true];
}

/**
 * ("Recent Transactions... dit moet wel
 * de juiste effecten uitvoeren in bijvoorbeeld de voorraden. Gaat dit wel
 * goed?" -> "ja graag, alles moet wel kloppen natuurlijk"): draait de
 * koppeling van koppelScanAanEenmaligeBestellingItems() terug zodra de
 * transactielog-regel die de koppeling maakte, hier verwijderd wordt.
 *
 * De voorraad zelf herstelt altijd vanzelf correct (die wordt live
 * herberekend uit transactielog, zie includes/voorraad.php) -- dit gaat
 * specifiek over het item op de eenmalige bestelling, dat anders ten
 * onrechte op 'verbruikt'/'retour' zou blijven staan terwijl de
 * onderliggende transactie niet meer bestaat. Zet het item terug naar
 * 'ontvangen' (weer openstaand), en zet de bestelling zelf terug naar
 * 'Ontvangen' als die ondertussen automatisch was afgerond
 * (herbereekenEenmaligeBestellingStatusNaScan() hierboven) op basis van
 * precies dit item.
 *
 * Ean/lot/transactietype van de transactie zijn bewust niet bewerkbaar
 * (zie docblock bewerkTransactieRegel() hierboven), dus alleen VERWIJDEREN
 * kan deze koppeling ooit ongeldig maken -- bewerken (hoeveelheid/locatie/
 * specialist/opmerking) raakt de koppeling nooit, daar hoeft dus niets
 * voor te gebeuren.
 */
function ontkoppelEenmaligeBestellingItem(int $transactielogId, string $gebruikerNaam): void {
    $stmt = db()->prepare(
        'SELECT id, eenmalige_bestelling_id FROM eenmalige_bestelling_items WHERE transactielog_id = :id'
    );
    $stmt->execute([':id' => $transactielogId]);
    $item = $stmt->fetch();
    if (!$item) return;

    db()->prepare(
        "UPDATE eenmalige_bestelling_items
         SET status = 'ontvangen', transactielog_id = NULL, afgehandeld_op = NULL, afgehandeld_door = NULL
         WHERE id = :id"
    )->execute([':id' => (int) $item['id']]);

    // Alleen terugzetten als de bestelling nog op de automatisch gezette
    // eindstatus staat -- een intussen handmatig aangepaste bestelling
    // (volledige edit, zie includes/eenmalige_bestellingen.php) wordt hier
    // niet overschreven, dat zou een andere, bewuste keuze van de
    // gebruiker teniet kunnen doen.
    db()->prepare(
        "UPDATE eenmalige_bestellingen SET status = 'Ontvangen'
         WHERE id = :id AND status IN ('Gebruikt', 'Retourneren', 'Op voorraad')"
    )->execute([':id' => (int) $item['eenmalige_bestelling_id']]);
}

function verwijderTransactieRegel(int $id, string $gebruikerNaam): array {
    $regel = vindTransactieRegel($id);
    if (!isTransactieBewerkbaar($regel)) {
        throw new RuntimeException('Deze transactie is ouder dan ' . TRANSACTIELOG_BEWERKBAAR_DAGEN . ' dagen en kan niet meer verwijderd worden');
    }

    logTransactieWijziging($id, 'verwijderd', $gebruikerNaam, $regel, null);
    ontkoppelEenmaligeBestellingItem($id, $gebruikerNaam);
    // Ontvangst: de afboeking op de order(s) terugdraaien, zodat een order
    // niet op "Volledig ontvangen" blijft staan zonder bijbehorende scan.
    if ($regel['transactietype'] === 'Ontvangst') {
        draaiOntvangstTerug($regel, (int) $regel['hoeveelheid']);
    }
    db()->prepare('DELETE FROM transactielog WHERE id = :id')->execute([':id' => $id]);

    return ['success' => true];
}

/**
 * Alle rijen die tot dezelfde scanactie behoren, oplopend op id (dus in
 * de volgorde waarin ze oorspronkelijk zijn ingevoegd -- voor een
 * Verplaatsing dus per gescand artikel steeds eerst de uit-, dan de
 * In-regel). $batchKey is ofwel een echte batch_id, ofwel
 * 'row-<id>' voor een rij van vóór die migratie (zie
 * getRecenteTransactiesGegroepeerd()) -- in dat laatste geval bestaat de
 * "batch" uit precies die ene rij.
 */
function vindTransactieRegelsVoorBatch(string $batchKey): array {
    if (str_starts_with($batchKey, 'row-')) {
        $stmt = db()->prepare('SELECT * FROM transactielog WHERE id = :id');
        $stmt->execute([':id' => (int) substr($batchKey, 4)]);
    } else {
        $stmt = db()->prepare('SELECT * FROM transactielog WHERE batch_id = :batch_id ORDER BY id ASC');
        $stmt->execute([':batch_id' => $batchKey]);
    }
    return $stmt->fetchAll();
}

/**
 * Bewerkt in één keer alle regels van één scanactie: bijv. een hele
 * Verbruik-indiening met 14 gescande barcodes had
 * de verkeerde locatie, en die moet in één actie recht te zetten zijn,
 * niet 14 keer los.
 *
 * $updates heeft dezelfde vorm als bewerkTransactieRegel(), met twee
 * uitzonderingen specifiek voor een Verplaatsing-batch (die altijd twee
 * kanten heeft, elk met een eigen transactietype): 'van_locatie' wordt
 * toegepast op elke 'Verplaatsing uit'-regel, 'naar_locatie' op elke
 * 'Verplaatsing in'-regel. Voor elk ander batchtype geldt gewoon
 * 'locatie', identiek voor alle regels.
 *
 * Eén DB-transactie: bewerkTransactieRegel() controleert en logt elke
 * regel individueel (zodat transactielog_wijzigingen zijn bestaande,
 * rijke per-regel audit trail behoudt), maar de hele batch wordt hier
 * als één geheel toegepast -- of alle regels worden bijgewerkt, of geen
 * enkele (bijv. als een regel inmiddels buiten het bewerkbare venster
 * valt).
 */
function bewerkTransactieBatch(string $batchKey, array $updates, string $gebruikerNaam): array {
    $regels = vindTransactieRegelsVoorBatch($batchKey);
    if (!$regels) throw new RuntimeException('Transactie niet gevonden');

    foreach ($regels as $regel) {
        if (!isTransactieBewerkbaar($regel)) {
            throw new RuntimeException('Deze transactie is ouder dan ' . TRANSACTIELOG_BEWERKBAAR_DAGEN . ' dagen en kan niet meer bewerkt worden');
        }
    }

    db()->beginTransaction();
    try {
        foreach ($regels as $regel) {
            $regelUpdates = $updates;
            if ($regel['transactietype'] === 'Verplaatsing uit' && array_key_exists('van_locatie', $updates)) {
                $regelUpdates['locatie'] = $updates['van_locatie'];
            } elseif ($regel['transactietype'] === 'Verplaatsing in' && array_key_exists('naar_locatie', $updates)) {
                $regelUpdates['locatie'] = $updates['naar_locatie'];
            }
            unset($regelUpdates['van_locatie'], $regelUpdates['naar_locatie']);
            bewerkTransactieRegel((int) $regel['id'], $regelUpdates, $gebruikerNaam);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }

    return ['success' => true, 'aantal' => count($regels)];
}

/**
 * Verwijdert in één keer alle regels van één scanactie -- de "hele actie
 * ongedaan maken" die nodig is voor bijv. een foutieve Verplaatsing
 * (uit- én in-boeking samen terugdraaien) of Verbruik-scan (alle
 * gescande producten in die ene indiening samen). Zelfde
 * alles-of-niets-transactie als bewerkTransactieBatch().
 */
function verwijderTransactieBatch(string $batchKey, string $gebruikerNaam): array {
    $regels = vindTransactieRegelsVoorBatch($batchKey);
    if (!$regels) throw new RuntimeException('Transactie niet gevonden');

    foreach ($regels as $regel) {
        if (!isTransactieBewerkbaar($regel)) {
            throw new RuntimeException('Deze transactie is ouder dan ' . TRANSACTIELOG_BEWERKBAAR_DAGEN . ' dagen en kan niet meer verwijderd worden');
        }
    }

    db()->beginTransaction();
    try {
        foreach ($regels as $regel) {
            verwijderTransactieRegel((int) $regel['id'], $gebruikerNaam);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }

    return ['success' => true, 'aantal' => count($regels)];
}

/**
 * Verplaatsing tussen twee locaties: twee transactieregels per gescand
 * artikel (uit + in). Poort van handleVerplaatsing().
 */
/**
 * Kastkeuze bij verplaatsen (v1.1.11). $kastOpties:
 *   'van_kast'  => niet gezet = Stocuro kiest (waar het lot ligt); '' = zonder kast; anders een kastnaam
 *   'naar_kast' => niet gezet = Stocuro kiest (de vaste plek); '' = nog geen kast; anders een kastnaam
 *   'plek_mee'  => true: de plek verhuist mee (zie verplaatsingPlekMee())
 * Kasten worden hier niet aangemaakt: alleen bestaande kasten van die locatie.
 * @return array{0:int|false|null, 1:int|false|null, 2:?string} [vanKastId, naarKastId, fout]
 */
function verplaatsingKastIds(string $vanLocatie, string $naarLocatie, array $kastOpties): array {
    $los = function (string $locatie, string $veld) use ($kastOpties) {
        if (!array_key_exists($veld, $kastOpties) || $kastOpties[$veld] === null || $kastOpties[$veld] === false) return [false, null];
        $naam = trim((string) $kastOpties[$veld]);
        if ($naam === '') return [null, null];
        $id = plekBestaandeKastId($locatie, $naam);
        return $id === null ? [false, "Kast \"$naam\" bestaat niet in $locatie."] : [$id, null];
    };
    [$van, $f1] = $los($vanLocatie, 'van_kast');
    [$naar, $f2] = $los($naarLocatie, 'naar_kast');
    $fout = $f1 ?? $f2;
    if ($fout === null && $vanLocatie === $naarLocatie && ($naar === false || $van === $naar)) {
        $fout = 'Van en naar zijn hetzelfde: kies bij Naar een andere kast.';
    }
    return [$van, $naar, $fout];
}

function verplaatsing(string $gs1RawBlock, string $vanLocatie, string $naarLocatie, string $reden, string $opmerking, ?string $gebruikerNaam = null, array $omschrijvingen = [], array $lotInvoer = [], array $kastOpties = []): array {
    $tijdstempel = date('Y-m-d H:i:s');
    $batchId = nieuweBatchId();
    $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
    [$vanKastId, $naarKastId, $kastFout] = verplaatsingKastIds($vanLocatie, $naarLocatie, $kastOpties);
    if ($kastFout !== null) return ['success' => false, 'error' => $kastFout, 'verwerkt' => 0];
    $split = splitsBekendOnbekend($lines);

    $ontbrekend = ontbrekendeOmschrijvingen($split['onbekend'], $omschrijvingen);
    if (!empty($ontbrekend)) {
        return ['success' => false, 'onbekend' => true, 'onbekendeRegels' => $ontbrekend, 'verwerkt' => 0];
    }

    // Zie toelichting in verwerkScan() hierboven.
    $aangemaakt = maakArtikelenVoorOnbekendeRegels($split['onbekend'], $omschrijvingen, $gebruikerNaam);
    $split['bekend'] = array_merge($split['bekend'], $aangemaakt['nieuwBekend']);

    // Lot-resolutie (gedeeld, zie losLottenOp() hierboven) -- de
    // 'van'-locatie is hier altijd vast (geen "slimme ruimte" nodig, de
    // gebruiker kiest beide locaties al expliciet in het formulier), en
    // er is al bestaande voorraad op die locatie om op te varen
    // (lotenOpVoorraadVoorEanLocatie()/FEFO), vandaar de 'true' hieronder.
    //
    // Magazijn beheerd door Logistiek (migratie 048): voor een Automatisch-
    // product dat NIET (meer) in onze eigen magazijnvoorraad zit (die
    // ontstaat alleen door een eigen extra bestelling), is er niets om
    // "uit" te boeken -- alleen de "in" op de bestemming, met lot/
    // vervaldatum uit de scan (net als bij Ontvangst, dus zonder FEFO op
    // de van-locatie). Ligt er nog eigen extra-besteld materiaal in het
    // magazijn, dan gaat dat eerst op via de gewone route.
    $gewoon = [];
    $onbeperkt = [];
    $eigenMagazijnVoorraad = [];
    foreach ($split['bekend'] as $item) {
        $ean = (string) $item['artikel']['ean'];
        if (magazijnOnbeperktOp($ean, $vanLocatie)) {
            $eigenMagazijnVoorraad[$ean] ??= (huidigeVoorraadPerLocatie($ean)[$vanLocatie] ?? 0);
            if ($eigenMagazijnVoorraad[$ean] >= $item['artikel']['hoeveelheid']) {
                $eigenMagazijnVoorraad[$ean] -= $item['artikel']['hoeveelheid'];
                $gewoon[] = $item + ['effectieveLocatie' => $vanLocatie];
            } else {
                $onbeperkt[] = $item + ['effectieveLocatie' => $naarLocatie];
            }
        } else {
            $gewoon[] = $item + ['effectieveLocatie' => $vanLocatie];
        }
    }
    $lotUitkomst = losLottenOp($gewoon, true, $lotInvoer, true);
    $lotOnbeperkt = losLottenOp($onbeperkt, false, $lotInvoer);
    $lotProblemen = array_merge($lotUitkomst['lotProblemen'], $lotOnbeperkt['lotProblemen']);
    if (!empty($lotProblemen)) {
        return ['success' => false, 'lotOntbrekend' => true, 'lotProblemen' => $lotProblemen, 'verwerkt' => 0];
    }
    $alleItems = array_merge(
        array_map(fn($i) => $i + ['magazijnOnbeperkt' => false], $lotUitkomst['resolved']),
        array_map(fn($i) => $i + ['magazijnOnbeperkt' => true], $lotOnbeperkt['resolved'])
    );

    // Gekozen van-kast (v1.1.11): ligt elk lot daar ook echt? Alles of niets.
    if ($vanKastId !== false) {
        $nodig = [];
        foreach ($alleItems as $item) {
            if ($item['magazijnOnbeperkt']) continue;
            $k = $item['artikel']['ean'] . '|' . $item['lot'] . '|' . $item['expirySql'];
            $nodig[$k] = ($nodig[$k] ?? ['item' => $item, 'n' => 0]);
            $nodig[$k]['n'] += (int) $item['artikel']['hoeveelheid'];
        }
        $fouten = [];
        foreach ($nodig as $r) {
            $it = $r['item'];
            $ligt = plekVoorraadPerKast($it['artikel']['ean'], $vanLocatie, true, $it['lot'], $it['expirySql'])[$vanKastId ?? 0] ?? 0;
            if ($ligt < $r['n']) $fouten[] = $it['artikel']['naam'] . ($it['lot'] ? ' (lot ' . $it['lot'] . ')' : '') . ": $ligt in die kast, {$r['n']} gescand";
        }
        if ($fouten) return ['success' => false, 'error' => 'Niets geboekt, dit ligt niet (genoeg) in de gekozen van-kast: ' . implode('; ', $fouten), 'verwerkt' => 0];
    }
    // Voor "plek verhuist mee": voorraad per kast vóór de boeking.
    $plekMee = !empty($kastOpties['plek_mee']) && $naarKastId !== false;
    $voorPerKast = [];
    if ($plekMee) foreach ($alleItems as $item) $voorPerKast[$item['artikel']['ean']] ??= plekVoorraadPerKast($item['artikel']['ean'], $vanLocatie);
    $kastLabel = function (int|false|null $id) {
        if ($id === false) return '';
        if ($id === null) return ' (zonder kast)';
        $st = db()->prepare('SELECT naam FROM kasten WHERE id = ?'); $st->execute([$id]);
        return ' – ' . $st->fetchColumn();
    };
    $naarLabel = $naarLocatie . $kastLabel($naarKastId);
    $vanLabel = $vanLocatie . $kastLabel($vanKastId);

    $verwerkt = 0;
    foreach ($alleItems as $item) {
        $artikel = $item['artikel'];
        $line = $item['line'];

        $extraNotitie = $item['lotNotitie'] !== null ? ' ' . $item['lotNotitie'] : '';
        $opmerkingUit = "Verplaatst naar $naarLabel - $reden. $opmerking" . $extraNotitie;
        $opmerkingIn = "Verplaatst van $vanLabel - $reden. $opmerking" . $extraNotitie
            . ($item['magazijnOnbeperkt'] ? ' (magazijn beheerd door Logistiek)' : '');

        if ($item['magazijnOnbeperkt']) {
            insertTransactieRegel($tijdstempel, $artikel['ean'], $item['lot'], $item['expirySql'], $naarLocatie, 'Verplaatsing in', $artikel['hoeveelheid'], $artikel['prijs'], null, null, $opmerkingIn, $line, $artikel['naam'], $gebruikerNaam, $batchId, $naarKastId);
            $verwerkt++;
            continue;
        }

        // $artikel['hoeveelheid']: dekt zowel een hele,
        // ongeopende doos die in één keer verplaatst wordt (scan de
        // doos-EAN, hoeveelheid = eenheden_per_doos) als losse, al
        // uitgepakte stuks die één voor één gescand worden (elke regel
        // hoeveelheid 1) -- zie lookupArtikelen().
        insertTransactieRegel($tijdstempel, $artikel['ean'], $item['lot'], $item['expirySql'], $vanLocatie, 'Verplaatsing uit', $artikel['hoeveelheid'], $artikel['prijs'], null, null, $opmerkingUit, $line, $artikel['naam'], $gebruikerNaam, $batchId, $vanKastId);
        insertTransactieRegel($tijdstempel, $artikel['ean'], $item['lot'], $item['expirySql'], $naarLocatie, 'Verplaatsing in', $artikel['hoeveelheid'], $artikel['prijs'], null, null, $opmerkingIn, $line, $artikel['naam'], $gebruikerNaam, $batchId, $naarKastId);
        // Zie voorkomNegatieveVoorraad() -- alleen de 'uit'-
        // kant (vanLocatie) kan door deze boeking negatief worden, de
        // 'in'-kant (naarLocatie) krijgt er juist voorraad bij.
        voorkomNegatieveVoorraad($artikel['ean'], $vanLocatie, $item['lot'], $item['expirySql'], $artikel['naam'], $artikel['prijs'], $gebruikerNaam);

        $verwerkt++;
    }

    loggeOnbekendeScans($split['onbekend'], $omschrijvingen, $vanLocatie, 'Verplaatsing', $gebruikerNaam);

    $verhuisd = [];
    if ($plekMee) {
        foreach ($voorPerKast as $ean => $voor) {
            $r = verplaatsingPlekMee((string) $ean, $vanLocatie, $naarLocatie, $naarKastId, $voor, $vanKastId, $gebruikerNaam);
            if ($r !== null) $verhuisd[] = $r;
        }
    }

    return ['success' => true, 'verwerkt' => $verwerkt, 'fouten' => array_column($aangemaakt['nogOnbekend'], 'line'), 'plekVerhuisd' => $verhuisd];
}

/**
 * "Plek verhuist mee" bij verplaatsen (v1.1.11), bijvoorbeeld als de
 * Container wordt opgeheven of materiaal naar de andere kant van de kamer
 * gaat:
 *   - de gekozen kast (of "nog geen kast") wordt de vaste plek van het
 *     product op de naar-locatie (de plek wordt aangemaakt als die er nog
 *     niet was);
 *   - elke kast waar het product uit kwam en die nu leeg is, gaat op in de
 *     nieuwe plek: min/max gaan mee, de oude plek vervalt. Een kast waar nog
 *     iets ligt, blijft staan. Noodvoorraad (Noodset) verhuist alleen mee als
 *     die kast zelf als van-kast gekozen is; het Magazijn (beheerd door
 *     logistiek) nooit.
 * Geeft een korte omschrijving terug voor het resultaatscherm, of null.
 */
function verplaatsingPlekMee(string $ean, string $vanLocatie, string $naarLocatie, ?int $naarKastId, array $voorPerKast, int|false|null $vanKastId, ?string $door): ?array {
    $sNaar = plekSleutel($naarLocatie);
    $sVan = plekSleutel($vanLocatie);
    if ($sNaar === null || $sVan === null) return null;
    $pdo = db();
    $na = plekVoorraadPerKast($ean, $vanLocatie);
    plekCache(true); // vergeten (geeft zelf niets terug), dan vers lezen
    $plekken = plekCache()[$ean][$sVan]['kasten'] ?? [];
    $doelRij = function () use ($pdo, $ean, $sNaar, $naarKastId) {
        $st = $pdo->prepare('SELECT id, min_aantal, max_aantal FROM product_plek WHERE ean = ? AND locatie_sleutel = ? AND kast_id <=> ?');
        $st->execute([$ean, $sNaar, $naarKastId]);
        return $st->fetch() ?: null;
    };
    if ($doelRij() === null) {
        $pdo->prepare('INSERT INTO product_plek (ean, locatie_sleutel, kast_id, is_vast, min_aantal, max_aantal) VALUES (?, ?, ?, 0, 0, 0)')
            ->execute([$ean, $sNaar, $naarKastId]);
    }
    $opgegaan = [];
    if ($sVan !== 'berging') {
        foreach ($plekken as $k) {
            $id = $k['kastId'];
            if ($sVan === $sNaar && $id === $naarKastId) continue;
            $kwamEruit = ($voorPerKast[$id ?? 0] ?? 0) > ($na[$id ?? 0] ?? 0);
            if (!$kwamEruit || ($na[$id ?? 0] ?? 0) > 0) continue;
            if ($k['nood'] && $vanKastId !== $id) continue;
            $doel = $doelRij();
            $pdo->prepare('UPDATE product_plek SET min_aantal = ?, max_aantal = ? WHERE id = ?')
                ->execute([(int) $doel['min_aantal'] + $k['min'], (int) $doel['max_aantal'] + $k['max'], $doel['id']]);
            $pdo->prepare('DELETE FROM product_plek WHERE ean = ? AND locatie_sleutel = ? AND kast_id <=> ?')->execute([$ean, $sVan, $id]);
            $opgegaan[] = $k['kast'] !== '' ? $k['kast'] : 'zonder kast';
        }
    }
    plekMaakVast($ean, $sNaar, $naarKastId);
    // Lag de oude vaste plek op de van-locatie in een kast die is opgegaan, dan wordt een overgebleven kast daar vast.
    if ($sVan !== $sNaar) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM product_plek WHERE ean = ? AND locatie_sleutel = ? AND is_vast = 1');
        $st->execute([$ean, $sVan]);
        if (!(int) $st->fetchColumn()) {
            $pdo->prepare('UPDATE product_plek SET is_vast = 1 WHERE ean = ? AND locatie_sleutel = ? ORDER BY max_aantal DESC LIMIT 1')->execute([$ean, $sVan]);
        }
    }
    plekCache(true);
    $kastNaam = 'nog geen kast';
    if ($naarKastId !== null) { $st = $pdo->prepare('SELECT naam FROM kasten WHERE id = ?'); $st->execute([$naarKastId]); $kastNaam = (string) $st->fetchColumn(); }
    $doel = $doelRij();
    $tekst = "Plek verhuisd naar $naarLocatie – $kastNaam (min/max {$doel['min_aantal']}/{$doel['max_aantal']})"
        . ($opgegaan ? '; vervallen: ' . $vanLocatie . ' – ' . implode(', ', $opgegaan) : '');
    if ($door !== null) logAudit($door, 'plek_verhuisd', 'artikel', $ean, $tekst);
    $naam = $pdo->prepare('SELECT productnaam FROM artikelen WHERE ean = ?'); $naam->execute([$ean]);
    return ['ean' => $ean, 'naam' => (string) $naam->fetchColumn(), 'tekst' => $tekst];
}

/**
 * Retournering: één transactieregel per gescand artikel. Poort van
 * handleRetournering().
 *
 * "slimme ruimte"-omleiding, zelfde
 * Gedachte als bij Verbruik Scannen maar dan specifiek
 * gericht op de ALGEMENE voorraad (Berging) in plaats van "precies één
 * andere ruimte": staat het gescande product niet in de gekozen
 * 'van'-locatie, maar wel in Berging, dan wordt de retour daar
 * automatisch vandaan geboekt. Dat is het meest voorkomende geval --
 * retourmateriaal van bijv. een eenmalige bestelling ligt vaak al in
 * Berging (zie de echte Ontvangst-boeking daarvandaan),
 * niet in de kliniekruimte die hier toevallig geselecteerd is.
 */
function retournering(string $gs1RawBlock, string $vanLocatie, string $redenRetour, string $opmerking, ?string $gebruikerNaam = null, array $omschrijvingen = [], array $lotInvoer = [], ?array $alleenBestellingIds = null): array {
    $tijdstempel = date('Y-m-d H:i:s');
    $batchId = nieuweBatchId();
    $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
    $split = splitsBekendOnbekend($lines);

    $ontbrekend = ontbrekendeOmschrijvingen($split['onbekend'], $omschrijvingen);
    if (!empty($ontbrekend)) {
        return ['success' => false, 'onbekend' => true, 'onbekendeRegels' => $ontbrekend, 'verwerkt' => 0];
    }

    // Zie toelichting in verwerkScan() hierboven.
    $aangemaakt = maakArtikelenVoorOnbekendeRegels($split['onbekend'], $omschrijvingen, $gebruikerNaam);
    $split['bekend'] = array_merge($split['bekend'], $aangemaakt['nieuwBekend']);

    // "Omleiden naar Berging"-pre-pass (zet 'effectieveLocatie' per item)
    // -- moet vóór de lot-resolutie hieronder gebeuren, want die is per
    // locatie (zie losLottenOp()/verwerkScan()'s "slimme ruimte" voor
    // dezelfde volgorde-reden).
    $bergingNaam = locatieNaamVoorSlot('berging');
    $omgeleid = [];
    $itemsMetLocatie = [];
    foreach ($split['bekend'] as $item) {
        $artikel = $item['artikel'];
        $effectieveLocatie = $vanLocatie;
        if ($bergingNaam !== null && $bergingNaam !== $vanLocatie) {
            $perLocatie = huidigeVoorraadPerLocatie($artikel['ean']);
            $huidigHier = scanLocatieVoorraad($artikel['ean'], $vanLocatie, $perLocatie);
            if ($huidigHier <= 0 && ($perLocatie[$bergingNaam] ?? 0) > 0) {
                $effectieveLocatie = $bergingNaam;
                $omgeleid[] = ['ean' => $artikel['ean'], 'naam' => $artikel['naam'], 'van' => $vanLocatie, 'naar' => $effectieveLocatie];
            }
        }
        $itemsMetLocatie[] = $item + ['effectieveLocatie' => $effectieveLocatie];
    }

    // Lot-resolutie (gedeeld, zie losLottenOp() hierboven) -- er is al
    // bestaande voorraad op de effectieve locatie om op te varen.
    $lotUitkomst = losLottenOp($itemsMetLocatie, true, $lotInvoer, true);
    if (!empty($lotUitkomst['lotProblemen'])) {
        return ['success' => false, 'lotOntbrekend' => true, 'lotProblemen' => $lotUitkomst['lotProblemen'], 'verwerkt' => 0];
    }

    $verwerkt = 0;
    $verwerkteItems = []; // $item + transactielog_id per regel
    foreach ($lotUitkomst['resolved'] as $item) {
        $artikel = $item['artikel'];
        $line = $item['line'];
        $effectieveLocatie = $item['effectieveLocatie'];

        $regelOpmerking = "Retour - $redenRetour. $opmerking";
        if ($effectieveLocatie !== $vanLocatie) {
            $regelOpmerking = trim($regelOpmerking . " (automatisch geretourneerd vanuit $effectieveLocatie i.p.v. $vanLocatie -- daar geen voorraad van dit product)");
        }
        if ($item['lotNotitie'] !== null) {
            $regelOpmerking = trim($regelOpmerking . ' ' . $item['lotNotitie']);
        }

        $transactielogId = insertTransactieRegel(
            $tijdstempel, $artikel['ean'], $item['lot'], $item['expirySql'], $effectieveLocatie,
            'Retournering', $artikel['hoeveelheid'], $artikel['prijs'], null, null, $regelOpmerking, $line, $artikel['naam'], $gebruikerNaam, $batchId
        );
        $verwerkteItems[] = $item + ['transactielog_id' => $transactielogId];
        // Zie voorkomNegatieveVoorraad() hierboven.
        voorkomNegatieveVoorraad($artikel['ean'], $effectieveLocatie, $item['lot'], $item['expirySql'], $artikel['naam'], $artikel['prijs'], $gebruikerNaam);
        $verwerkt++;
    }

    loggeOnbekendeScans($split['onbekend'], $omschrijvingen, $vanLocatie, 'Retournering', $gebruikerNaam);

    // Dit scherm ("Verplaatsing +
    // Retouren") is precies waarmee eerder ontvangen eenmalige-
    // bestelling-items alsnog als geretourneerd herkend worden -- zie
    // koppelScanAanEenmaligeBestellingItems() hierboven. $verwerkteItems
    // (i.p.v. $split['bekend']) draagt per regel het
    // bijbehorende transactielog_id mee.
    koppelScanAanEenmaligeBestellingItems($verwerkteItems, 'retour', $gebruikerNaam, $alleenBestellingIds);

    return ['success' => true, 'verwerkt' => $verwerkt, 'fouten' => array_column($aangemaakt['nogOnbekend'], 'line'), 'omgeleid' => $omgeleid];
}
