<?php
/**
 * GS1-barcodeparser. Oorspronkelijk een 1-op-1 poort van parseGS1Raw() in
 * het oude Code.gs (vaste volgorde 01=GTIN, 11=productiedatum wordt
 * overgeslagen, 17=vervaldatum, 10=lot, 21=serienummer als fallback voor
 * lot, 240=interne artikelref).
 *
 * Herbouwd (na een gemeld praktijkprobleem): er zijn
 * verschillende leveranciers/verpakkingsniveaus in omloop die dezelfde
 * gegevens in een andere volgorde aanbieden, of als twee losse fysieke
 * barcodes i.p.v. één combinatiecode, of als QR-code volgens de GS1
 * Digital Link-standaard (een URL) i.p.v. een kale AI-tekenreeks. Een
 * laborant moet dit nooit zelf hoeven te onderscheiden -- dus leest deze
 * parser nu:
 *   1. Elke combinatie van AI-groepen, in WILLEKEURIGE volgorde in de
 *      tekenreeks (i.p.v. de vaste 01->17->10-volgorde van vroeger), zodat
 *      het niet uitmaakt welke van twee losse barcodes het eerst gescand
 *      is.
 *   2. GS1 Digital Link-URL's (bv. https://id.gs1.org/01/.../17/.../10/...)
 *      worden eerst herkend en omgezet naar dezelfde kale AI-vorm, zodat
 *      daarna dezelfde tokenizer hieronder ze verwerkt -- een QR-code met
 *      dezelfde data levert dus exact hetzelfde resultaat op als een
 *      GS1-128/DataMatrix-barcode.
 *
 * Bekende beperking, en de fix daarvoor (n.a.v. een concrete meldingen-reeks
 * met echt gescande lotnummers die stelselmatig fout uitkwamen):
 * een barcodescanner stuurt in de praktijk meestal geen FNC1/GS-
 * scheidingsteken door tussen twee variabele-lengte velden, dus moet het
 * einde van een variabele waarde (lot/serienummer/interne ref) bij
 * benadering bepaald worden.
 *
 * De eerdere aanpak zocht naar ELKE herkenbare AI-prefix (01/11/17/10/21/240)
 * verderop in de waarde en kapte daar af. Dat bleek in de praktijk
 * doorslaggevend fout: een 2-cijferige AI-code komt toevallig heel vaak voor
 * als toevallige deelreeks in een numeriek lot-/serienummer (bv. een lot dat
 * ergens de tekens "21" of "10" bevat), en elke keer dat dat gebeurde werd
 * het lotnummer daar afgekapt tot een fragment van 1-2 tekens, gevolgd door
 * een compleet verzonnen "serienummer" uit de rest. Getest tegen 19 echte
 * scans (Astato/Terumo/Pier-katheter plus 16 losse voorbeelden) brak dit in
 * meer dan de helft van de gevallen.
 *
 * Nu wordt binnen een variabele waarde NIET meer actief gezocht naar de
 * 2-cijferige AI's (01/11/17/10/21) -- die worden simpelweg als onderdeel
 * van de waarde zelf beschouwd, tenzij de waarde het einde van de hele
 * string bereikt. Alleen de letterlijke 3-cijferige marker "240" (interne
 * fabrikantsreferentie) wordt nog actief gezocht als afkappunt, omdat dat
 * zeldzamer is (3 vaste cijfers i.p.v. 2) en in de praktijk wél een echt
 * tweede veld aankondigt (vaak alfanumeriek, bv. "...240BXA105902E").
 *
 * Update (n.a.v. een lijst van 170 echte GS1-scans die tegen deze
 * parser getest zijn): de hierboven genoemde
 * restbeperking (een lot dat toevallig "240" bevat) kwam in die lijst 1x
 * voor en is nu gemitigeerd -- zie het commentaar bij gs1LeesVariabeleWaarde()
 * hieronder. Dezelfde testronde bracht ook aan het licht dat AI(17) soms
 * legitiem DD=00 ("geen specifieke dag", per GS1 General Specifications)
 * bevat; dat wordt nu naar de laatste dag van de maand omgezet i.p.v. als
 * ongeldige datum "00-05-2028" opgeslagen te worden -- zie het commentaar
 * bij de AI(17)-afhandeling in parseGS1Raw(). Een volledig sluitende
 * oplossing voor het "240 zit toevallig in het lotnummer"-scenario bestaat
 * nog steeds alleen als de scanner zelf het GS1 FNC1/GS-scheidingsteken
 * doorstuurt (zie het advies over "USB Keyboard FN1 Substitution" op de
 * scanner) -- de mitigatie hieronder dekt alleen het geval waarin het
 * lotnummer zelf puur numeriek is, wat in de praktijk tot nu toe altijd zo
 * was bij deze foutklasse.
 */

declare(strict_types=1);

/** Vaste lengte per AI, of null voor variabele lengte (lot/serienummer/interne ref). */
const GS1_AI_LENGTHS = [
    '01' => 14,   // GTIN
    '11' => 6,    // Productiedatum (wordt gelezen en overgeslagen, niet teruggegeven)
    '17' => 6,    // Vervaldatum (YYMMDD)
    '10' => null, // Lot/batchnummer
    '21' => null, // Serienummer (fallback voor lot)
    '240' => null, // Interne artikelreferentie
    '241' => null, // Klantartikelnummer; in de praktijk het REF-/catalogusnummer van de fabrikant (v1.1.23)
];

/**
 * v1.1.23: lotregels per fabrikant (GTIN-voorvoegsel => patroon; groep 1 is
 * het lot zoals het op het etiket staat). Alleen voor fabrikanten die in de
 * barcode meer achter het lot zetten dan op het etiket, op een manier die
 * geen algemene GS1-regel kan afleiden.
 *  - Micro Medical Solutions (Micro Stent XL): etiket "LOT 22500065", in de
 *    barcode "22500065" + soms "0029" + (90) "I..." vóór (241). Het lot is
 *    altijd de eerste 8 cijfers.
 */
const GS1_FABRIKANT_LOTREGELS = [
    '00850009797' => '/^(\d{8})(?:\d{4})?(?:90[A-Za-z][A-Za-z0-9]*)?$/',
];

function gs1PasFabrikantLotRegelToe(string $ean, ?string $lot): ?string {
    if ($lot === null || $lot === '') return $lot;
    foreach (GS1_FABRIKANT_LOTREGELS as $voorvoegsel => $patroon) {
        if (str_starts_with($ean, $voorvoegsel) && preg_match($patroon, $lot, $m)) return $m[1];
    }
    return $lot;
}

/**
 * Herkent een GS1 Digital Link-URL (bv. https://id.gs1.org/01/xxxx/10/zzzz
 * ?17=yymmdd, eventueel met een leverancier-eigen domein; zo staat het in de
 * QR-code op veel verpakkingen) en zet 'm om naar de haakjesnotatie
 * "(01)xxxx(10)zzzz(17)yymmdd", die gs1ParseHaakjes() ondubbelzinnig leest.
 * Geeft de ORIGINELE string terug als dit geen GS1 Digital Link-achtige URL
 * blijkt te zijn (dan probeert de aanroeper het gewoon als kale AI-string).
 *
 * v1.1.16: volgens de standaard staan het GTIN en lot/serienummer in het pad
 * en gegevens als de vervaldatum in het querydeel (?17=290329). Die werden
 * genegeerd, waardoor de vervaldatum uit zo'n QR-code verloren ging. Ook
 * kwamen lot en vervaldatum vroeger als kale reeks "...10LOT17DATUM" terug,
 * zonder scheiding; met haakjes is dat niet meer nodig.
 *
 * Ondersteunt alleen numerieke AI's (/01/.../10/..., ?17=...), niet de
 * GS1 Digital Link "korte naam"-aliassen (zoals /gtin/ i.p.v. /01/) -- dat
 * is een uitbreiding voor als dat in de praktijk nodig blijkt.
 */
function gs1OntvouwDigitalLink(string $raw): string {
    if (!str_starts_with($raw, 'http://') && !str_starts_with($raw, 'https://')) {
        return $raw;
    }

    $path = parse_url($raw, PHP_URL_PATH);
    if (!$path) {
        return $raw;
    }

    $segmenten = array_values(array_filter(explode('/', $path), fn($s) => $s !== ''));
    // Het pad eindigt op AI/waarde-paren (AI, waarde, AI, waarde, ...),
    // beginnend bij /01/. Een eventueel voorvoegsel van de leverancier ervoor
    // (bv. /dl/01/...) wordt overgeslagen. Elk AI moet een bekend AI zijn,
    // anders is dit geen (ondersteunde) GS1 Digital Link.
    $start = array_search('01', $segmenten, true);
    if ($start === false) return $raw;
    $segmenten = array_slice($segmenten, $start);
    if (count($segmenten) < 2 || count($segmenten) % 2 !== 0) {
        return $raw;
    }

    $velden = [];
    for ($i = 0; $i < count($segmenten); $i += 2) {
        $ai = $segmenten[$i];
        if (!array_key_exists($ai, GS1_AI_LENGTHS)) {
            return $raw; // Onbekend AI-segment in het pad -- geen GS1 Digital Link zoals wij die verwachten.
        }
        $velden[$ai] ??= rawurldecode($segmenten[$i + 1]);
    }

    // Querydeel: bekende AI's (bv. 17 vervaldatum) overnemen, de rest
    // (bv. tracking-parameters van de leverancier) negeren.
    $query = parse_url($raw, PHP_URL_QUERY);
    if ($query) {
        parse_str($query, $params);
        foreach ($params as $ai => $waarde) {
            $ai = (string) $ai;
            if (array_key_exists($ai, GS1_AI_LENGTHS) && is_string($waarde) && $waarde !== '') $velden[$ai] ??= $waarde;
        }
    }

    $uit = '';
    foreach ($velden as $ai => $waarde) $uit .= '(' . $ai . ')' . $waarde;
    return $uit;
}

/**
 * GS1 in leesbare notatie met haakjes, zoals hij onder de streepjescode
 * gedrukt staat: "(01)00891375002092(17)261120(10)244731". Komt voor als
 * iemand de code overtypt of plakt in plaats van scant (een scanner stuurt
 * hem zonder haakjes). Hier zijn de velden ondubbelzinnig afgebakend, dus
 * worden ze direct gelezen -- zonder de heuristiek voor variabele lengte.
 * Geeft null terug als de string niet met "(AI)" begint.
 *
 * @return array{ean:string, lot:?string, expiry:?string, interneRef:string}|null
 */
function gs1ParseHaakjes(string $raw): ?array {
    if (!preg_match('/^\(\d{2,4}\)/', $raw)) return null;
    preg_match_all('/\((\d{2,4})\)([^(]*)/', $raw, $paren, PREG_SET_ORDER);
    $vast = '';
    $variabel = [];
    foreach ($paren as [, $ai, $waarde]) {
        $waarde = preg_replace('/\s+/', '', $waarde);
        if (in_array($ai, ['01', '11', '17'], true)) {
            $vast .= $ai . $waarde;
        } elseif (in_array($ai, ['10', '21', '240', '241'], true) && !isset($variabel[$ai])) {
            $variabel[$ai] = $waarde;
        }
    }
    // Vaste-lengte-velden via de gewone parser (zelfde datumregels), de
    // variabele velden komen rechtstreeks uit de haakjes.
    $basis = parseGS1Raw($vast);
    if ($basis['ean'] === '') return ['ean' => '', 'lot' => null, 'expiry' => null, 'interneRef' => ''];
    $lot = ($variabel['10'] ?? '') !== '' ? $variabel['10'] : (($variabel['21'] ?? '') !== '' ? $variabel['21'] : null);
    $lot = gs1PasFabrikantLotRegelToe($basis['ean'], $lot);
    // v1.1.23: (241) is net als (240) het catalogusnummer; (240) wint als ze er allebei zijn.
    $ref = ($variabel['240'] ?? '') !== '' ? $variabel['240'] : ($variabel['241'] ?? '');
    return ['ean' => $basis['ean'], 'lot' => $lot, 'expiry' => $basis['expiry'], 'interneRef' => $ref,
        'serienummer' => ($variabel['21'] ?? '') !== '' ? $variabel['21'] : null];
}

/**
 * Zet een AI(17)-waarde JJMMDD om naar 'd-m-Y', of null bij een ongeldige
 * datum.
 *
 * De GS1 General Specifications staan DD=00 toe als "geen specifieke dag"
 * (kwam in de praktijk echt voor); dat wordt de laatste dag van de maand.
 * Zonder die correctie werd bv. '00-05-2028' opgeslagen en verschoof PHP
 * dat stilzwijgend naar de laatste dag van de VORIGE maand. Een
 * overduidelijk ongeldige datum (maand 13, 31 juni) levert null op: beter
 * geen vervaldatum dan een stilzwijgend verkeerde.
 */
function gs1LeesVervaldatum(string $dateStr): ?string {
    if (strlen($dateStr) !== 6 || !ctype_digit($dateStr)) return null;
    $year = 2000 + (int) substr($dateStr, 0, 2);
    $month = (int) substr($dateStr, 2, 2);
    $day = (int) substr($dateStr, 4, 2);
    if ($month >= 1 && $month <= 12 && $day === 0) {
        $day = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
    }
    if ($month >= 1 && $month <= 12 && checkdate($month, $day, $year)) {
        return sprintf('%02d-%02d-%04d', $day, $month, $year);
    }
    return null;
}

/**
 * Leest een variabele-lengte AI-waarde (10/21/240) vanaf het begin van
 * $remaining. Neemt de volledige rest van de string, TENZIJ verderop een
 * letterlijke "240"-marker gevonden wordt (dan stopt de waarde daar) -- zie
 * de uitgebreide toelichting in de bestandsdocblock voor waarom er bewust
 * niet meer gezocht wordt naar de 2-cijferige AI's (01/11/17/10/21) binnen
 * een waarde.
 *
 * @return array{0:string,1:int} [waarde, aantal_gelezen_tekens]
 */
function gs1LeesVariabeleWaarde(string $remaining, bool $metScheiding = false, bool $isSerienummer = false): array {
    // v1.1.22: een scheidingsteken sluit de waarde af; dan is er niets te raden.
    $gs = strpos($remaining, GS1_SCHEIDING);
    if ($gs !== false) return [substr($remaining, 0, min($gs, 40)), $gs];
    $maxLen = min(40, strlen($remaining)); // ruime veiligheidsgrens tegen extreem lange/vervuilde invoer
    // Stuurt de scanner scheidingstekens mee, dan is dit echt het laatste veld.
    if ($metScheiding) return [substr($remaining, 0, $maxLen), $maxLen];
    $zoekGrens = min(30, strlen($remaining));
    // Pas vanaf het 4e teken zoeken: een lot van 1-2 tekens vóór een
    // "240" is vrijwel altijd een afgekapt lot, geen echt tweede veld
    // (bv. lot "2024082701FG" werd lot "20" + ref "82701FG").
    for ($i = 3; $i <= $zoekGrens; $i++) {
        // v1.1.23: "241" (REF-nummer van de fabrikant) is net zo'n afkappunt.
        if (in_array(substr($remaining, $i, 3), ['240', '241'], true)) {
            // (n.a.v. een lijst van 170
            // echte GS1-scans waarin dit 1x misging): "240" komt soms
            // toevallig voor als losse deelreeks in een puur numeriek
            // lot-/serienummer (bv. lot "32405978" -> werd afgekapt tot
            // lot "3" + een compleet verzonnen interne referentie "5978").
            // In alle echte AI(240)-referenties die we tot nu toe gezien
            // hebben (bv. "BXA085902E") staat na de 240-marker altijd
            // minstens één letter. Een zuiver numerieke vervolgtekst
            // behandelen we daarom NIET meer als een 240-marker -- de
            // zoektocht loopt dan gewoon door naar een eventuele latere,
            // wel-alfanumerieke 240-marker, of neemt anders de volledige
            // waarde (oude fallback-gedrag).
            $mogelijkeRef = substr($remaining, $i + 3, 10);
            if ($mogelijkeRef !== '' && !ctype_digit($mogelijkeRef)) {
                return [substr($remaining, 0, $i), $i];
            }
        }
    }
    // v1.1.22: geen "240" gevonden. Zonder scheidingsteken kunnen er nog
    // vaste velden achter de waarde plakken (bijv. lot "18B2282" +
    // (17)280531 + (21)..., of lot "242054" + productiedatum (11)250408).
    // Afkappen alleen als ALLES wat erachter staat een geldige reeks
    // GS1-velden is, zie gs1IsGeldigeStaart(). Na de 240-zoektocht, zodat
    // "lot 240ref 11datum 17datum" bij 240 blijft afkappen.
    // v1.1.36: Duitse geneesmiddelen (securPharm) hebben de volgorde
    // serienummer (21) -> lot (10) -> vervaldatum (17) -> PZN (710), zonder
    // scheidingsteken. Het lot zat dan in het serienummer (Midazolam-hameln:
    // "21 1KNKH7DKNC4528 10 414501 17 270430 710 05918524"). Alleen bij een
    // serienummer, en alleen als na het lot een geldige reeks vaste velden
    // tot het einde volgt: "10" + lot + bijv. (17)datum (710)PZN.
    if ($isSerienummer) {
        $n = strlen($remaining);
        for ($i = 8; $i <= min(20, $n - 11); $i++) {
            if (substr($remaining, $i, 2) !== '10') continue;
            for ($k = $i + 3; $k <= min($i + 22, $n - 8); $k++) {
                if (gs1IsGeldigeStaart(substr($remaining, $k))) return [substr($remaining, 0, $i), $i];
            }
        }
    }
    for ($i = 3; $i <= strlen($remaining) - 8; $i++) {
        if (gs1IsGeldigeStaart(substr($remaining, $i))) return [substr($remaining, 0, $i), $i];
    }
    return [substr($remaining, 0, $maxLen), $maxLen];
}

/**
 * v1.1.22: het GS1-scheidingsteken (FNC1/GS, ASCII 29). Scanners sturen het
 * als toetsenbord vaak anders door; deze vormen betekenen allemaal hetzelfde
 * en komen nooit in een echt GS1-veld voor (geen deel van de GS1-tekenset):
 *  - "|"   de FN1-vervanging die we op de Zebra DS2278 instellen
 *          (handleiding: Set FN1 Substitution Value = 1124);
 *  - "\F"  zo kwam het bij sommige etiketten al binnen (Amplatzer);
 *  - ASCII 29 zelf.
 */
const GS1_SCHEIDING = "\x1D";

function gs1NormaliseerScheidingstekens(string $raw): string {
    return trim(str_replace(['\\F', '|'], GS1_SCHEIDING, $raw), GS1_SCHEIDING . " \t\r\n");
}

/** Geldig GTIN-14: 14 cijfers met een kloppend controlecijfer. */
function gs1GtinControleOk(string $gtin): bool {
    if (strlen($gtin) !== 14 || !ctype_digit($gtin)) return false;
    $som = 0;
    for ($i = 0; $i < 13; $i++) $som += (int) $gtin[$i] * ($i % 2 === 0 ? 3 : 1);
    return (10 - $som % 10) % 10 === (int) $gtin[13];
}

/**
 * Datum JJMMDD voor een datum-AI. Vervaldatums (15/16/17) tussen 2020 en
 * 2049; productie-/verpakdatums (11/13) tussen 2015 en nu. DD=00 mag.
 */
function gs1IsGeldigeDatum(string $d, string $ai): bool {
    if (!preg_match('/^(\d\d)(\d\d)(\d\d)$/', $d, $m)) return false;
    [, $jj, $mm, $dd] = array_map('intval', $m);
    if ($mm < 1 || $mm > 12 || $dd > 31 || ($dd > 0 && !checkdate($mm, $dd, 2000 + $jj))) return false;
    if (in_array($ai, ['11', '13'], true)) return $jj >= 15 && $jj <= (int) date('y');
    return $jj >= 20 && $jj <= 49;
}

/**
 * v1.1.22: is $s een volledige, geldige reeks GS1-velden tot het einde?
 * Eén of meer VASTE velden (datum 11/13/15/16/17 met een echte datum, of
 * een GTIN 01/02 met kloppend controlecijfer), eventueel gevolgd door
 * precies één variabel veld (10/21/30/240/241/91-99) als allerlaatste.
 * Een variabel veld direct na het lot telt NIET: "21" of "91" komt te vaak
 * toevallig in een echt lotnummer voor (bijv. lot "39017219").
 */
function gs1IsGeldigeStaart(string $s): bool {
    $vast = false;
    while ($s !== '') {
        $ai = substr($s, 0, 2);
        if (in_array($ai, ['11', '13', '15', '16', '17'], true)) {
            if (!gs1IsGeldigeDatum(substr($s, 2, 6), $ai)) return false;
            $s = (string) substr($s, 8);
        } elseif ($ai === '01' || $ai === '02') {
            if (!gs1GtinControleOk(substr($s, 2, 14))) return false;
            $s = (string) substr($s, 16);
        } else {
            // 710-715: nationaal geneesmiddelnummer (bijv. Duitse PZN), v1.1.36.
            return $vast && preg_match('/^(240|241|71[0-5]|10|21|30|9\d)[\x21-\x7E]{1,30}$/', $s) === 1;
        }
        $vast = true;
    }
    return $vast;
}

/**
 * Geeft true terug als er ERGENS in $rawString een letterlijke AI(01)
 * gevolgd door 14 cijfers staat -- d.w.z. een echte GTIN. Gebruikt als
 * poortwachter vóór de AI-herkenningslus in parseGS1Raw() hieronder (zie
 * de uitgebreide toelichting daar): die lus zoekt bewust volgorde-
 * onafhankelijk naar 10/11/17/21/240 op ELKE positie, wat voor een echte
 * GS1-barcode (die in de praktijk altijd met AI(01) begint) geen
 * probleem is, maar een kale, ongeframede numerieke code (een los EAN of
 * lotnummer zonder AI-structuur) kan toevallig zo'n 2-cijferige
 * deelreeks bevatten en dan ten onrechte als AI gelezen worden.
 */
function gs1HeeftGeldigeGtin(string $rawString): bool {
    $grens = strlen($rawString) - 16;
    for ($i = 0; $i <= $grens; $i++) {
        if (substr($rawString, $i, 2) === '01' && ctype_digit(substr($rawString, $i + 2, 14))) {
            return true;
        }
    }
    return false;
}

/**
 * @return array{ean:string, lot:?string, expiry:?string, interneRef:string}
 *         expiry is een 'd-m-Y'-string (zelfde notatie als de oude
 *         Sheets-kolom), zodat de aanroeper zelf naar DATE kan casten.
 */
/**
 * Aan elkaar geplakte scans uit elkaar halen (v1.1.16). Komen twee scans
 * zonder Enter ertussen binnen, dan begint de regel met een kale GS1-code
 * ("01" + 14 cijfers, verder niets) direct gevolgd door weer "01" + 14
 * cijfers. Dat kan niet in één GS1-barcode (AI 01 komt één keer voor), dus
 * het zijn twee scans:
 *  - kale EAN + volledige barcode van hetzelfde product: twee codes op één
 *    etiket = één stuk -> alleen de volledige barcode blijft over;
 *  - twee keer de kale EAN (bijv. 2x lidocaïne of handschoenen), of twee
 *    verschillende producten -> twee regels = twee stuks.
 * Andere regels komen ongewijzigd terug.
 * @return list<string>
 */
function gs1SplitsGeplakteScans(string $line): array {
    $uit = [];
    while (preg_match('/^01(\d{14})(01(\d{14}).*)$/s', $line, $m)) {
        [, $gtin, $rest, $volgendeGtin] = $m;
        // Volledige barcode = na het GTIN volgt echte data (lot/datum), niet
        // nog een geplakte kale code (3x de kale EAN = 3 stuks).
        if ($volgendeGtin === $gtin && strlen($rest) > 16 && !preg_match('/^01\d{14}01\d{14}/', $rest)) {
            $line = $rest; // kale EAN + volledige barcode van hetzelfde etiket
            continue;
        }
        $uit[] = '01' . $gtin;
        $line = $rest;
    }
    $uit[] = $line;
    return $uit;
}

/** gs1SplitsGeplakteScans() over een lijst scanregels. @return list<string> */
function gs1SplitsGeplakteRegels(array $lines): array {
    $uit = [];
    foreach ($lines as $line) {
        foreach (gs1SplitsGeplakteScans(trim((string) $line)) as $deel) $uit[] = $deel;
    }
    return $uit;
}

function parseGS1Raw(?string $rawString): array {
    if (!$rawString) {
        return ['ean' => '', 'lot' => null, 'expiry' => null, 'interneRef' => ''];
    }
    $rawString = trim($rawString);
    $rawString = gs1OntvouwDigitalLink($rawString);
    // Leesbare notatie met haakjes, zie gs1ParseHaakjes().
    $haakjes = gs1ParseHaakjes($rawString);
    if ($haakjes !== null) return $haakjes;

    // Gevonden tijdens een
    // systeembrede controle: zonder deze poortwachter herkende de lus
    // hieronder AI(10)/(17)/(21)/(240) ook in een kale, ongeframede
    // numerieke code (geen GS1-structuur, gewoon een los EAN/serienummer)
    // zodra een toevallige deelreeks daarin op zo'n AI leek -- bv.
    // "12121212121212" (geen GTIN) leverde een compleet VERZONNEN
    // lotnummer "21212121212" op, puur omdat "21" toevallig op positie 1
    // stond. Dat is strikt erger dan "niet herkend": een verzonnen lot
    // is onzichtbaar fout (triggert nooit de ontbrekend-lotnummer-
    // controle, want lot is niet NULL) en zou bovendien -- omdat dezelfde
    // kale tekst altijd dezelfde toevallige deelreeks bevat -- consistent
    // hetzelfde foute lot opleveren bij elke volgende scan, wat het laat
    // lijken op een echt, herhaalbaar resultaat in plaats van een
    // toevalstreffer. In de praktijk begint elke ECHTE GS1-combinatiebarcode
    // in deze app altijd met AI(01) (bevestigd over talloze echte scans
    // dit seizoen) -- zonder een geldige GTIN ergens in de string is er
    // dus nooit een legitieme reden om 10/11/17/21/240 te herkennen, en
    // geven we hier liever een leeg resultaat terug (valt terug op de
    // kale-EAN-afhandeling van de aanroeper, of op "onbekende barcode")
    // dan een geraden waarde.
    if (!gs1HeeftGeldigeGtin($rawString)) {
        return ['ean' => '', 'lot' => null, 'expiry' => null, 'interneRef' => ''];
    }
    // v1.1.22: scheidingstekens herkennen ("|", "\F", ASCII 29).
    $rawString = gs1NormaliseerScheidingstekens($rawString);
    $metScheiding = str_contains($rawString, GS1_SCHEIDING);

    $ean = '';
    $expiry = null;
    $lot = null;
    $serienummer = null;
    $interneRef = '';
    $tweedeProduct = false;
    $pos = 0;
    $len = strlen($rawString);

    // Volgorde-onafhankelijk : loopt door de hele
    // string heen en herkent elke AI-groep waar hij ook staat, i.p.v. een
    // vaste 01->11->17->10->21->240-volgorde te veronderstellen zoals de
    // oude parser deed. Dat maakt het niet meer uit of bijvoorbeeld de
    // batch-/vervaldatumcode vóór of ná de productcode gescand is.
    while ($pos < $len) {
        if ($rawString[$pos] === GS1_SCHEIDING) { $pos++; continue; }
        $naScheiding = $pos > 0 && $rawString[$pos - 1] === GS1_SCHEIDING;
        $ai3 = substr($rawString, $pos, 3);
        // v1.1.23: (241) vult het catalogusnummer net als (240); de eerste wint.
        if (($ai3 === '240' || $ai3 === '241') && $interneRef === '') {
            $pos += 3;
            [$waarde, $gelezen] = gs1LeesVariabeleWaarde(substr($rawString, $pos), $metScheiding);
            $interneRef = trim($waarde);
            $pos += $gelezen;
            continue;
        }

        // v1.1.36: nationaal geneesmiddelnummer (710-715, bijv. Duitse PZN)
        // overslaan, zodat er geen lot of datum uit wordt "gelezen". Alleen
        // na een vervaldatum of lot: dan staat hier echt een veld.
        if (preg_match('/^71[0-5]$/', $ai3) && ($expiry !== null || $lot !== null)) {
            $pos += 3;
            [, $gelezen] = gs1LeesVariabeleWaarde(substr($rawString, $pos), $metScheiding);
            $pos += $gelezen;
            continue;
        }

        $ai2 = substr($rawString, $pos, 2);
        if ($ai2 === '01' && $ean === '') {
            $pos += 2;
            $ean = substr($rawString, $pos, 14);
            $pos += 14;
            continue;
        }
        // v1.1.16: hetzelfde GTIN nog een keer, bijv. eerst de losse
        // EAN-barcode en direct daarna de volledige GS1-barcode van hetzelfde
        // etiket zonder Enter ertussen ("0100884450324004" +
        // "01008844503240041729032910H3554035"). Overslaan; anders schoof
        // de lus één teken op, zag daar "10" en las de rest als lotnummer
        // (lot "08844503240041729032910H3554035", geen vervaldatum).
        if ($ai2 === '01' && $ean !== '' && substr($rawString, $pos + 2, 14) === $ean) {
            $pos += 16;
            continue;
        }
        if ($ai2 === '11') {
            // Productiedatum -- bewust overgeslagen, niet teruggegeven.
            $pos += 2 + 6;
            continue;
        }
        if ($ai2 === '17' && $expiry === null) {
            $pos += 2;
            $dateStr = substr($rawString, $pos, 6);
            if (strlen($dateStr) === 6 && ctype_digit($dateStr)) {
                $expiry = gs1LeesVervaldatum($dateStr);
                $pos += 6;
            }
            continue;
        }
        if ($ai2 === '10' && $lot === null) {
            $pos += 2;
            [$waarde, $gelezen] = gs1LeesVariabeleWaarde(substr($rawString, $pos), $metScheiding);
            $lot = trim($waarde);
            $pos += $gelezen;
            continue;
        }
        if ($ai2 === '21' && $serienummer === null) {
            $pos += 2;
            [$waarde, $gelezen] = gs1LeesVariabeleWaarde(substr($rawString, $pos), $metScheiding, true);
            $serienummer = trim($waarde);
            $pos += $gelezen;
            continue;
        }

        // v1.1.22: een ANDER geldig GTIN = een tweede product dat zonder
        // Enter aan deze scan vastzit. Wat erna komt hoort bij dat product,
        // niet bij dit (gaf eerder lotnummers vol met andermans gegevens).
        if ($ai2 === '01' && $ean !== '' && gs1GtinControleOk(substr($rawString, $pos + 2, 14))) {
            $tweedeProduct = true;
            break;
        }
        // v1.1.22: na een scheidingsteken een veld dat we niet gebruiken
        // (bijv. 30 aantal, 91 interne code): in zijn geheel overslaan tot
        // het volgende scheidingsteken, zodat er niets uit wordt "gelezen".
        if ($naScheiding) {
            $volgende = strpos($rawString, GS1_SCHEIDING, $pos);
            $pos = $volgende === false ? $len : $volgende;
            continue;
        }
        // Geen herkenbare AI op deze positie -- één teken opschuiven i.p.v.
        // vast te lopen, zodat losse ruis (bv. een scheidingsteken dat de
        // scanner toch doorstuurt) de rest van de string niet blokkeert.
        $pos++;
    }

    // AI 10 heeft altijd voorrang op AI 21 als lotnummer, ongeacht in welke
    // volgorde ze in de string stonden (zelfde regel als de oude parser).
    if ($lot === null) {
        $lot = $serienummer;
    }

    // Zonder scheidingsteken kan een vervaldatum ACHTER het lot staan; die
    // werd dan als deel van het lot gelezen (bv. "450033709017310514" =
    // lot "4500337090" + (17) 14-05-2031). Alleen als er nog geen
    // vervaldatum is, het lot op "17" + 6 cijfers eindigt, dat een geldige
    // datum tussen 2020 en 2049 is en er minstens 3 tekens lot overblijven.
    if ($expiry === null && $lot !== null && preg_match('/^(.{3,})17(\d{6})$/', $lot, $m)) {
        $datum = gs1LeesVervaldatum($m[2]);
        if ($datum !== null && (int) substr($m[2], 0, 2) >= 20 && (int) substr($m[2], 0, 2) <= 49) {
            $lot = $m[1];
            $expiry = $datum;
        }
    }

    $lot = gs1PasFabrikantLotRegelToe((string) $ean, $lot ?: null);

    return [
        'ean' => $ean ?: '',
        'lot' => $lot ?: null,
        'expiry' => $expiry ?: null,
        'interneRef' => $interneRef ?: '',
        // v1.1.21: AI 21 apart (ook als het als lot dient), voor de
        // weergave van implantaten/specials. Alleen informatief.
        'serienummer' => $serienummer ?: null,
        // v1.1.22: er zat een ander product (eigen GTIN) aan deze scan vast.
        'tweedeProduct' => $tweedeProduct,
    ];
}

/**
 * Productcode + losse "lot jaar"-code (v1.1.34). Sommige fabrikanten (bijv.
 * Aguettant) zetten geen GS1-codes op de verpakking maar twee tekstcodes:
 * één met het product ("O370056770006 7") en één met lot en alleen het
 * jaar van de vervaldatum ("E1061A0103 2027"). Het scanveld voegt die samen
 * tot "<productcode> | <lot> <jaar>" (scanSamenvoegen() in app.js). De maand
 * staat alleen gedrukt op de verpakking en wordt bij het boeken gevraagd.
 * @return array{product:string, lot:string, jaar:int}|null
 */
function gs1SplitsLotJaarRegel(string $line): ?array {
    if (!preg_match('/^(.+?) \| ([A-Za-z0-9]{4,20}) (20\d{2})$/', trim($line), $m)) return null;
    return ['product' => trim($m[1]), 'lot' => $m[2], 'jaar' => (int) $m[3]];
}

/**
 * Zet de 'd-m-Y'-expiry uit parseGS1Raw() om naar 'Y-m-d' voor MariaDB
 * DATE-kolommen. Losse functie i.p.v. inline overal herhalen.
 */
function gs1ExpiryToSqlDate(?string $expiry): ?string {
    if (!$expiry) return null;
    $parts = explode('-', $expiry);
    if (count($parts) !== 3) return null;
    [$d, $m, $y] = $parts;
    return sprintf('%04d-%02d-%02d', (int) $y, (int) $m, (int) $d);
}
