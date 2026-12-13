<?php
/**
 * Kastcontrole ("telling"): periodieke fysieke telling per locatie
 * (takenlijst-item, zie includes/taken.php). Zelfde bedieningspatroon als
 * de andere scanformulieren (scan_verbruik.php e.a.): één blok GS1-regels,
 * één per fysiek aanwezig exemplaar -- "de hele kast langs, alles
 * scannen" (letterlijk hoe dit bedoeld is), niet handmatig aantallen
 * intypen per product.
 *
 * Verwerking: de scan wordt getald per EAN+LOT+VERVALDATUM en vergeleken
 * met het systeemaantal van diezelfde lotgroep op die locatie
 * (voorraadLot(), gefilterd -- zie getTellingLotArtikelen()). Een
 * afwijking wordt geboekt als 'Telling: overschot' (meer geteld dan
 * systeem) of 'Telling: tekort' (minder geteld), MET het lot/de
 * vervaldatum van die specifieke groep erbij -- nooit een directe UPDATE
 * op transactielog, dezelfde ledger-first aanpak als de rest van de app.
 * Een lot dat systeemvoorraad had maar niet (in die hoeveelheid)
 * teruggescand is, wordt behandeld als "0 geteld" voor dat lot (dus een
 * tekort tot 0 VOOR DIE LOT/VERVALDATUM-COMBINATIE): "alles scannen"
 * betekent dat afwezigheid in de scan net zo veel informatie is als een
 * scan zelf.
 *
 * Dit boekte voorheen de
 * afwijking op EAN-niveau, met lot/vervaldatum op NULL. Dat klopte qua
 * TOTAAL voor die EAN+locatie (voorraadStatus() sommeert toch over alle
 * lots), maar liet de oorspronkelijke lot/vervaldatum-rij zelf onaangeroerd
 * in voorraadLot() staan -- een lot dat niet meer aanwezig bleek te zijn,
 * bleef dus gewoon zichtbaar als "nog op voorraad" op de productpagina,
 * Vervaldatums & Lotbeheer, Vervaldatum Focus en Verplaatsadvies, terwijl
 * de EAN-totalen er intussen wel weer correct uitzagen. Nu wordt de
 * afwijking geboekt tegen exact het lot/de vervaldatum die het betreft,
 * zodat een niet-teruggescand lot ook daadwerkelijk als "weg" verschijnt,
 * niet alleen in het totaal.
 *
 * Na verwerken wordt laatst_geteld_op voor die locatie op nu gezet
 * (includes/locaties.php::zetLaatstGeteld()), waarmee de taak in
 * taken.php verdwijnt tot de volgende TELLING_INTERVAL_MAANDEN.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/transacties.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/gs1_parser.php';

/**
 * Systeemaantal per artikel voor één locatie -- alleen artikelen die daar
 * horen (min/max>0) of al voorraad hebben, zoals voorraadStatus() ze
 * meeneemt.
 *
 * ("per kast per locatie, niet de hele
 * Berging in 1 keer"): optioneel ook filteren op kastlocatie -- STRIKT op
 * exacte match (artikelKastlocatie() in voorraad.php), een artikel zonder
 * geregistreerde kastlocatie telt hier NIET mee als "hoort in deze kast",
 * want we weten dan niet waar de rest van zijn voorraad staat en zouden
 * anders ten onrechte een tekort kunnen boeken voor iets dat prima ergens
 * anders in dezelfde locatie ligt.
 */
function getTellingArtikelen(string $locatie, ?string $kastlocatie = null): array {
    $artikelen = artikelenMap();
    $result = [];
    if ($kastlocatie !== null && $kastlocatie !== '') {
        // V2 stap 1c: de voorraad van deze ene kast (niet van de hele
        // locatie), plus producten die hier een plek hebben maar op 0 staan.
        $perEan = [];
        foreach (plekEansInKast($locatie, $kastlocatie) as $ean) $perEan[$ean] = 0;
        foreach (plekKastVoorraadPerLot($locatie, $kastlocatie) as $r) $perEan[$r['ean']] = ($perEan[$r['ean']] ?? 0) + $r['huidig'];
        foreach ($perEan as $ean => $aantal) {
            $ean = (string) $ean;
            if (!isset($artikelen[$ean])) continue;
            $result[] = ['ean' => $ean, 'naam' => $artikelen[$ean]['productnaam'], 'systeemAantal' => $aantal];
        }
        return sorteerArtikelRijen($result, $artikelen);
    }
    foreach (voorraadStatus() as $row) {
        if ($row['locatie'] !== $locatie) continue;
        $result[] = ['ean' => $row['ean'], 'naam' => $row['naam'], 'systeemAantal' => $row['huidig']];
    }
    return sorteerArtikelRijen($result, null);
}

/**
 * Systeemvoorraad per ean+lot+vervaldatum voor één locatie, of (met
 * $kastlocatie) voor één kast. Nodig omdat verwerkTelling() tekorten/
 * overschotten per lot boekt.
 */
function getTellingLotArtikelen(string $locatie, ?string $kastlocatie = null): array {
    if ($kastlocatie !== null && $kastlocatie !== '') {
        $result = [];
        foreach (plekKastVoorraadPerLot($locatie, $kastlocatie) as $r) {
            // Magazijn beheerd door Logistiek (migratie 048): niet ons om te tellen.
            if (magazijnOnbeperktOp($r['ean'], $locatie)) continue;
            $result[] = $r + ['locatie' => $locatie];
        }
        return $result;
    }
    $result = [];
    foreach (voorraadLot() as $r) {
        if ($r['locatie'] !== $locatie) continue;
        if (magazijnOnbeperktOp((string) $r['ean'], $locatie)) continue;
        $result[] = $r;
    }
    return $result;
}

/** Zelfde sleutel-opbouw voor zowel systeem- als geteld-lotgroepen hieronder -- moet identiek zijn om overeenkomende lots te matchen. */
/**
 * v1.0.84: leg vast dat deze producten op deze locatie zojuist fysiek
 * gecontroleerd zijn (ook als er geen verschil was en er dus niets in de
 * transactielog komt). Bron voor de dagelijkse steekproef op Taken.
 */
function logControle(array $eans, string $locatie, string $gebruikerNaam, string $bron, ?string $tijdstempel = null): void {
    $eans = array_values(array_unique(array_map('strval', $eans)));
    if (!$eans) return;
    $stmt = db()->prepare('INSERT INTO controle_log (ean, locatie, tijdstempel, gebruiker_naam, bron) VALUES (?, ?, ?, ?, ?)');
    foreach ($eans as $ean) $stmt->execute([$ean, $locatie, $tijdstempel ?? date('Y-m-d H:i:s'), $gebruikerNaam, $bron]);
}

function tellingLotSleutel(string $ean, ?string $lot, ?string $vervaldatumSql): string {
    return $ean . '|' . ($lot ?? '') . '|' . ($vervaldatumSql ?? '');
}

/**
 * $gs1RawBlock: meerdere GS1-regels, gescheiden door newlines -- één regel
 * per fysiek geteld exemplaar (dus een product met 5 stuks aanwezig komt
 * 5x voor, net als bij verwerkScan()), TENZIJ een regel een doos-EAN is
 *: dan telt die ene regel voor eenheden_per_doos stuks
 * (lookupArtikelen() geeft de multiplier terug) -- een ongeopende doos die
 * tijdens de telling wordt aangetroffen hoeft dus niet uitgepakt te worden
 * om 'm mee te tellen.
 *
 * $omschrijvingen: map van getrimde ruwe regel ->
 * omschrijving, voor onbekende barcodes -- zie splitsBekendOnbekend()/
 * ontbrekendeOmschrijvingen()/loggeOnbekendeScans() in transacties.php.
 * Bewust blokkerend: zonder omschrijving wordt de hele telling niet
 * verwerkt (geen half bijgewerkte kastcontrole).
 *
 * $kastlocatie ("het is niet heel
 * waarschijnlijk dat ik de hele berging in 1 keer ga scannen -- dus per
 * kast per locatie"): optioneel, alleen gezet bij de vrijwillige
 * "opnieuw telling uitvoeren"-actie op het Takenbord (nooit bij de
 * periodieke, verlopen Kastcontrole-taak zelf -- die blijft altijd de
 * VOLLEDIGE locatie). Als dit gezet is:
 *   - de systeemvergelijking (zowel EAN- als lotniveau) wordt beperkt tot
 *     artikelen wiens kastlocatie voor deze locatie exact overeenkomt
 *     (getTellingArtikelen()/getTellingLotArtikelen() met kastlocatie-
 *     filter) -- de rest van de locatie (andere kasten) blijft volledig
 *     onaangeroerd;
 *   - een gescande regel wiens artikel een ANDERE, wél-ingevulde
 *     kastlocatie voor deze locatie heeft, wordt NIET meegeteld (het hoort
 *     kennelijk ergens anders) maar teruggegeven als $verkeerdeKast, zodat
 *     de laborant dat kan zien i.p.v. dat het stilzwijgend een foutieve
 *     correctie boekt. Een artikel ZONDER geregistreerde kastlocatie wordt
 *     wél meegeteld (kan overal gescand zijn, geen tegenstrijdige
 *     aanwijzing), maar telt aan de systeemkant niet mee als "hoort hier"
 *     (zie getTellingArtikelen() hierboven) -- het kan dus nooit als
 *     tekort geboekt worden vanuit een kast waarin het toevallig niet is
 *     teruggevonden;
 *   - laatst_geteld_op voor de locatie wordt NIET bijgewerkt (een
 *     kast-telling is per definitie geen volledige fysieke telling van de
 *     hele locatie, dus mag de periodieke Kastcontrole-taak niet laten
 *     verdwijnen).
 *
 * $opmerkingBron: alleen de tekst in de opmerking van de correctieboeking
 * ('Kastcontrole' of 'Inventarisatie', zie includes/inventarisatie.php).
 *
 * $aanvulEans (v1.0.74, Inventarisatie "aanvullen"): null = gewone telling.
 * Anders een set ean => true van producten die vóór deze ronde al in deze
 * kast stonden. Hun bestaande systeemvoorraad telt dan mee als "al geteld"
 * (geteld = systeem + gescand), zodat een kast in delen geïnventariseerd
 * kan worden: gescande aantallen komen erbij, niet-gescande producten van
 * de kast blijven ongemoeid (verschil 0). Producten die nog niet in deze
 * kast stonden worden gewoon geteld (voorraad = gescand). Elke regel krijgt
 * dan ook 'bijgescand' (alleen het nu gescande aantal).
 *
 * $alleenGescand (v1.0.84, "plank tellen"): alleen de producten die in
 * deze ronde gescand zijn worden vergeleken met de systeemvoorraad; de
 * rest van de kast/locatie blijft ongemoeid en de kast telt niet als
 * geheel geteld. Zo kan een laborant één plank tellen zonder dat alles
 * wat er niet op die plank ligt als tekort geboekt wordt. Een product dat
 * helemaal op is, wordt zo niet gevonden -- daarvoor is Hertellen.
 */
function verwerkTelling(string $locatie, string $gs1RawBlock, string $gebruikerNaam, array $omschrijvingen = [], ?string $kastlocatie = null, array $lotInvoer = [], string $opmerkingBron = 'Kastcontrole', ?array $aanvulEans = null, bool $alleenGescand = false, ?array $productlijn = null): array {
    if (!in_array($locatie, actieveLocatieNamen(), true)) {
        throw new RuntimeException('Onbekende of inactieve locatie');
    }
    $kastlocatie = ($kastlocatie !== null && trim($kastlocatie) !== '') ? trim($kastlocatie) : null;

    $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
    $split = splitsBekendOnbekend($lines);

    $ontbrekend = ontbrekendeOmschrijvingen($split['onbekend'], $omschrijvingen);
    if (!empty($ontbrekend)) {
        return ['success' => false, 'onbekend' => true, 'onbekendeRegels' => $ontbrekend, 'verwerkt' => 0];
    }

    // Zie toelichting bij
    // maakArtikelenVoorOnbekendeRegels() in includes/transacties.php --
    // een onbekende regel met omschrijving wordt hier meteen een echt
    // artikel, dat dan ook meteen in DEZE telling meetelt.
    $aangemaakt = maakArtikelenVoorOnbekendeRegels($split['onbekend'], $omschrijvingen, $gebruikerNaam);
    $split['bekend'] = array_merge($split['bekend'], $aangemaakt['nieuwBekend']);

    // v1.1.24, productlijn tellen: alleen de gekozen producten (set ean =>
    // true) worden vergeleken, en die wel helemaal -- ook een lot dat niet
    // gescand is, wordt tekort. Wat er verder gescand wordt, blijft
    // ongemoeid en komt terug in 'buitenSelectie'.
    $buitenSelectie = [];
    if ($productlijn !== null) {
        $binnen = [];
        foreach ($split['bekend'] as $item) {
            $ean = (string) $item['artikel']['ean'];
            if (isset($productlijn[$ean])) { $binnen[] = $item; continue; }
            $buitenSelectie[$ean] ??= ['ean' => $ean, 'naam' => $item['artikel']['naam'] ?? $ean, 'aantal' => 0];
            $buitenSelectie[$ean]['aantal'] += (int) ($item['artikel']['hoeveelheid'] ?? 1);
        }
        $split['bekend'] = $binnen;
    }

    // V2 stap 1c (besloten 6 december 2026): bij het tellen van een kast
    // telt alles mee wat er ligt. Een product dat hier (nog) geen plek had,
    // wordt uit de andere kast(en) hierheen verplaatst (zie hieronder) en
    // krijgt deze kast als extra plek.
    $verkeerdeKast = [];
    $nieuwInKast = [];
    $kastId = null;
    if ($kastlocatie !== null) {
        $kastSleutel = plekSleutel($locatie);
        if ($kastSleutel === null) throw new RuntimeException('Onbekende locatie');
        $kastId = plekKastId($kastSleutel, $kastlocatie);
        foreach ($split['bekend'] as $item) {
            $ean = (string) $item['artikel']['ean'];
            $heeftPlek = false;
            foreach (plekCache()[$ean][$kastSleutel]['kasten'] ?? [] as $k) if ($k['kastId'] === $kastId) $heeftPlek = true;
            if (!$heeftPlek) $nieuwInKast[$ean] = true;
        }
    }

    // Magazijn beheerd door Logistiek (migratie 048): Automatisch-producten
    // zijn daar niet ons om te tellen -- niet meetellen of corrigeren, wel
    // teruggeven zodat het scherm kan laten zien wat er is overgeslagen.
    $logistiekBeheerd = [];
    $teTellen = [];
    foreach ($split['bekend'] as $item) {
        $ean = (string) $item['artikel']['ean'];
        if (magazijnOnbeperktOp($ean, $locatie)) {
            $logistiekBeheerd[$ean] = ['ean' => $ean, 'naam' => $item['artikel']['naam']];
        } else {
            $teTellen[] = $item;
        }
    }
    $split['bekend'] = $teTellen;

    // Lot-resolutie, VÓÓR het groeperen hieronder (gedeeld, zie
    // losLottenOp() in includes/transacties.php). Zonder dit zou een
    // gescande regel zonder lotnummer voor een lot-getrackt product een
    // NIEUWE, aparte lot=NULL-telgroep vormen, los van het echte lot dat
    // het systeem al kent -- met als gevolg dat de vergelijking hieronder
    // dat bestaande lot als volledig "weg" (tekort) zou boeken EN
    // tegelijk een verzonnen nieuwe "lot=NULL"-partij als overschot, in
    // plaats van gewoon de juiste lot-telling bij te werken. Net als bij
    // Verbruik is er hier al bestaande voorraad op deze locatie om op te
    // varen (lotenOpVoorraadVoorEanLocatie()/FEFO), vandaar 'true'.
    $itemsMetLocatie = array_map(fn($item) => $item + ['effectieveLocatie' => $locatie], $split['bekend']);
    $lotUitkomst = losLottenOp($itemsMetLocatie, true, $lotInvoer);
    if (!empty($lotUitkomst['lotProblemen'])) {
        return ['success' => false, 'lotOntbrekend' => true, 'lotProblemen' => $lotUitkomst['lotProblemen'], 'verwerkt' => 0];
    }
    $split['bekend'] = $lotUitkomst['resolved'];

    $geteld = [];
    foreach ($split['bekend'] as $item) {
        $artikel = $item['artikel'];
        $geteld[$artikel['ean']] = ($geteld[$artikel['ean']] ?? 0) + $artikel['hoeveelheid'];
    }

    // Naast de EAN-som hierboven (nodig voor de
    // $regels-samenvatting die de frontend ongewijzigd terugkrijgt) ook
    // per ean+lot+vervaldatum tellen, met het (inmiddels opgeloste) lot
    // van de gescande regel -- exact hetzelfde patroon als verwerkScan()
    // gebruikt bij een gewone Verbruik/Ontvangst-boeking. Dit is de
    // sleutel tot de bugfix: de correctieboeking hieronder gebeurt straks
    // per lotgroep, niet meer op EAN-niveau met lot=NULL.
    $geteldPerLot = [];
    foreach ($split['bekend'] as $item) {
        $artikel = $item['artikel'];
        $lot = $item['lot'];
        $vervaldatumSql = $item['expirySql'];
        $sleutel = tellingLotSleutel($artikel['ean'], $lot, $vervaldatumSql);
        if (!isset($geteldPerLot[$sleutel])) {
            // De gescande barcode (eerste regel van deze lotgroep) gaat mee
            // in de overschot-boeking, zodat de productpagina hem toont
            // i.p.v. "geen barcode" -- net als bij een Ontvangst.
            $geteldPerLot[$sleutel] = ['ean' => $artikel['ean'], 'lot' => $lot, 'vervaldatumSql' => $vervaldatumSql, 'aantal' => 0,
                'gs1Raw' => trim((string) ($item['line'] ?? '')) ?: null];
        }
        $geteldPerLot[$sleutel]['aantal'] += $artikel['hoeveelheid'];
    }

    loggeOnbekendeScans($split['onbekend'], $omschrijvingen, $locatie, 'Telling', $gebruikerNaam);
    $fouten = array_column($aangemaakt['nogOnbekend'], 'line');

    // Gevonden in deze kast maar volgens Stocuro elders: zoveel als hier
    // geteld is (per lot) uit de andere kast(en) van deze locatie hierheen
    // verplaatsen, vaste kast eerst. Wat dan nog ontbreekt wordt hieronder
    // een gewoon overschot.
    $verplaatst = [];
    if ($kastId !== null && $nieuwInKast) {
        $artikelenNamen = artikelenMap();
        foreach ($geteldPerLot as $g) {
            $ean = (string) $g['ean'];
            if (!isset($nieuwInKast[$ean])) continue;
            $lotSleutel = $g['lot'] . '|' . $g['vervaldatumSql'];
            $nodig = (int) $g['aantal'] - (plekVoorraadPerKast($ean, $locatie, true, $g['lot'], $g['vervaldatumSql'])[$kastId] ?? 0);
            foreach (plekKastenVan($ean, $locatie) as $k) {
                if ($nodig <= 0) break;
                if ($k['kastId'] === $kastId) continue;
                $n = plekVerplaatsVoorraad($ean, $locatie, $k['kastId'], $kastId,
                    "Gevonden bij telling van kast $kastlocatie (lag volgens Stocuro in " . ($k['kast'] !== '' ? $k['kast'] : 'geen kast') . ')',
                    $gebruikerNaam, [$lotSleutel => $nodig]);
                if ($n > 0) {
                    $verplaatst[] = ['ean' => $ean, 'naam' => $artikelenNamen[$ean]['productnaam'] ?? $ean, 'aantal' => $n, 'vanKast' => $k['kast']];
                    $nodig -= $n;
                }
            }
            // Voorraad zonder kast op deze locatie telt ook als "elders".
            if ($nodig > 0) {
                $n = plekVerplaatsVoorraad($ean, $locatie, null, $kastId, "Gevonden bij telling van kast $kastlocatie", $gebruikerNaam, [$lotSleutel => $nodig]);
                if ($n > 0) $verplaatst[] = ['ean' => $ean, 'naam' => $artikelenNamen[$ean]['productnaam'] ?? $ean, 'aantal' => $n, 'vanKast' => ''];
            }
        }
    }

    $systeem = [];
    foreach (getTellingArtikelen($locatie, $kastlocatie) as $r) $systeem[$r['ean']] = $r['systeemAantal'];

    // Systeemvoorraad in dezelfde ean+lot+vervaldatum-vorm,
    // via de nieuwe getTellingLotArtikelen()/tellingLotSleutel() hierboven.
    // Let op: voorraadLot() geeft 'vervaldatum' terug als weergavestring
    // (d-m-Y) EN 'vervaldatum_sql' als de rauwe SQL-datum -- hier moet
    // vervaldatum_sql gebruikt worden, dezelfde vorm als
    // gs1ExpiryToSqlDate() hierboven produceert, anders matchen de
    // sleutels nooit.
    $systeemPerLot = [];
    foreach (getTellingLotArtikelen($locatie, $kastlocatie) as $r) {
        $sleutel = tellingLotSleutel($r['ean'], $r['lot'], $r['vervaldatum_sql']);
        $systeemPerLot[$sleutel] = ['ean' => $r['ean'], 'lot' => $r['lot'], 'vervaldatumSql' => $r['vervaldatum_sql'], 'aantal' => $r['huidig']];
    }

    // Plank tellen: alleen de gescande producten vergelijken.
    if ($alleenGescand) {
        $systeem = array_filter($systeem, fn($ean) => isset($geteld[$ean]) || isset($geteld[(string) $ean]), ARRAY_FILTER_USE_KEY);
        $systeemPerLot = array_filter($systeemPerLot, fn($s) => isset($geteld[$s['ean']]) || isset($geteld[(string) $s['ean']]));
    }

    if ($productlijn !== null) {
        $systeem = array_filter($systeem, fn($ean) => isset($productlijn[(string) $ean]), ARRAY_FILTER_USE_KEY);
        $systeemPerLot = array_filter($systeemPerLot, fn($s) => isset($productlijn[(string) $s['ean']]));
    }

    // Aanvullen (zie $aanvulEans in de docblock): bestaande voorraad van
    // producten die al in deze kast stonden telt als al geteld.
    $bijgescand = $geteld;
    if ($aanvulEans !== null) {
        foreach ($systeemPerLot as $sleutel => $s) {
            if (!isset($aanvulEans[(string) $s['ean']])) continue;
            if (!isset($geteldPerLot[$sleutel])) {
                $geteldPerLot[$sleutel] = ['ean' => $s['ean'], 'lot' => $s['lot'], 'vervaldatumSql' => $s['vervaldatumSql'], 'aantal' => 0, 'gs1Raw' => null];
            }
            $geteldPerLot[$sleutel]['aantal'] += (int) $s['aantal'];
        }
        foreach ($systeem as $ean => $aantal) {
            if (isset($aanvulEans[(string) $ean])) $geteld[$ean] = ($geteld[$ean] ?? 0) + max(0, (int) $aantal);
        }
    }

    // Elke EAN die óf systeemvoorraad had óf nu geteld is, moet
    // vergeleken worden -- niet alleen wat er gescand is (anders zou een
    // volledig ontbrekend artikel nooit als tekort geboekt worden).
    //
    // array_keys() hieronder geeft NIET betrouwbaar strings terug: PHP zet
    // array-sleutels die er als een geheel getal uitzien (en dat doet een
    // EAN, want die is altijd numeriek) stilzwijgend om naar int. Zonder
    // de (string)-cast hieronder krijgt insertTransactieRegel() dus een
    // int i.p.v. de verwachte string $ean binnen, wat met
    // declare(strict_types=1) een fatale TypeError geeft in plaats van
    // een stille coercion.
    $alleEans = array_unique(array_merge(array_keys($systeem), array_keys($geteld)));
    $artikelen = artikelenMap();
    $tijdstempel = date('Y-m-d H:i:s');
    // v1.0.82: één scanactie-ID per telling, zodat Recente transacties de
    // hele ronde als één kaart toont i.p.v. één per lot.
    $batchId = nieuweBatchId();
    $regels = [];
    $verwerkt = 0;

    // EAN-niveau samenvatting voor het bevestigingsscherm (systeem/geteld/
    // verschil per product) -- ongewijzigd qua vorm t.o.v. vóór migratie
    // 040, puur zodat de frontend niet hoeft te veranderen. De
    // daadwerkelijke boeking gebeurt hieronder per lotgroep.
    foreach ($alleEans as $eanRaw) {
        $ean = (string) $eanRaw;
        if (!isset($artikelen[$ean])) continue;
        $artikel = $artikelen[$ean];
        $systeemAantal = $systeem[$ean] ?? 0;
        $geteldAantal = $geteld[$ean] ?? 0;
        $diff = $geteldAantal - $systeemAantal;

        $regel = [
            'ean' => $ean, 'naam' => $artikel['productnaam'],
            'systeem' => $systeemAantal, 'geteld' => $geteldAantal, 'verschil' => $diff,
        ];
        if ($aanvulEans !== null) $regel['bijgescand'] = $bijgescand[$ean] ?? 0;
        $regels[] = $regel;
    }

    // De correctieboeking gebeurt nu
    // per ean+lot+vervaldatum-groep i.p.v. op EAN-niveau met lot=NULL --
    // elke sleutel die óf systeemvoorraad had óf nu geteld is, wordt
    // vergeleken en een afwijking wordt geboekt MET het lot/de vervaldatum
    // van precies die groep. Zo verdwijnt een niet-teruggescand lot ook
    // daadwerkelijk uit voorraadLot() (Vervaldatums & Lotbeheer,
    // Vervaldatum Focus, Verplaatsadvies, productdetail) in plaats van
    // alleen de EAN-som te corrigeren.
    $alleSleutels = array_unique(array_merge(array_keys($systeemPerLot), array_keys($geteldPerLot)));

    foreach ($alleSleutels as $sleutel) {
        $bron = $systeemPerLot[$sleutel] ?? $geteldPerLot[$sleutel];
        $ean = (string) $bron['ean'];
        if (!isset($artikelen[$ean])) continue;
        $artikel = $artikelen[$ean];

        $systeemAantal = $systeemPerLot[$sleutel]['aantal'] ?? 0;
        $geteldAantal = $geteldPerLot[$sleutel]['aantal'] ?? 0;
        $diff = $geteldAantal - $systeemAantal;
        if ($diff === 0) continue;

        $lot = $bron['lot'];
        $vervaldatumSql = $bron['vervaldatumSql'];
        $type = $diff > 0 ? 'Telling: overschot' : 'Telling: tekort';
        $lotToelichting = ($lot !== null || $vervaldatumSql !== null)
            ? ' (lot: ' . ($lot ?? '-') . ', vervaldatum: ' . ($vervaldatumSql ?? '-') . ')'
            : '';
        $opmerking = "$opmerkingBron door $gebruikerNaam: systeem $systeemAantal, geteld $geteldAantal$lotToelichting.";
        insertTransactieRegel(
            $tijdstempel, $ean, $lot, $vervaldatumSql, $locatie, $type, abs($diff),
            (float) $artikel['prijs'], null, null, $opmerking,
            $diff > 0 ? ($geteldPerLot[$sleutel]['gs1Raw'] ?? null) : null,
            $artikel['productnaam'], $gebruikerNaam, $batchId,
            $kastId ?? false // kasttelling: precies deze kast; anders kiest Stocuro
        );
        $verwerkt++;
    }

    // Alleen bij een VOLLEDIGE (niet kast-scoped) telling
    // geldt dit als "de hele locatie is nu weer fysiek gecontroleerd" --
    // een kast-telling is per definitie maar een deel van de locatie, dus
    // mag de periodieke Kastcontrole-taak (includes/taken.php) daardoor
    // niet verdwijnen.
    if ($alleenGescand || $productlijn !== null) {
        // Een plank of productlijn is geen hele kast: de kast blijft "niet geteld".
    } elseif ($kastlocatie === null) {
        zetLaatstGeteld($locatie, $tijdstempel);
    } else {
        // Wél: deze ene kast is nu geteld (migratie 046) -- de taak
        // "Voorraadtellingen verschuldigd" werkt per kast, zie
        // getKastcontroleTaken() in includes/taken.php.
        zetKastLaatstGeteld($locatie, $kastlocatie, $tijdstempel);
    }

    // Nieuw in deze kast en hier aangetroffen: deze kast wordt een (extra) plek.
    foreach (array_keys($nieuwInKast) as $ean) {
        if (($geteld[$ean] ?? $geteld[(string) $ean] ?? 0) > 0 && isset($artikelen[(string) $ean])) zetKastPlek((string) $ean, $locatie, $kastlocatie, null, null);
    }

    // Controlelog: bij een plank alleen wat gescand is, anders alles wat
    // vergeleken is (ook producten zonder verschil).
    // Bij aanvullen alleen wat in deze ronde bijgescand is.
    $gecontroleerd = $aanvulEans !== null ? array_filter($regels, fn($r) => ($r['bijgescand'] ?? 0) > 0) : $regels;
    logControle(array_map(fn($r) => $r['ean'], $gecontroleerd), $locatie, $gebruikerNaam,
        $alleenGescand ? 'plank' : ($productlijn !== null ? 'productlijn' : strtolower($opmerkingBron)), $tijdstempel);

    return [
        'success' => true, 'verwerkt' => $verwerkt, 'fouten' => $fouten, 'regels' => $regels, 'alleenGescand' => $alleenGescand,
        'kastlocatie' => $kastlocatie, 'verkeerdeKast' => $verkeerdeKast, 'verplaatst' => $verplaatst,
        'logistiekBeheerd' => array_values($logistiekBeheerd),
        'buitenSelectie' => array_values($buitenSelectie),
    ];
}
