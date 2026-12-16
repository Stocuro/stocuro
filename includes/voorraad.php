<?php
/**
 * Kern van de voorraadberekening. Vervangt de Voorraad-Status- en
 * Voorraad-Lot-tabbladen (die spreadsheetformules waren, geen
 * brontabellen -- zie migratieplan hoofdstuk 4.5): hier wordt live
 * vanuit transactielog + artikelen berekend, exact dezelfde optel-
 * /aftreklogica als de oude SUMIFS-formules.
 *
 * Twee simplificaties t.o.v. de oude Apps Script-code, mogelijk gemaakt
 * doordat MariaDB typering afdwingt waar Sheets alleen tekst had:
 *  - geen parsePrijs() meer nodig: artikelen.prijs is al DECIMAL.
 *  - geen cleanStatusText()/emoji-strip meer nodig: PHP produceert de
 *    statustekst zelf, kaal, er komt geen sheet-emoji meer aan te pas.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/plekken.php';
// Audit-logging voor markeerBergingAlsBesteld() hieronder.
require_once __DIR__ . '/audit.php';
// ActueleNaam() -- transactieNettoPerLocatie()/voorraadLot()
// hieronder groeperen per locatienaam, dus een oude naam moet eerst naar
// zijn actuele naam opgelost worden, anders splitst een hernoemde locatie
// in twee losse groepen. Zie includes/hernoemingen.php.
require_once __DIR__ . '/hernoemingen.php';
// SpecLabels() hieronder is verplaatst van een hardcoded
// switch naar de database (categorieen/categorie_specs), beheerbaar via
// Stamgegevens -- zie includes/categorieen.php.
require_once __DIR__ . '/categorieen.php';

/**
 * Alle artikelen, geïndexeerd op EAN. Poort van buildArtikelenMap().
 */
/**
 * Alle artikelen per EAN. $metFoto = false (v1.1.12, performance) laat de
 * productfoto's (foto_data, samen enkele MB's) weg voor berekeningen die ze
 * niet tonen; 'foto_data' is dan null.
 */
function artikelenMap(bool $metFoto = true): array {
    static $kolommenZonderFoto = null;
    if ($metFoto) {
        $rows = db()->query('SELECT * FROM artikelen')->fetchAll();
    } else {
        $kolommenZonderFoto ??= implode(', ', array_map(fn($k) => '`' . $k . '`',
            array_values(array_filter(db()->query('SHOW COLUMNS FROM artikelen')->fetchAll(PDO::FETCH_COLUMN), fn($k) => $k !== 'foto_data'))));
        $rows = db()->query('SELECT ' . $kolommenZonderFoto . ', NULL AS foto_data FROM artikelen')->fetchAll();
    }
    $map = [];
    foreach ($rows as $row) {
        $map[$row['ean']] = $row;
    }
    return $map;
}

/**
 * Vaste productvolgorde voor alle productlijsten: Fabrikant, dan
 * Categorie, dan Diameter, dan Lengte, en pas daarna de productnaam. Op naam alleen
 * sorteren werkte niet: de diameter staat in de naam soms vóór en soms
 * na de stentnaam, waardoor gelijke maten ver uit elkaar kwamen te staan.
 *
 * Diameter en lengte komen uit de categorie-eigenschappen (specs:
 * diameter_mm/diameter_inch, lengte_mm/lengte_cm). Het eerste getal telt, zodat ook
 * "2.5 - 3.0" en ".035" gewoon numeriek sorteren. Lege fabrikant/
 * categorie en artikelen zonder diameter/lengte komen achteraan in hun groep.
 * De naam als laatste stap sorteert "natuurlijk" (2 vóór 10).
 *
 * $rijen zijn arrays met minimaal 'ean' (en liefst 'naam'); $artikelen is
 * de artikelenMap() die de aanroeper meestal al heeft. $daarna is een
 * optionele extra vergelijking na de naam (bijv. op locatie).
 */
function sorteerArtikelRijen(array $rijen, ?array $artikelen = null, ?callable $daarna = null): array {
    $artikelen ??= artikelenMap();
    $sleutels = [];
    foreach ($rijen as $rij) {
        $ean = (string) ($rij['ean'] ?? '');
        if (isset($sleutels[$ean])) continue;
        $artikel = $artikelen[$ean] ?? [];
        $specs = !empty($artikel['specs']) ? (json_decode((string) $artikel['specs'], true) ?: []) : [];
        $eersteGetal = function (array $keys) use ($specs): float {
            foreach ($keys as $key) {
                if (isset($specs[$key]) && preg_match('/\d*[.,]?\d+/', (string) $specs[$key], $m)) {
                    return (float) str_replace(',', '.', $m[0]);
                }
            }
            return INF;
        };
        $sleutels[$ean] = [
            'producent' => mb_strtolower(trim((string) ($artikel['producent'] ?? ''))),
            'categorie' => mb_strtolower(trim((string) ($artikel['categorie'] ?? ''))),
            // Merk/productlijn (migratie 049): houdt een productlijn
            // (bijv. alle Mustang-ballonnen) bij elkaar binnen producent+categorie.
            'merk' => mb_strtolower(trim((string) ($artikel['merk'] ?? ''))),
            'diameter' => $eersteGetal(['diameter_mm', 'diameter_inch']),
            // lengte_mm (stent/ballon) of lengte_cm (voerdraad/sheath/
            // catheter/embolisatie) -- binnen één categorie is dat altijd
            // dezelfde eenheid, en categorie gaat hier al aan vooraf.
            'lengte' => $eersteGetal(['lengte_mm', 'lengte_cm']),
            'naam' => (string) ($rij['naam'] ?? $artikel['productnaam'] ?? ''),
        ];
    }
    // Lege tekst achteraan i.p.v. vooraan.
    $tekst = fn(string $a, string $b): int => ($a === '') <=> ($b === '') ?: strcmp($a, $b);
    usort($rijen, function ($a, $b) use ($sleutels, $tekst, $daarna) {
        $ka = $sleutels[(string) ($a['ean'] ?? '')];
        $kb = $sleutels[(string) ($b['ean'] ?? '')];
        return $tekst($ka['producent'], $kb['producent'])
            ?: $tekst($ka['categorie'], $kb['categorie'])
            ?: $tekst($ka['merk'], $kb['merk'])
            ?: $ka['diameter'] <=> $kb['diameter']
            ?: $ka['lengte'] <=> $kb['lengte']
            ?: strnatcasecmp($ka['naam'], $kb['naam'])
            ?: ($daarna ? $daarna($a, $b) : 0);
    });
    return $rijen;
}

// artikelMinMax() en artikelKastlocatie(): zie includes/plekken.php.

/**
 * Moet deze locatie (aan)gevuld worden? Eén plek voor de regel, gebruikt
 * door de voorraadtabel (includes/voorraad_tabel.php) en Bijvullen
 * (getBoodschappenData() hieronder).
 *   - Berging: onder de min (bestelpunt).
 *   - Kamer met min > 0: onder de min (bijv. naalden/spuiten waar de
 *     hele week mee gewerkt wordt -- niet na elk stuk aanvullen).
 *   - Kamer met min = 0: onder de max (par-model, dagelijks bijvullen).
 * Aangevuld wordt altijd tot de max.
 */
/**
 * Migratie 048: is de magazijnvoorraad van dit product onbeperkt (want
 * beheerd door Logistiek)? Alleen als het vinkje op het magazijn aan staat
 * EN het product besteltype Automatisch heeft. Handmatig bestelde
 * producten die het team zelf in het magazijn legt, blijven bijgehouden.
 * $besteltype meegeven als je hem al hebt, anders wordt hij opgezocht.
 */
function magazijnOnbeperkt(string $ean, ?string $besteltype = null): bool {
    if (!logistiekBeheertMagazijn()) return false;
    if ($besteltype === null) {
        $stmt = db()->prepare('SELECT besteltype FROM artikelen WHERE ean = :ean');
        $stmt->execute([':ean' => $ean]);
        $besteltype = (string) $stmt->fetchColumn();
    }
    return str_contains($besteltype, 'Automatisch');
}

/** Idem, maar alleen als $locatie het magazijn is. */
function magazijnOnbeperktOp(string $ean, string $locatie, ?string $besteltype = null): bool {
    return locatieSlotVoorNaam($locatie) === 'berging' && magazijnOnbeperkt($ean, $besteltype);
}

/**
 * Min mag niet boven de max liggen: de min is het punt waarop aangevuld
 * wordt, de max hoeveel er moet liggen. Met min > max (bijv. min 2, max 1)
 * staat een product op "Laag" terwijl er niets aan te vullen of te
 * bestellen valt. Geeft een foutmelding, of null als het klopt.
 */
function minMaxFout(string $locatieNaam, int $min, int $max): ?string {
    if ($min > 0 && $min > $max) {
        return "Min ($min) is groter dan max ($max) bij $locatieNaam. De min is het punt waarop wordt aangevuld, "
            . "de max hoeveel er moet liggen -- verhoog de max of verlaag de min.";
    }
    return null;
}

function locatieHeeftGat(int $huidig, int $min, int $max, bool $isBerging): bool {
    if ($isBerging || $min > 0) return $huidig < $min;
    return $huidig < $max;
}

/**
 * Categorie-specifieke specificaties uit artikelen.specs (JSON) als
 * label/value-paren voor weergave. Poort van getCategorieSpecs().
 *
 * De categorie -> veld-mapping stond
 * hier tot dan toe hardcoded (een switch op substrings zoals 'stent',
 * 'ballon', ...). Dat is nu een database-tabel (categorieen/
 * categorie_specs, zie includes/categorieen.php) die via het nieuwe
 * Stamgegevens-blok "Categorieën & Eigenschappen" bewerkt kan worden,
 * zodat een beheerder zelf nieuwe categorieën en eigenschappen kan
 * toevoegen zonder dat daar een codewijziging voor nodig is. Deze functie
 * behoudt bewust dezelfde naam/signatuur -- alle bestaande aanroepers
 * (includes/artikelen.php: getArtikelEditData(), addArtikel(),
 * getProductDetail()) blijven ongewijzigd werken.
 */
function specLabels(string $categorie): array {
    return specLabelsVoorCategorie($categorie);
}

function getCategorieSpecs(string $categorie, ?string $specsJson): array {
    if (!$specsJson) return [];
    $specs = json_decode($specsJson, true) ?: [];
    $labels = specLabels($categorie);
    $result = [];
    foreach ($labels as $key => $label) {
        if (isset($specs[$key]) && $specs[$key] !== '' && $specs[$key] !== null) {
            $result[] = ['label' => $label, 'value' => $specs[$key]];
        }
    }
    return $result;
}

/**
 * VERLOPEN/SPOEDGEBRUIK/MONITOREN/GELDIG/LANGDURIG op basis van dagen
 * tot vervaldatum. In de oude code vier keer identiek gedupliceerd
 * (getVervaldatumDetail, getLotTracking, getActiecentrumData,
 * getVervaldatumFocus) -- hier één keer.
 */
function classifyVervalStatus(int $daysLeft): string {
    $monthsLeft = $daysLeft / 30.44;
    if ($daysLeft < 0) return 'VERLOPEN';
    if ($monthsLeft < 3) return 'SPOEDGEBRUIK';
    if ($monthsLeft < 12) return 'MONITOREN';
    if ($monthsLeft < 24) return 'GELDIG';
    return 'LANGDURIG';
}

function daysLeftUntil(?string $sqlDate): ?int {
    if (!$sqlDate) return null;
    $today = new DateTime('today');
    $expiry = new DateTime($sqlDate);
    return (int) $today->diff($expiry)->format('%r%a');
}

/**
 * Zet een array vaste, letterlijke transactietype-strings (nooit
 * gebruikersinvoer) om in een kant-en-klare SQL IN(...)-lijst. Gebruikt
 * door transactieNettoPerLocatie()/voorraadLot() hieronder en door
 * includes/taken.php, zodat TRANSACTIETYPES_INKOMEND/_UITGAAND
 * (config/constants.php) de enige plek is waar bepaald wordt welk type
 * de voorraad ophoogt/verlaagt -- een nieuw transactietype toevoegen
 * (zoals 'Telling: overschot'/'Telling: tekort'/'Vervallen')
 * hoeft dan nergens anders meer aangepast te worden.
 */
function sqlInList(array $waarden): string {
    return "'" . implode("','", array_map(fn($v) => str_replace("'", "''", $v), $waarden)) . "'";
}

/**
 * Netto in/uit per EAN+locatie, uit transactielog. Eén query, hierna
 * in PHP tegen elke artikel x locatie-combinatie gelegd -- zelfde
 * aanpak als de oude SUMIFS, maar dan client-side over een kleine array
 * (265 artikelen x 4 locaties is triviaal, geen N+1-risico).
 */
function transactieNettoPerLocatie(): array {
    $rows = db()->query(
        "SELECT ean, locatie,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_INKOMEND) . ") THEN hoeveelheid ELSE 0 END) AS inkomend,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_UITGAAND) . ") THEN hoeveelheid ELSE 0 END) AS uitgaand
         FROM transactielog GROUP BY ean, locatie"
    )->fetchAll();

    // (locatie-hernoemen cascade-bug):
    // GROUP BY hierboven groepeert op de RUWE, ten tijde van elke
    // transactie opgeslagen locatienaam -- na een rename (zie
    // includes/locaties.php::updateLocatieInstelling()/updateLocatieExtra())
    // vormen oude en nieuwe naam anders twee losse sleutels in $map, en
    // voorraadStatus() (die alleen op de HUIDIGE naam opzoekt) zou de
    // oude-naam-rij dan nooit meer vinden. actueleNaam() lost elke ruwe
    // naam op naar zijn huidige naam vóórdat de map gevuld wordt, en de
    // += hieronder merget wat voorheen aparte sleutels waren.
    $map = [];
    foreach ($rows as $r) {
        $locatie = actueleNaam('locatie', $r['locatie']);
        $map[$r['ean']][$locatie] = ($map[$r['ean']][$locatie] ?? 0) + (int) $r['inkomend'] - (int) $r['uitgaand'];
    }
    return $map;
}

/**
 * Zelfde berekening als transactieNettoPerLocatie(), maar voor één EAN --
 * Bij Verbruik Scannen moet het
 * systeem kunnen zien of een product wel/niet voorraad heeft in de
 * gescande ruimte, zonder de hele artikelenlijst te hoeven doorrekenen
 * (dat gebeurt per scanregel, zie includes/transacties.php::
 * verwerkScan()). Geeft locatie -> huidige voorraad terug, alleen voor
 * locaties waar ooit een transactie is geweest (geen 0-rijen voor
 * locaties die dit artikel nog nooit gezien hebben).
 */
function huidigeVoorraadPerLocatie(string $ean, ?string $lot = null): array {
    // v1.1.21: met $lot alleen de voorraad van dat ene lot (of serienummer).
    $stmt = db()->prepare(
        "SELECT locatie,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_INKOMEND) . ") THEN hoeveelheid ELSE 0 END) AS inkomend,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_UITGAAND) . ") THEN hoeveelheid ELSE 0 END) AS uitgaand
         FROM transactielog WHERE ean = :ean" . ($lot !== null ? ' AND lot = :lot' : '') . " GROUP BY locatie"
    );
    $stmt->execute([':ean' => $ean] + ($lot !== null ? [':lot' => $lot] : []));

    // Zelfde actueleNaam()-normalisatie/merge als
    // transactieNettoPerLocatie() hierboven, zelfde reden.
    $result = [];
    foreach ($stmt->fetchAll() as $r) {
        $locatie = actueleNaam('locatie', $r['locatie']);
        $result[$locatie] = ($result[$locatie] ?? 0) + (int) $r['inkomend'] - (int) $r['uitgaand'];
    }
    return $result;
}

/**
 * Voorraad op een scankeuze: een gewone locatie uit $perLocatie
 * (huidigeVoorraadPerLocatie()), of de kast achter een keuze als "Noodbak".
 */
function scanLocatieVoorraad(string $ean, string $locatie, array $perLocatie): int {
    $alias = plekScanAlias($locatie);
    if ($alias !== null) return plekVoorraadInKast($ean, $alias['locatie'], $alias['kastId']);
    return (int) ($perLocatie[$locatie] ?? 0);
}

/**
 * Zelfde berekening als huidigeVoorraadPerLocatie(), maar geschaald naar
 * precies ÉÉN lot (of de lot=NULL-groep) op precies ÉÉN locatie --
 * gebruikt door voorkomNegatieveVoorraad() (includes/transacties.php) om
 * een dreigende negatieve voorraad op het juiste niveau te corrigeren:
 * tegen het specifieke lot zelf als dat bekend is, niet alleen het
 * EAN+locatie-totaal (zie de uitgebreide toelichting daar).
 */
function huidigeVoorraadVoorLot(string $ean, string $locatie, ?string $lot): int {
    // Scankeuze als "Noodbak" (V2 stap 1d): de voorraad van die kast.
    $alias = plekScanAlias($locatie);
    if ($alias !== null) return plekVoorraadInKast($ean, $alias['locatie'], $alias['kastId'], true, $lot);

    $stmt = db()->prepare(
        "SELECT locatie,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_INKOMEND) . ") THEN hoeveelheid ELSE 0 END) AS inkomend,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_UITGAAND) . ") THEN hoeveelheid ELSE 0 END) AS uitgaand
         FROM transactielog WHERE ean = :ean AND " . ($lot === null ? 'lot IS NULL' : 'lot = :lot') . "
         GROUP BY locatie"
    );
    $params = [':ean' => $ean];
    if ($lot !== null) $params[':lot'] = $lot;
    $stmt->execute($params);

    // Zelfde actueleNaam()-normalisatie als huidigeVoorraadPerLocatie()
    // hierboven (locatie-hernoemen cascade).
    $totaal = 0;
    foreach ($stmt->fetchAll() as $r) {
        if (actueleNaam('locatie', $r['locatie']) === $locatie) {
            $totaal += (int) $r['inkomend'] - (int) $r['uitgaand'];
        }
    }
    return $totaal;
}

/**
 * Flat lijst, één rij per artikel x locatie -- het exacte equivalent
 * van de oude Voorraad-Status-sheet. Elke dashboard-functie filtert/
 * groepeert hierop verder, precies zoals de oude code per dashboard
 * apart door de sheet-rijen liep.
 */
function voorraadStatus(): array {
    $artikelen = artikelenMap(false); // foto's niet nodig (v1.1.12)
    $locaties = actieveLocatieNamen(); // één keer, niet per artikel (v1.1.12)
    $netto = transactieNettoPerLocatie();
    $orderStatusMap = openOrderStatusMap();
    $vervangingen = vervangingVoorgangers(); // v1.1.28

    $result = [];
    // (string)-cast hier om dezelfde reden als in includes/telling.php en
    // includes/minmax.php: PHP zet array-sleutels die er als een geheel
    // getal uitzien (en dat doet een EAN, want die is altijd numeriek)
    // stilzwijgend om naar int. Zonder de cast geeft deze foreach een int
    // $ean terug, die via getBergingData()/getBoodschappenData() hieronder
    // uiteindelijk bij upsertOrder(string $ean, ...) terechtkomt -- met
    // declare(strict_types=1) een fatale TypeError ("must be of type
    // string, int given") in plaats van een stille coercion. Gemelde bug:
    // "Markeer als besteld" op Bestellijst Berging crashte hierdoor.
    foreach ($artikelen as $eanRaw => $artikel) {
        $ean = (string) $eanRaw;
        foreach ($locaties as $locatie) {
            // Magazijnvoorraad beheerd door Logistiek (migratie 048): voor
            // Stocuro bestaat hier geen eigen voorraadpunt -- onbeperkt.
            if (magazijnOnbeperktOp($ean, $locatie, (string) $artikel['besteltype'])) continue;

            [$min, $max] = artikelMinMax($artikel, $locatie);
            $huidig = $netto[$ean][$locatie] ?? 0;
            $eigenMin = $min; $eigenMax = $max;
            $kastlocatie = artikelKastlocatie($artikel, $locatie);

            // v1.1.28: vervangt dit artikel een niet-leverbaar artikel, dan
            // vult het ook diens plek aan. De voorraad die van het oude
            // artikel nog ligt telt mee. Zo werken bijvullen, bestellen en
            // overloop zonder aanpassing.
            // v1.1.32: samen gelden de HOOGSTE min/max (eigen of die van de
            // oude artikelen), niet de som: heeft de vervanger dezelfde
            // min/max gekregen als het oude artikel, dan verdubbelt de plek
            // niet. min/max hier = dat doel min de oude voorraad.
            $vervangtVoor = [];
            $oudMin = 0; $oudMax = 0; $oudHuidig = 0;
            foreach ($vervangingen[$ean] ?? [] as $oudEan) {
                $oud = $artikelen[$oudEan] ?? null;
                if ($oud === null) continue;
                [$oMin, $oMax] = artikelMinMax($oud, $locatie);
                $oHuidig = (int) ($netto[$oudEan][$locatie] ?? 0);
                if ($oMin === 0 && $oMax === 0) continue;
                $oudMin += $oMin; $oudMax += $oMax; $oudHuidig += max(0, $oHuidig);
                if ($kastlocatie === '') $kastlocatie = artikelKastlocatie($oud, $locatie);
                $vervangtVoor[] = ['ean' => (string) $oudEan, 'naam' => $oud['productnaam'], 'huidig' => $oHuidig, 'min' => $oMin, 'max' => $oMax];
            }
            $huidigSamen = $huidig; $minSamen = $min; $maxSamen = $max;
            if ($vervangtVoor) {
                $minSamen = max($eigenMin, $oudMin);
                $maxSamen = max($eigenMax, $oudMax);
                $huidigSamen = $huidig + $oudHuidig;
                $min = max(0, $minSamen - $oudHuidig);
                $max = max(0, $maxSamen - $oudHuidig);
            }

            // Skip alleen als min=0 EN max=0 EN huidig=0 (zelfde regel als getOverzichtData)
            if ($min === 0 && $max === 0 && $huidig === 0) continue;

            // ("als een artikel beneden de
            // voorraad vereiste ligt in een kamer t.o.v. wat er zou moeten
            // liggen, dan is dat Laag -- nu staat er soms OK"): sinds
            // (zie artikelMinMax() hierboven) is $min voor elke
            // kamer altijd 0 door constructie -- alleen Berging heeft een
            // echt ingesteld reorder-minimum. De oude regel hieronder
            // ("$huidig < $min") kon een kamer dus NOOIT als LAAG markeren,
            // ongeacht hoe ver de voorraad onder het vereiste dagvoorraad-
            // niveau (max/par) lag -- die kwam pas als LAAG naar voren zodra
            // hij helemaal LEEG (0) was. Voor kamers (par-systeem) IS max het
            // vereiste niveau, dus daar geldt nu: alles onder max is Laag.
            // Berging behoudt zijn eigen, echte min-drempel ongewijzigd.
            $status = voorraadStatusLabel($huidig, $min, $max);
            // v1.1.28: met vervanging telt de status voor beide artikelen samen.
            if ($vervangtVoor) $status = voorraadStatusLabel($huidigSamen, $minSamen, $maxSamen);

            $prijs = (float) $artikel['prijs'];

            $result[] = [
                'ean' => $ean,
                'naam' => $artikel['productnaam'],
                'locatie' => $locatie,
                'huidig' => $huidig,
                'min' => $min,
                'max' => $max,
                'voorraadStatus' => $status,
                'orderStatus' => $orderStatusMap[$ean] ?? '',
                'kastlocatie' => $kastlocatie,
                'besteltype' => $artikel['besteltype'],
                'prijs' => $prijs,
                'waarde' => $huidig * $prijs,
                // Alleen gezet als dit artikel ook in een
                // doosverpakking geleverd wordt (zie rondAfOpDoos()) --
                // anders null, wat rondAfOpDoos() als "geen doos" leest.
                'eenhedenPerDoos' => !empty($artikel['eenheden_per_doos']) ? (int) $artikel['eenheden_per_doos'] : null,
                // Meegeven zodat afgeleide bestel-adviesschermen
                // (getBergingData()/getBoodschappenData() hieronder,
                // getMinMaxAdviesOverzicht() in includes/minmax.php) een
                // niet-Actief artikel kunnen overslaan, zonder dat deze
                // functie zelf iets filtert -- gewone voorraadweergaven
                // (Overzicht, productdetailpagina) tonen fysieke voorraad
                // van een niet-Actief artikel gewoon door, dat verandert hier
                // niet.
                'status' => $artikel['status'] ?? 'Actief',
                // v1.1.28: vervanging. min/max hierboven zijn inclusief het
                // tekort van de vervangen artikelen; eigenMin/eigenMax zijn
                // die van dit artikel zelf.
                'vervangtVoor' => $vervangtVoor,
                'eigenMin' => $eigenMin,
                'eigenMax' => $eigenMax,
            ];
        }
    }
    return $result;
}

/**
 * Voorraadstatus van één rij (zie voorraadStatus()). Kamers zonder min
 * (par-systeem): alles onder de max is Laag. Met een min (magazijn of een
 * kamer met eigen min, migratie 044): pas Laag onder de min.
 */
function voorraadStatusLabel(int $huidig, int $min, int $max): string {
    if ($huidig === 0) return 'LEEG';
    if ($min > 0) {
        if ($huidig < $min) return 'LAAG';
        if ($max > 0 && $huidig > $max) return 'HOOG';
        return 'OK';
    }
    if ($max > 0) {
        if ($huidig < $max) return 'LAAG';
        if ($huidig > $max) return 'HOOG';
    }
    return 'OK';
}

/**
 * Flat lijst, één rij per ean+lot+vervaldatum+locatie met huidig > 0.
 * Equivalent van de oude Voorraad-Lot-sheet (met status = de kale
 * 30-dagen VERLOPEN/KRITIEK/OK-classificatie van de sheetformule,
 * gebruikt door getProductDetail()). Voor de rijkere 5-staten-
 * classificatie: gebruik classifyVervalStatus() op daysLeft.
 */
function voorraadLot(): array {
    $rows = db()->query(
        "SELECT ean, lot, vervaldatum, locatie,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_INKOMEND) . ") THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_UITGAAND) . ") THEN hoeveelheid ELSE 0 END) AS huidig,
                MAX(productnaam) AS product,
                -- representatieve ruwe
                -- GS1-scanstring voor dit lot, voor het 'Bewerken'-linkje
                -- op de productdetailpagina (zie includes/lot_correcties.php).
                -- Voorkeur voor de Ontvangst-regel (de oorspronkelijke
                -- ontvangstscan is het meest betekenisvolle exemplaar);
                -- valt terug op eender welke andere regel met een
                -- barcode als dit lot nooit als Ontvangst geboekt is
                -- (bijv. alleen via Verplaatsing binnengekomen). Bewust twee
                -- platte MAX()-kolommen i.p.v. één COALESCE(MAX(CASE...),
                -- MAX(...))-expressie -- dat laatste bleek op een productieserver een
                -- HTTP 500 op o.a. api/product_list.php te veroorzaken (gemeld
                -- na v1.58), vermoedelijk een ONLY_FULL_GROUP_BY-verschil
                -- tussen MySQL/MariaDB-versies bij geneste aggregaten in
                -- COALESCE. Twee losse MAX()'en zijn ondubbelzinnige, overal
                -- ondersteunde SQL; de voorkeur-voor-Ontvangst-keuze gebeurt nu
                -- hieronder in PHP i.p.v. in de query.
                MAX(CASE WHEN transactietype = 'Ontvangst' THEN gs1_raw END) AS gs1_raw_ontvangst,
                MAX(gs1_raw) AS gs1_raw_fallback
         FROM transactielog
         -- 'Correctie: negatieve voorraad' (includes/transacties.php::
         -- voorkomNegatieveVoorraad()) met lot=NULL uitgesloten: dat is een
         -- automatische, LOTLOZE bijstelling van het EAN+locatie-totaal
         -- (telt wel mee in TRANSACTIETYPES_INKOMEND, dus in voorraadStatus()/
         -- huidigeVoorraadPerLocatie()), geen echt fysiek lot -- zonder deze
         -- uitsluiting verscheen zo'n correctie hier als een nep 'lot' met
         -- lot=NULL dat voor altijd als 'op voorraad' bleef staan. Een
         -- ECHTE, gebruiker-geïnitieerde kastcontrole-afwijking ('Telling:
         -- overschot'/'Telling: tekort', includes/telling.php) blijft wel
         -- gewoon meedoen, ook met lot=NULL voor een genuinely lotloos
         -- product -- alleen dit ene, specifieke type is uitgesloten, en
         -- dan ook alleen zijn lotloze variant (sinds v1.0.29: zie hieronder).
         --
         -- EEN CORRECTIE MET EEN ECHT LOTNUMMER TELT HIER WEL MEE (sinds
         -- v1.0.29). voorkomNegatieveVoorraad() boekt zo'n correctie nu
         -- tegen het exacte lot dat de boeking veroorzaakte (zie de
         -- uitgebreide toelichting daar) -- die correctie IS de reden dat
         -- dit lot weer op 0 staat, dus die moet juist meegeteld worden in
         -- de 'huidig'-som hieronder. Haar uitsluiten (zoals de lotloze
         -- variant) zou het lot hier weer als TEKORT/negatief laten zien,
         -- precies het probleem dat deze correctie net had opgelost.
         WHERE NOT (transactietype = 'Correctie: negatieve voorraad' AND lot IS NULL)
         GROUP BY ean, lot, vervaldatum, locatie
         -- Extra OR-tak voor een NEGATIEF lot MET een echt lotnummer
         -- (gemeld praktijkprobleem): een EAN kan over twee lotten
         -- verdeeld voorraad hebben waarbij verbruik per ongeluk tegen
         -- het ene lot geboekt wordt terwijl het andere lot de
         -- daadwerkelijke herkomst was (bv. de verkeerde van twee
         -- barcodes op een doos gescand) -- zo'n lot kan dan NEGATIEF
         -- uitkomen terwijl het EAN-totaal (voorraadStatus()/
         -- huidigeVoorraadPerLocatie(), dat over ALLE lotten samen
         -- optelt) prima positief blijft dankzij het andere lot. Met
         -- alleen '> 0' verdween dat negatieve lot hier stilletjes uit
         -- beeld, waardoor de som van de WEL zichtbare lotten voor dat
         -- EAN lager leek dan het echte totaal. Bewust NIET hetzelfde
         -- gedaan voor lot IS NULL: een negatieve lot=NULL-groep is
         -- gewoon het resultaat van voorkomNegatieveVoorraad()'s eigen
         -- correctie op het EAN-totaal (de 'Correctie: negatieve
         -- voorraad'-rij zelf is hierboven al uitgesloten, maar de
         -- ECHTE Verbruik/Vervallen-regel die de aanleiding was, telt
         -- hier ook mee) -- die is al op aggregaatniveau verklaard/
         -- afgehandeld en zou hier alleen als verwarrende, nietszeggende
         -- herhaling verschijnen, geen nieuwe informatie.
         --
         -- Sinds v1.0.29 is dit multi-lot-scenario zelf ook opgelost:
         -- voorkomNegatieveVoorraad() corrigeert nu het EXACTE lot terug
         -- naar 0 (zie hierboven), dus de 'lot IS NOT NULL AND huidig < 0'
         -- tak hoort via de normale boekpaden (Verbruik/Vervallen/
         -- Verplaatsing/Retournering) niet meer bereikt te worden -- blijft
         -- staan als defensief vangnet (bv. een handmatige lot-correctie
         -- elders, of data van vóór deze fix), niet als de normale manier
         -- om dit te ontdekken.
         HAVING huidig > 0 OR (lot IS NOT NULL AND huidig < 0)"
    )->fetchAll();

    // (locatie-hernoemen cascade-bug):
    // de GROUP BY hierboven groepeert nog op de RUWE locatienaam, dus een
    // lot dat deels onder de oude en deels onder de nieuwe naam van
    // dezelfde locatie is geboekt zou hier als twee losse rijen
    // verschijnen (en de oude-naam-rij zou voor altijd de vervangen naam
    // blijven tonen). Voordat de rest van deze functie draait, worden
    // rijen met dezelfde ean+lot+vervaldatum+ACTUELE-locatienaam eerst
    // samengevoegd (huidig opgeteld, gs1_raw-voorkeur zoals in de SQL
    // hierboven maar dan in PHP over de samengevoegde rijen).
    $samengevoegd = [];
    foreach ($rows as $r) {
        $locatie = actueleNaam('locatie', $r['locatie']);
        $sleutel = $r['ean'] . '|' . $r['lot'] . '|' . $r['vervaldatum'] . '|' . $locatie;
        if (!isset($samengevoegd[$sleutel])) {
            $samengevoegd[$sleutel] = [
                'ean' => $r['ean'], 'lot' => $r['lot'], 'vervaldatum' => $r['vervaldatum'],
                'locatie' => $locatie, 'huidig' => 0, 'product' => null,
                'gs1_raw_ontvangst' => null, 'gs1_raw_fallback' => null,
            ];
        }
        $samengevoegd[$sleutel]['huidig'] += (int) $r['huidig'];
        if (!$samengevoegd[$sleutel]['product'] && $r['product']) $samengevoegd[$sleutel]['product'] = $r['product'];
        if (!$samengevoegd[$sleutel]['gs1_raw_ontvangst'] && $r['gs1_raw_ontvangst']) $samengevoegd[$sleutel]['gs1_raw_ontvangst'] = $r['gs1_raw_ontvangst'];
        if (!$samengevoegd[$sleutel]['gs1_raw_fallback'] && $r['gs1_raw_fallback']) $samengevoegd[$sleutel]['gs1_raw_fallback'] = $r['gs1_raw_fallback'];
    }
    // Zelfde '> 0 OR (lot niet-null EN < 0)'-logica als de HAVING
    // hierboven, nu toegepast ná het samenvoegen van hernoemde-locatie-
    // duplicaten (een negatief lot kan over twee van zulke rijen
    // verdeeld zijn).
    $rows = array_values(array_filter($samengevoegd, fn($r) => $r['huidig'] > 0 || ($r['lot'] !== null && $r['huidig'] < 0)));

    $result = [];
    foreach ($rows as $r) {
        $vervaldatum = $r['vervaldatum'];
        $daysLeft = daysLeftUntil($vervaldatum);
        // 'TEKORT' gaat voor op de vervaldatum-gebaseerde status: een lot
        // dat negatief staat is een telfout/data-probleem dat om
        // aandacht vraagt, los van hoe lang het nog geldig zou zijn.
        if ($r['huidig'] < 0) {
            $status = 'TEKORT';
        } else {
            $status = 'OK';
            if ($vervaldatum !== null) {
                if ($daysLeft < 0) $status = 'VERLOPEN';
                elseif ($daysLeft <= 30) $status = 'KRITIEK';
            }
        }
        $result[] = [
            'ean' => $r['ean'],
            // v1.0.82: de actuele productnaam (een product kan na het scannen
            // nog hernoemd zijn, bv. een voorlopige naam uit de inventarisatie);
            // de naam uit de boeking alleen als het product niet meer bestaat.
            'product' => ($huidigeNamen ??= array_map(fn($a) => $a['productnaam'], artikelenMap(false)))[$r['ean']] ?? ($r['product'] ?: 'Onbekend'),
            'lot' => $r['lot'],
            'vervaldatum' => $vervaldatum ? (new DateTime($vervaldatum))->format('d-m-Y') : null,
            'vervaldatum_sql' => $vervaldatum,
            'locatie' => $r['locatie'],
            'huidig' => (int) $r['huidig'],
            'status' => $status,
            'daysLeft' => $daysLeft,
            // Zie toelichting bij de query hierboven -- voorkeur
            // voor de Ontvangst-regel, anders eender welke andere regel met
            // een barcode.
            'gs1_raw' => $r['gs1_raw_ontvangst'] ?: $r['gs1_raw_fallback'],
        ];
    }
    return $result;
}

/**
 * voorraadLot() zonder lotten met status TEKORT (negatieve huidig --
 * zie de uitgebreide toelichting bij voorraadLot() hierboven). Voor elke
 * aanroeper die vervaldatum-/risico-gebaseerde logica toepast op "echte,
 * bruikbare" voorraad (vervalrisico, verplaatsadvies, categorie-/
 * productoverzicht-tellingen, ...): die mogen een tekort-lot nooit
 * meerekenen als bijna-vervallen voorraad, risico-euro's of een
 * "eerstvolgende vervaldatum" -- dat is een boekhoudprobleem, geen
 * fysieke voorraad die kan vervallen. Gevonden tijdens een systeembrede
 * controle na het invoeren van TEKORT in v1.0.24: zonder deze gedeelde
 * helper moest elke aanroeper zelf een `$lot['huidig'] > 0`-check
 * onthouden, met het risico dat een toekomstige, nieuwe aanroeper van
 * voorraadLot() die check net zo makkelijk zou vergeten.
 *
 * Bewust NIET gebruikt door getProductDetail() (productpagina, toont een
 * tekort-lot juist express met zijn eigen status) en
 * getTellingLotArtikelen()/verwerkTelling() (includes/telling.php, die
 * hebben een tekort-lot net nodig om het via een echte kastcontrole weer
 * recht te kunnen zetten) -- die blijven voorraadLot() rechtstreeks
 * aanroepen.
 */
function voorraadLotPositief(): array {
    return array_values(array_filter(voorraadLot(), fn($l) => $l['huidig'] > 0));
}

/**
 * Bepaalt of een scan zonder lotnummer voor dit EAN verdacht is (en dus om
 * een expliciete keuze vraagt bij Ontvangst/Verbruik, zie
 * includes/transacties.php::verwerkScan()) i.p.v. stilzwijgend als "geen
 * lot" geboekt te worden. Gemeld praktijkprobleem: sommige producten
 * hebben naast de GS1-combinatiebarcode (GTIN+lot+vervaldatum) nog een
 * losse, "armere" barcode zonder die gegevens -- scan je die per ongeluk,
 * dan is lot=null vrijwel altijd de verkeerde barcode, niet een bewuste
 * "dit lot is onbekend"-situatie. Maar niet elk product heeft ÜBERHAUPT
 * een lotnummer (geen batchcode op de verpakking) -- daar is lot=null
 * juist altijd correct, en moet nooit gevraagd worden.
 *
 * artikelen.lot_tracking (migratie 041_lot_tracking.sql):
 *  - 'met_lot'     : handmatig bevestigd -- altijd verdacht, ook bij de
 *                    allereerste scan van dit product.
 *  - 'zonder_lot'  : handmatig bevestigd -- nooit verdacht.
 *  - 'nog_aanvullen': voorlopig zonder lot (migratie 050) -- nooit
 *                    verdacht, maar wel een Beheerder-taak.
 *  - 'automatisch' (standaard): afgeleid uit de scangeschiedenis zelf.
 *    Heeft dit EAN al eens een scan MET een echt lotnummer opgeleverd,
 *    dan is een latere scan zonder lot verdacht (waarschijnlijk de
 *    verkeerde barcode gescand); zonder die geschiedenis wordt niets
 *    tegengehouden -- een nieuw, nooit-eerder-gescand product kan dan nog
 *    niet onderscheiden worden van een product dat consequent zonder lot
 *    gescand wordt, vandaar de handmatige override hierboven voor die
 *    allereerste-scan-situatie.
 */
/**
 * Lot altijd verplicht (v1.1.13): product staat handmatig op 'met_lot',
 * bijv. implantaten. Dan neemt Stocuro bij een scan zonder lot nooit een lot
 * aan op basis van vervaldatum (FEFO) of grootste partij, maar vraagt het.
 * Alleen een ondubbelzinnig lot (het enige op de locatie, of al gescand in
 * dezelfde indiening) wordt nog automatisch overgenomen.
 */
function lotAltijdVerplicht(string $ean): bool {
    $stmt = db()->prepare('SELECT lot_tracking FROM artikelen WHERE ean = :ean');
    $stmt->execute([':ean' => $ean]);
    return $stmt->fetchColumn() === 'met_lot';
}

/**
 * Lot via de doos (v1.1.17, migratie 069): het losse stuk heeft geen lot of
 * vervaldatum, de doos wel. Ontvangst: de doos scannen (doos-EAN, lot +
 * datum, zoveel stuks). Een los stuk scannen geeft geen foutsignaal; bij
 * afboeken neemt Stocuro eerst de voorraad zonder lot op de locatie
 * (v1.1.38), daarna het enige of oudste lot (losLottenOp()). Een los stuk
 * ontvangen zonder lot wordt zonder lot geboekt, zonder vraag.
 */
function lotViaDoos(string $ean): bool {
    $stmt = db()->prepare('SELECT lot_tracking FROM artikelen WHERE ean = :ean');
    $stmt->execute([':ean' => $ean]);
    return $stmt->fetchColumn() === 'via_doos';
}

function isLotVerwacht(string $ean): bool {
    $stmt = db()->prepare('SELECT lot_tracking FROM artikelen WHERE ean = :ean');
    $stmt->execute([':ean' => $ean]);
    $tracking = $stmt->fetchColumn();

    // 'via_doos' (v1.1.17): het lot bestaat wel (van de doos), dus bij een
    // scan zonder lot wordt het opgelost (enige lot / oudste lot). Alleen het
    // foutsignaal bij een los stuk vervalt, zie lotViaDoos().
    if ($tracking === 'met_lot' || $tracking === 'via_doos') return true;
    if ($tracking === 'zonder_lot' || $tracking === 'nog_aanvullen') return false;

    $histStmt = db()->prepare('SELECT 1 FROM transactielog WHERE ean = :ean AND lot IS NOT NULL LIMIT 1');
    $histStmt->execute([':ean' => $ean]);
    return (bool) $histStmt->fetchColumn();
}

/**
 * Lotten die nu op voorraad staan voor één EAN op één locatie -- gebruikt
 * om bij Verbruik Scannen een ontbrekend lotnummer (zie isLotVerwacht()
 * hierboven) op te lossen zonder de gebruiker te laten gokken: staat er
 * precies één lot, dan is dat ondubbelzinnig het juiste (zie
 * includes/transacties.php::verwerkScan()); staan er nul of meerdere, dan
 * moet er een keuze gemaakt worden. Hergebruikt voorraadLot() (inclusief
 * de locatie-hernoemen-samenvoeglogica daarin) i.p.v. een eigen losse
 * query -- dit pad wordt alleen bereikt bij een ontbrekend lotnummer, dus
 * de iets hogere kost van een systeembrede berekening speelt hier niet op.
 *
 * @return list<array{lot:string, vervaldatum:?string, vervaldatum_sql:?string, aantal:int}>
 */
function lotenOpVoorraadVoorEanLocatie(string $ean, string $locatie): array {
    $resultaat = [];
    // Scankeuze als "Noodbak" (V2 stap 1d): de lotten in die kast.
    $alias = plekScanAlias($locatie);
    if ($alias !== null) {
        foreach (plekKastVoorraadPerLot($alias['locatie'], $alias['kast']) as $r) {
            if ($r['ean'] !== $ean || $r['lot'] === null || $r['lot'] === '' || $r['huidig'] <= 0) continue;
            $resultaat[] = ['lot' => $r['lot'], 'vervaldatum' => $r['vervaldatum_sql'] ? (new DateTime($r['vervaldatum_sql']))->format('d-m-Y') : null,
                'vervaldatum_sql' => $r['vervaldatum_sql'], 'aantal' => $r['huidig']];
        }
        return $resultaat;
    }
    foreach (voorraadLot() as $r) {
        // huidig > 0 is sinds v1.0.24 niet meer gegarandeerd door
        // voorraadLot() zelf (die geeft nu ook een lot met status
        // TEKORT terug, huidig < 0, zie de uitgebreide toelichting
        // daar) -- hier expliciet uitsluiten: een lot dat al als
        // tekort gemarkeerd staat mag nooit als (automatisch te kiezen
        // of voor te stellen) kandidaat voor nog méér verbruik gelden.
        if ($r['ean'] === $ean && $r['locatie'] === $locatie && $r['lot'] !== null && $r['lot'] !== '' && $r['huidig'] > 0) {
            $resultaat[] = [
                'lot' => $r['lot'], 'vervaldatum' => $r['vervaldatum'],
                'vervaldatum_sql' => $r['vervaldatum_sql'], 'aantal' => $r['huidig'],
            ];
        }
    }
    return $resultaat;
}

/**
 * Voorraad ZONDER lot voor één EAN op één locatie (v1.1.38), per
 * vervaldatum: eerst de partijen met een vervaldatum (oudste eerst), dan
 * die zonder. Gebruikt bij "Lot via de doos": een los stuk zonder lot gaat
 * eerst van deze voorraad af, zie losLottenOp() in includes/transacties.php.
 * Zelfde bronnen als lotenOpVoorraadVoorEanLocatie() (Noodbak-alias en
 * voorraadLot()).
 *
 * @return list<array{vervaldatum_sql:?string, aantal:int}>
 */
function voorraadZonderLotVoorEanLocatie(string $ean, string $locatie): array {
    $alias = plekScanAlias($locatie);
    $rijen = $alias !== null
        ? plekKastVoorraadPerLot($alias['locatie'], $alias['kast'])
        : array_filter(voorraadLot(), fn($r) => $r['locatie'] === $locatie);
    $perDatum = [];
    foreach ($rijen as $r) {
        if ((string) $r['ean'] !== $ean || ($r['lot'] !== null && $r['lot'] !== '') || (int) $r['huidig'] <= 0) continue;
        $d = $r['vervaldatum_sql'] ?: null;
        $perDatum[$d ?? ''] = ['vervaldatum_sql' => $d, 'aantal' => ($perDatum[$d ?? '']['aantal'] ?? 0) + (int) $r['huidig']];
    }
    $uit = array_values($perDatum);
    usort($uit, fn($a, $b) => ($a['vervaldatum_sql'] === null) <=> ($b['vervaldatum_sql'] === null) ?: strcmp((string) $a['vervaldatum_sql'], (string) $b['vervaldatum_sql']));
    return $uit;
}

/**
 * FEFO ("first expiry, first out"): kiest uit een lijst lotten (zelfde
 * vorm als lotenOpVoorraadVoorEanLocatie() hierboven) het lot dat het
 * eerst vervalt -- de gangbare, verwachte voorraadrotatie, en daarmee de
 * "meest voor de hand liggende" keuze als een Verbruik-scan geen
 * lotnummer opleverde maar er WEL meerdere lotten op voorraad staan (zie
 * verwerkScan() in includes/transacties.php: dit maakt een blokkerende
 * keuzevraag overbodig in het meest voorkomende geval).
 *
 * Alleen lotten MET een vervaldatum komen in aanmerking -- zonder een
 * enkele vervaldatum in $lotenHier is er geen FEFO-signaal om op te
 * varen, en geeft deze functie null terug (de aanroeper valt dan terug
 * op de blokkerende keuzevraag, in plaats van willekeurig te gokken).
 *
 * @param list<array{lot:string, vervaldatum:?string, vervaldatum_sql:?string, aantal:int}> $lotenHier
 */
function fefoKiesLot(array $lotenHier): ?array {
    $metVervaldatum = array_values(array_filter($lotenHier, fn($l) => $l['vervaldatum_sql'] !== null));
    if (empty($metVervaldatum)) return null;

    usort($metVervaldatum, fn($a, $b) => strcmp($a['vervaldatum_sql'], $b['vervaldatum_sql']));
    return $metVervaldatum[0];
}

// =====================================================================
// DASHBOARD: OVERZICHT — poort van getOverzichtData()
// =====================================================================
/** Opgeslagen productfoto als data-URI, of null (v1.0.76, voor de overzichten). */
function artikelFotoUri(array $artikel): ?string {
    return !empty($artikel['foto_data'])
        ? 'data:' . ($artikel['foto_mime'] ?: 'image/jpeg') . ';base64,' . base64_encode($artikel['foto_data'])
        : null;
}

function getOverzichtData(): array {
    $result = [];
    $artikelen = artikelenMap();
    foreach (voorraadStatus() as $row) {
        $result[$row['locatie']][] = [
            'ean' => $row['ean'], 'naam' => $row['naam'], 'huidig' => $row['huidig'],
            'min' => $row['min'], 'max' => $row['max'], 'voorraadStatus' => $row['voorraadStatus'],
            'orderStatus' => $row['orderStatus'], 'kastlocatie' => $row['kastlocatie'],
            'besteltype' => $row['besteltype'],
            'foto' => artikelFotoUri($artikelen[$row['ean']] ?? []),
            'prijs' => $row['prijs'], 'waarde' => $row['waarde'],
        ];
    }
    return $result;
}

// (De vroegere "Stock on Hand"-functie hier is vervallen -- het Overview-
// scherm (app.js::renderOverzicht) heeft nu een client-side "hide empty
// stock"-schakelaar over dezelfde getOverzichtData(), dus een apart
// server-eindpunt met bijna identieke logica was overbodig geworden.)

/**
 * Rondt een benodigd aantal stuks naar boven af op een heel aantal dozen
 * (sommige producten worden per doos
 * van bijv. 5 of 10 stuks bij de leverancier besteld, ook al wordt de
 * inhoud na ontvangst per los stuk verplaatst/verbruikt -- zie
 * includes/transacties.php::lookupArtikelen()). Puur een weergave-/
 * afrondingslaag bovenop het al berekende "stuks nodig"-aantal: de
 * orders-tabel zelf blijft altijd in stuks, ongeacht deze afronding --
 * bij ontvangst wordt de doos immers gewoon als zoveel stuks geboekt.
 *
 * Zonder doosverpakking (eenhedenPerDoos null, 0 of 1) blijft het aantal
 * ongewijzigd en is 'dozen' null, zodat de UI dan gewoon de kale
 * stuks-waarde toont zoals voorheen.
 *
 * @return array{stuks:int, dozen:?int}
 */
function rondAfOpDoos(int $stuksNodig, ?int $eenhedenPerDoos): array {
    if ($stuksNodig <= 0 || !$eenhedenPerDoos || $eenhedenPerDoos < 2) {
        return ['stuks' => $stuksNodig, 'dozen' => null];
    }
    $dozen = (int) ceil($stuksNodig / $eenhedenPerDoos);
    return ['stuks' => $dozen * $eenhedenPerDoos, 'dozen' => $dozen];
}

/**
 * Bijvullen in hele dozen (v1.1.15). Anders dan bij bestellen (rondAfOpDoos(),
 * naar boven) wordt hier naar BENEDEN afgerond: wat je uit de berging pakt
 * mag de kast niet boven de max brengen. Staat het product op de bijvullijst,
 * dan is het advies wel altijd minstens 1 doos.
 *
 * Voorbeeld min 5 / max 10 / doos 5: bij 4 stuks tekort 6 -> 1 doos (5),
 * bij 0 stuks tekort 10 -> 2 dozen (10).
 *
 * Zonder doosverpakking blijft het tekort in stuks en is 'dozen' null.
 *
 * @return array{stuks:int, dozen:?int}
 */
function rondBijvullenAfOpDoos(int $tekort, ?int $eenhedenPerDoos): array {
    if ($tekort <= 0 || !$eenhedenPerDoos || $eenhedenPerDoos < 2) {
        return ['stuks' => $tekort, 'dozen' => null];
    }
    $dozen = max(1, intdiv($tekort, $eenhedenPerDoos));
    return ['stuks' => $dozen * $eenhedenPerDoos, 'dozen' => $dozen];
}

// =====================================================================
// DASHBOARD: BERGING / BESTELLIJST LOGISTIEK — poort van getBergingData().
// Sinds kamers geen eigen minimum meer
// hebben (ze worden gegarandeerd dezelfde dag tot hun maximum bijgevuld
// vanuit Berging, zie includes/minmax.php en artikelMinMax() hierboven),
// kan "is er ergens een tekort" niet langer over elke locatie heen
// gescand worden -- kamers zitten per definitie nooit "onder hun
// minimum" (dat bestaat niet meer voor ze). De enige locatie waar een
// reorder-drempel nog een echte betekenis heeft is Berging zelf: dat is
// de enige plek die op een externe leverancier wacht, en Bergings eigen
// 'min' is al berekend op basis van het systeembrede verbruik (inclusief
// wat er naar de kamers toe verplaatst wordt, zie
// includes/minmax.php::vraagPerEanLocatieWeek()). De trigger is dus nu
// simpelweg: zit Berging zelf onder haar eigen minimum?
// De bestelHOEVEELHEID blijft wel de optelsom van het volledige maximum
// over ALLE Automatisch-besteltype locaties (elke kamer + Berging zelf)
// min wat er in totaal al is en al onderweg is -- zodat een bestelling,
// als die geplaatst wordt, ook meteen genoeg is om de kamers weer vol te
// krijgen, niet alleen Bergings eigen plank.
// 'Handmatig'-besteltype artikelen horen hier niet bij (die lopen puur via
// de aparte "Te bestellen (Handmatig)"-lijst, getBestellersData()
// hieronder) -- deze lijst is uitsluitend voor wat Logistiek voor je
// bestelt.
// producent/artikelref erbij (uit artikelenMap(), niet in voorraadStatus()
// zelf) omdat dat is wat je nodig hebt om daadwerkelijk te bestellen.
// =====================================================================
function getBergingData(): array {
    // Logistiek beheert het magazijn voor alle Automatisch-producten
    // (migratie 048) en bestelt die dus zelf -- deze lijst is dan leeg.
    if (logistiekBeheertMagazijn()) return [];
    $artikelen = artikelenMap();
    // Een artikel dat al in bestelling
    // staat hoeft niet nogmaals in zijn volle behoefte getoond te worden
    // -- alleen het restant boven wat al onderweg is (bijv. omdat er
    // tijdens de wachttijd extra is verbruikt) is nog relevant.
    $resterendOnderweg = openOrderResterendPerEan();
    $statusRijen = voorraadStatus();

    // Eerste doorloop: totaal max en totaal aanwezig per ean, opgeteld
    // over ELKE locatie (niet alleen Berging) -- alleen Automatisch-
    // besteltype, alleen Actieve artikelen. Los daarvan: zit Bergings
    // EIGEN rij onder haar eigen minimum (het enige echte reorder-signaal,
    // zie de toelichting hierboven).
    $totaalMaxPerEan = [];
    $totaalHuidigPerEan = [];
    $heeftTekortPerEan = [];
    foreach ($statusRijen as $row) {
        if (($row['status'] ?? 'Actief') !== 'Actief') continue;
        if (!str_contains((string) $row['besteltype'], 'Automatisch')) continue;
        $ean = $row['ean'];
        $totaalMaxPerEan[$ean] = ($totaalMaxPerEan[$ean] ?? 0) + $row['max'];
        $totaalHuidigPerEan[$ean] = ($totaalHuidigPerEan[$ean] ?? 0) + $row['huidig'];
        if (locatieSlotVoorNaam($row['locatie']) === 'berging' && $row['huidig'] < $row['min']) {
            $heeftTekortPerEan[$ean] = true;
        }
    }

    $result = [];
    foreach ($statusRijen as $row) {
        if (locatieSlotVoorNaam($row['locatie']) !== 'berging') continue;
        // Een niet-Actief artikel
        // (Niet leverbaar / Niet meer in gebruik) hoort niet op de
        // bestellijst -- daar kun je toch niets mee bij Logistiek.
        if (($row['status'] ?? 'Actief') !== 'Actief') continue;
        if (!str_contains((string) $row['besteltype'], 'Automatisch')) continue;
        // Berging zit niet onder haar eigen minimum -- niets te bestellen,
        // ook niet als het systeem-brede totaal toevallig niet 100% vol is.
        if (empty($heeftTekortPerEan[$row['ean']])) continue;

        $ean = $row['ean'];
        $artikel = $artikelen[$ean] ?? [];
        $totaalMax = $totaalMaxPerEan[$ean] ?? 0;
        $totaalHuidig = $totaalHuidigPerEan[$ean] ?? 0;
        $bruteNodig = max(0, $totaalMax - $totaalHuidig);
        $onderweg = $resterendOnderweg[$ean] ?? 0;
        $stuksResterend = max(0, $bruteNodig - $onderweg);
        // Volledig gedekt door wat al onderweg is -- niets meer te doen,
        // dus niet tonen (dat was voorheen wel het geval).
        if ($stuksResterend <= 0) continue;

        // Berging bestelt altijd bij de externe leverancier (zie
        // includes/minmax.php), dus 'nodig' wordt hier afgerond op hele
        // dozen als dit artikel een doosverpakking heeft (zie
        // includes/voorraad.php::rondAfOpDoos()).
        $afgerond = rondAfOpDoos($stuksResterend, $row['eenhedenPerDoos'] ?? null);
        $result[] = [
            // 'huidig'/'max' zijn bewust de som over ALLE locaties (zie
            // toelichting hierboven), niet Bergings eigen fysieke
            // Voorraad/max -- zodat je in één oogopslag
            // ziet hoeveel er in het hele systeem aanwezig/maximaal is, niet
            // alleen wat er toevallig in Berging zelf staat.
            'ean' => $ean, 'naam' => $row['naam'], 'huidig' => $totaalHuidig,
            'min' => $row['min'], 'max' => $totaalMax, 'nodig' => $afgerond['stuks'], 'dozenNodig' => $afgerond['dozen'],
            'voorraadStatus' => $row['voorraadStatus'], 'orderStatus' => $row['orderStatus'] ?: '-',
            'besteltype' => $row['besteltype'],
            'producent' => $artikel['producent'] ?? '',
            'artikelref' => $artikel['artikelref'] ?? '',
            // De Berging-bestellijst
            // toont voortaan een barcode van de interne logistiekcode
            // (voor een eigen schaplabel) i.p.v. de GS1-EAN -- die laatste
            // is de leverancierscode, niet iets wat op een intern
            // schaplabel hoort. Kan leeg zijn (optioneel veld); de
            // frontend toont dan een "geen code ingesteld"-melding i.p.v.
            // een barcode, zie renderBerging() in assets/js/app.js.
            'logistiekCode' => $artikel['logistiek_code'] ?? null,
        ];
    }
    return $result;
}

/**
 * Markeert de huidige Berging-bestellijst als besteld: één order per
 * artikel via upsertOrder() (includes/
 * orders.php), kanaal 'Berging-bestellijst' zodat je in de order-
 * geschiedenis kunt zien dat dit via deze lijst liep. Zodra Logistiek
 * levert, komt het gewoon binnen via de normale Ontvangst-scan (FIFO,
 * updateOrdersWithFIFO()) -- er is niets nieuws nodig aan de
 * ontvangstkant, dit hergebruikt het BESTAANDE orders-mechanisme.
 *
 * Bewust een SEPARATE actie van het printen/exporteren (zie renderBerging()
 * in assets/js/app.js) -- printen/bekijken mag geen bijwerkingen hebben,
 * je moet apart op "Markeer als besteld" klikken.
 *
 * GetBergingData() zelf trekt nu al af wat er al onderweg
 * is (openOrderResterendPerEan(), includes/orders.php) -- 'nodig' hier is
 * dus altijd al het RESTANT, nooit meer de volledige (bruto) behoefte.
 * Een item met een openstaande order kan dus best in de lijst staan (als
 * er tijdens de wachttijd extra is verbruikt) en dat restant moet dan
 * ook echt besteld worden; upsertOrder() maakt daar altijd een NIEUWE,
 * losse orderrij voor aan (zie de bijgewerkte docblock bij upsertOrder(),
 * na een gemelde bug: orders werden voorheen ten onrechte samengevoegd
 * met een al openstaande order voor hetzelfde EAN, waardoor niet meer te
 * zien was welk aantal op welk moment was besteld). Er is dus geen aparte
 * "sla over als al in bestelling"-check meer nodig, dat zou nu juist een
 * reëel restant negeren.
 */
function markeerBergingAlsBesteld(?string $gebruikerNaam = null): array {
    $lijst = getBergingData();
    $gemarkeerd = 0;
    $overgeslagen = 0;

    foreach ($lijst as $item) {
        if ($item['nodig'] <= 0) {
            $overgeslagen++;
            continue;
        }

        upsertOrder($item['ean'], (int) $item['nodig'], $gebruikerNaam ?? 'Onbekend', 'Berging-bestellijst', '');
        $gemarkeerd++;
    }

    if ($gebruikerNaam !== null && $gemarkeerd > 0) {
        logAudit($gebruikerNaam, 'berging_gemarkeerd_besteld', 'berging', '-', "aantal_artikelen=$gemarkeerd, overgeslagen=$overgeslagen");
    }

    return ['success' => true, 'aantalGemarkeerd' => $gemarkeerd, 'aantalOvergeslagen' => $overgeslagen];
}

// =====================================================================
// DASHBOARD: BIJVULLEN (voorheen "Boodschappenlijst") — poort van
// GetBoodschappenData(). Dit scherm
// heette Boodschappenlijst en toonde zowel interne bijvul-items
// (Automatisch besteltype, vanuit Berging) als externe bestel-items
// (Handmatig besteltype) door elkaar -- dat laatste dupliceerde het
// aparte "Te bestellen (Handmatig)"-scherm (getBestellersData()
// hieronder). Nu alleen nog de bijvul-kant, vandaar de naam "Bijvullen":
// een eenvoudige lijst van wat er DAADWERKELIJK vanuit Berging kan worden
// bijgevuld. Twee aanvullende filters t.o.v. voorheen:
//   - alleen Automatisch-besteltype items (Handmatig hoort nu uitsluitend
//     bij "Te bestellen");
//   - alleen items waar Berging ook echt voorraad van heeft -- staat er
//     niets in Berging, dan kan er ook niets bijgevuld worden, dus is het
//     tonen ervan hier alleen maar ruis (de gebruiker kan er toch niets
//     mee op dit scherm).
// =====================================================================
function getBoodschappenData(): array {
    $status = voorraadStatus();

    // bergingHuidig (en de kast in het magazijn) per EAN opzoeken
    $bergingPerEan = [];
    $bergingKast = [];
    foreach ($status as $row) {
        if (locatieSlotVoorNaam($row['locatie']) === 'berging') {
            $bergingPerEan[$row['ean']] = $row['huidig'];
            $bergingKast[$row['ean']] = (string) ($row['kastlocatie'] ?? '');
        }
    }

    $locatiesBestelling = actieveLocatieNamenBestelling();
    $result = [];
    foreach ($locatiesBestelling as $loc) $result[$loc] = [];

    foreach ($status as $row) {
        if (!in_array($row['locatie'], $locatiesBestelling, true)) continue;
        if (!locatieHeeftGat((int) $row['huidig'], (int) $row['min'], (int) $row['max'], false)) continue;
        // Zelfde uitsluiting als getBergingData() hierboven.
        if (($row['status'] ?? 'Actief') !== 'Actief') continue;
        // v1.1.25: ook Handmatig (stents, katheters): het magazijn is
        // overloop, de locaties worden er tot hun max uit bijgevuld. Het
        // bestellen zelf blijft bij getBestellersData(). Eenmalig niet.
        $handmatig = str_contains((string) $row['besteltype'], 'Handmatig');
        if (!$handmatig && !str_contains((string) $row['besteltype'], 'Automatisch')) continue;

        $onbeperkt = magazijnOnbeperkt((string) $row['ean'], (string) $row['besteltype']);
        $bergingHuidig = $onbeperkt ? null : ($bergingPerEan[$row['ean']] ?? 0);
        // Niets in Berging = niets bij te vullen = niet tonen -- behalve als
        // Logistiek het magazijn beheert (onbeperkt, migratie 048).
        if (!$onbeperkt && $bergingHuidig <= 0) continue;

        // v1.1.15: in hele dozen, zie rondBijvullenAfOpDoos().
        $bijvul = rondBijvullenAfOpDoos($row['max'] - $row['huidig'], $row['eenhedenPerDoos'] ?? null);
        // Handmatig: niet meer pakken dan er in het magazijn ligt; de rest
        // moet besteld worden (zie Bestellen).
        $tekort = 0;
        if ($handmatig && $bergingHuidig !== null && $bijvul['stuks'] > $bergingHuidig) {
            $tekort = $bijvul['stuks'] - $bergingHuidig;
            $bijvul = ['stuks' => $bergingHuidig, 'dozen' => null];
        }

        $result[$row['locatie']][] = [
            'ean' => $row['ean'], 'naam' => $row['naam'], 'huidig' => $row['huidig'], 'max' => (int) $row['max'],
            'hoeveel' => $bijvul['stuks'], 'dozen' => $bijvul['dozen'], 'bergingHuidig' => $bergingHuidig,
            'besteltype' => $row['besteltype'], 'kastHier' => (string) ($row['kastlocatie'] ?? ''),
            'kastMagazijn' => $bergingKast[$row['ean']] ?? '', 'nogBestellen' => $tekort,
        ];
    }
    return $result;
}

// =====================================================================
// DASHBOARD: VOORRAADWAARDE — poort van getVoorraadWaarde()
// =====================================================================
function getVoorraadWaarde(): array {
    $perLocatie = [];
    $perCategorie = [];
    $totaalAlles = 0.0;
    $artikelen = artikelenMap();

    foreach (voorraadStatus() as $row) {
        if ($row['huidig'] === 0) continue;
        $categorie = $artikelen[$row['ean']]['categorie'] ?? 'Onbekend';

        $perLocatie[$row['locatie']] ??= ['waarde' => 0, 'aantalStuks' => 0, 'aantalArtikelen' => 0];
        $perLocatie[$row['locatie']]['waarde'] += $row['waarde'];
        $perLocatie[$row['locatie']]['aantalStuks'] += $row['huidig'];
        $perLocatie[$row['locatie']]['aantalArtikelen'] += 1;

        $perCategorie[$categorie] ??= ['waarde' => 0, 'aantalStuks' => 0, 'aantalArtikelen' => 0];
        $perCategorie[$categorie]['waarde'] += $row['waarde'];
        $perCategorie[$categorie]['aantalStuks'] += $row['huidig'];
        $perCategorie[$categorie]['aantalArtikelen'] += 1;

        $totaalAlles += $row['waarde'];
    }

    return ['perLocatie' => $perLocatie, 'perCategorie' => $perCategorie, 'totaalAlles' => $totaalAlles];
}

// =====================================================================
// DASHBOARD: VERVALDATUM DETAIL — poort van getVervaldatumDetail()
// =====================================================================
function getVervaldatumDetail(): array {
    $result = [];
    foreach (voorraadLot() as $lot) {
        if ($lot['vervaldatum_sql'] === null) continue;
        $monthsLeft = round($lot['daysLeft'] / 30.44, 1);
        $result[] = [
            'ean' => $lot['ean'], 'product' => $lot['product'], 'lot' => $lot['lot'],
            'locatie' => $lot['locatie'], 'huidig' => $lot['huidig'], 'vervaldatum' => $lot['vervaldatum'],
            'daysLeft' => $lot['daysLeft'], 'monthsLeft' => $monthsLeft,
            // Gevonden tijdens een systeembrede controle na v1.0.24: een
            // TEKORT-lot (negatieve huidig) heeft hier vroeger gewoon zijn
            // dagen-gebaseerde status herberekend gekregen (vaak 'OK'),
            // wat het tekort compleet verborg op precies het scherm
            // ("Vervaldatums & Lotbeheer") dat voor lot-overzicht bedoeld
            // is. $lot['status'] is al 'TEKORT' waar nodig (zie
            // voorraadLot()) -- die gewoon doorgeven i.p.v. blind
            // herberekenen.
            'status' => $lot['huidig'] < 0 ? 'TEKORT' : classifyVervalStatus($lot['daysLeft']),
        ];
    }
    usort($result, fn($a, $b) => $a['daysLeft'] <=> $b['daysLeft']);
    return $result;
}

// =====================================================================
// DASHBOARD: LOT-TRACKING PER LOCATIE — poort van getLotTracking()
// =====================================================================
function getLotTracking(): array {
    $result = [];
    foreach (voorraadLot() as $lot) {
        $monthsLeft = $lot['vervaldatum_sql'] ? round($lot['daysLeft'] / 30.44, 1) : '?';
        // Zelfde TEKORT-behoud als getVervaldatumDetail() hierboven.
        $status = $lot['huidig'] < 0 ? 'TEKORT' : ($lot['vervaldatum_sql'] ? classifyVervalStatus($lot['daysLeft']) : 'LANGDURIG');
        $result[$lot['locatie']][] = [
            'ean' => $lot['ean'], 'product' => $lot['product'], 'lot' => $lot['lot'],
            'vervaldatum' => $lot['vervaldatum'], 'huidig' => $lot['huidig'],
            'monthsLeft' => $monthsLeft, 'status' => $status,
        ];
    }
    return $result;
}

// =====================================================================
// DASHBOARD: BESTELLERS (handmatig besteltype) — poort van
// getBestellersData(). Staat hier i.p.v. in orders.php om een circulaire
// require tussen voorraad.php en orders.php te vermijden: deze functie
// heeft zowel voorraadStatus() als openOrderStatusMap() nodig, en
// orders.php heeft voorraad.php niet nodig.
//
// Zelfde herziening als getBergingData()
// hierboven, om dezelfde reden -- kamers hebben geen eigen minimum meer (ze
// worden gegarandeerd dezelfde dag tot hun maximum bijgevuld vanuit
// Berging), dus "per locatie onder minimum" bestaat daar niet meer. Voor
// Handmatig-besteltype artikelen die WEL in Berging liggen (Bergings eigen
// max > 0) is Bergings eigen rij dus de juiste plek om een reorder-drempel
// te toetsen: "zit Berging zelf onder haar eigen minimum?"
//
// Veel Handmatig-artikelen liggen
// helemaal NIET in Berging (min/max daar bewust 0 -- het product wordt
// rechtstreeks voor een kamer besteld, Berging is voor dit artikel geen
// tussenstation). Voor die artikelen bestaat er geen "dagelijks bijvullen
// vanuit Berging" om op te leunen, dus is Bergings eigen (0 < 0 = altijd
// false) trigger een dode letter en verdween het artikel onterecht van de
// bestellijst zodra de kamer volledig leeg raakte. Daarom geldt per EAN nu
// een tweede, aanvullende trigger: als Berging voor dit EAN geen eigen max
// heeft (dus geen voorraadpunt is), telt een kamer die onder haar eigen
// maximum zit direct als tekort -- er is immers geen Berging-buffer die het
// alsnog gladstrijkt.
// =====================================================================
function getBestellersData(): array {
    $artikelen = artikelenMap();
    // Een product dat al (deels)
    // onderweg is hoeft niet nogmaals in zijn volle behoefte getoond te
    // worden, alleen het restant boven wat al onderweg is (bijv. extra
    // verbruik tijdens de wachttijd) is nog relevant.
    $resterendOnderweg = openOrderResterendPerEan();
    $productMap = [];
    $heeftTekortPerEan = [];

    // Eerste, lichte doorloop: alleen om per EAN te bepalen of Berging
    // hiervoor daadwerkelijk een voorraadpunt is (eigen max > 0). Dit moet
    // vooraf bekend zijn omdat de volgorde van locaties in voorraadStatus()
    // niet gegarandeerd is (de Berging-rij kan na de kamer-rijen komen).
    $bergingMaxPerEan = [];
    foreach (voorraadStatus() as $row) {
        if (!str_contains((string) $row['besteltype'], 'Handmatig')) continue;
        if (($row['status'] ?? 'Actief') !== 'Actief') continue;
        if (locatieSlotVoorNaam($row['locatie']) === 'berging') {
            $ean = $row['ean'];
            $bergingMaxPerEan[$ean] = max($bergingMaxPerEan[$ean] ?? 0, (int) $row['max']);
        }
    }

    foreach (voorraadStatus() as $row) {
        if (!str_contains((string) $row['besteltype'], 'Handmatig')) continue;
        // Zelfde uitsluiting als getBergingData()/
        // getBoodschappenData().
        if (($row['status'] ?? 'Actief') !== 'Actief') continue;

        $ean = $row['ean'];
        $isBerging = locatieSlotVoorNaam($row['locatie']) === 'berging';
        $bergingIsVoorraadpunt = ($bergingMaxPerEan[$ean] ?? 0) > 0;

        if ($bergingIsVoorraadpunt) {
            // Berging houdt dit artikel echt op voorraad -- alleen Bergings
            // eigen tekort is de trigger, kamers worden er toch dagelijks
            // vanuit bijgevuld.
            if ($isBerging && $row['huidig'] < $row['min']) {
                $heeftTekortPerEan[$ean] = true;
            }
        } else {
            // Berging is voor dit artikel geen voorraadpunt (min/max 0 by
            // design) -- de kamer zelf is dan de enige echte voorraad. Zelfde
            // regel als bijvullen (locatieHeeftGat()): kamer-min 0 -> tekort
            // zodra onder de max; kamer-min > 0 -> tekort zodra onder de min.
            // Besteld wordt tot de max (zie $nodig hieronder).
            if (!$isBerging && locatieHeeftGat((int) $row['huidig'], (int) $row['min'], (int) $row['max'], false)) {
                $heeftTekortPerEan[$ean] = true;
            }
        }

        if (!isset($productMap[$ean])) {
            $productMap[$ean] = [
                'ean' => $ean, 'naam' => $row['naam'], 'locaties' => [], 'artikelref' => artikelrefMap()[(string) $ean] ?? '',
                'totaalNodig' => 0, 'bestelStatus' => $row['orderStatus'] ?? '',
                'interneRef' => $artikelen[$ean]['artikelref'] ?? '-',
                'eenhedenPerDoos' => $row['eenhedenPerDoos'] ?? null,
                'dozenNodig' => null,
            ];
        }
        $nodig = $row['max'] - $row['huidig'];
        // 'locaties' (per-locatie breakdown, getoond op het losse
        // Bestellers-scherm) toont alleen locaties met een echte behoefte
        // -- een 0 of negatieve waarde rendert daar toch al als "-" (zie
        // renderBestellers() in assets/js/app.js), dus dit heeft geen
        // effect op die tabel. Het voorkomt wel dat 'primaireLocatie'
        // (hieronder gebruikt door includes/voorraad_tabel.php om de
        // aggregaat-bestelknop op één rij te zetten) een toevallig
        // alfabetisch eerste, verder prima bevoorrade locatie kiest.
        if ($nodig > 0) $productMap[$ean]['locaties'][$row['locatie']] = $nodig;
        $productMap[$ean]['totaalNodig'] += $nodig;
    }

    // Alleen tonen bij een echt tekort: Bergings eigen minimum (als Berging
    // voor dit artikel een voorraadpunt is) of anders een kamer onder haar
    // Eigen maximum -- zonder dat is er niets te bestellen,
    // ook al is het systeembrede totaal toevallig niet 100% vol.
    $productMap = array_filter($productMap, fn($p) => !empty($heeftTekortPerEan[$p['ean']]));

    // Afronden op hele dozen gebeurt op het TOTAAL per
    // product, niet per locatie los -- anders zou de som van los
    // afgeronde per-locatie-aantallen hoger kunnen uitvallen dan nodig
    // (bijv. 3 + 3 stuks die allebei apart al naar een doos van 5 worden
    // afgerond, terwijl in totaal 6 stuks -- dus 2 dozen -- ook volstaat).
    // Eerst het restant t.o.v. wat al onderweg is bepalen,
    // dán pas op hele dozen afronden.
    foreach ($productMap as $ean => &$product) {
        $product['totaalNodig'] = max(0, $product['totaalNodig']);
        $onderweg = $resterendOnderweg[$ean] ?? 0;
        $product['totaalNodig'] = max(0, $product['totaalNodig'] - $onderweg);
        $afgerond = rondAfOpDoos($product['totaalNodig'], $product['eenhedenPerDoos']);
        $product['totaalNodig'] = $afgerond['stuks'];
        $product['dozenNodig'] = $afgerond['dozen'];
    }
    unset($product);

    // Volledig gedekt door wat al onderweg is -- niets meer te doen, dus
    // niet tonen.
    $productMap = array_filter($productMap, fn($p) => $p['totaalNodig'] > 0);

    return array_values($productMap);
}
