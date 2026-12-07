<?php
/**
 * Takenlijst: geen aparte taken-tabel, geen handmatig aan te maken/af te
 * vinken to-do's -- alle vier soorten taken hieronder worden afgeleid uit
 * bestaande data, en "afronden" gebeurt door de onderliggende actie te
 * doen (kastcontrole via includes/telling.php, vervallen voorraad
 * afboeken via het verbruikformulier met reden 'vervaldatum bereikt',
 * zie api/scan_verbruik.php) -- niet door iets expliciet aan te vinken.
 *
 * Dit was één scherm "Tasks" met alle
 * vier onderdelen door elkaar. Kernpunt: Onbekende scans en Onvolledige
 * productgegevens zijn taken voor een BEHEERDER (databeheer: ontbrekend
 * artikel aanmaken, ontbrekende productvelden aanvullen), terwijl
 * Voorraadtelling verschuldigd en Over de vervaldatum taken voor een
 * LABORANT zijn (vloerwerk: fysiek tellen/scannen). Daarom nu twee losse
 * dashboards/scherm-keys (zie includes/schermen.php: 'taken-beheerder' en
 * 'taken-laborant'), elk met zijn eigen getTaken*()-functie hieronder --
 * geen enkele plek roept nog beide categorieën samen op.
 *
 * 1. Steekproef (LABORANT, v1.0.84): elke dag een paar producten natellen
 *    (Hertellen), zie getSteekproef(). Vervangt "elke kast elke 3
 *    maanden": hele kasten tellen bleek niet haalbaar. Een kast of plank
 *    tellen kan nog steeds, vrijwillig (getKastenOverzicht()).
 * 2. Vervallen voorraad (LABORANT): lots die al over de vervaldatum zijn
 *    EN nog voorraad hebben (afgeleid uit transactielog, dezelfde
 *    optelling als voorraadLot() in voorraad.php) -- een seintje om die
 *    fysiek te gaan scannen en af te boeken, geen handeling die hier zelf
 *    gebeurt.
 * 3. Onbekende scans (BEHEERDER): barcodes die tijdens een
 *    scan niet herkend werden, met een omschrijving van de scanner --
 *    "afronden" gebeurt door het artikel aan te maken op het Admin-scherm
 *    "Onbekende Producten", zie includes/onbekende_scans.php.
 * 4. Onvolledige productgegevens (BEHEERDER): artikelen waar essentiële
 *    informatie ontbreekt (producent, foto, min/max, kastlocatie,
 *    houdbaarheidsdata, prijs, categorie, doosverpakking-inconsistentie)
 *    -- "afronden" gebeurt door het veld op de productpagina aan te
 *    vullen, zie includes/compleetheid.php.
 * 5. Ontbrekende batchgegevens (LABORANT): 
 *    gemeld praktijkprobleem (geen eigen schema-migratie nodig -- puur een
 *    extra afgeleide query op de bestaande transactielog-kolommen). Een
 *    doos die alleen op de GTIN-barcode is ontvangen (de batch-/
 *    vervaldatumcode gemist of overgeslagen) levert voorraad op zonder dat
 *    er ooit een lot of vervaldatum bekend is geworden. Vloerwerk, niet databeheer:
 *    "afronden" gebeurt door de betreffende transactie te verwijderen
 *    (Recente Transacties, binnen het bewerkbare venster) en het product
 *    opnieuw te scannen mét de batch-/vervaldatumcode. Zie
 *    getOntbrekendeBatchTaken() hieronder.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/onbekende_scans.php';
require_once __DIR__ . '/compleetheid.php';

/**
 * v1.0.84: dagelijkse steekproef i.p.v. "elke kast elke 3 maanden".
 * Hele kasten tellen is in de praktijk niet haalbaar; een paar producten
 * per dag natellen (cycle counting) wel. Stocuro kiest elke dag dezelfde
 * lijst voor iedereen, op basis van gegevens van vóór vandaag (zodat de
 * lijst gedurende de dag niet verspringt):
 *   - producten met voorraad op een actieve locatie (niet: Magazijn-
 *     voorraad die Logistiek beheert);
 *   - niet gecontroleerd in de laatste STEEKPROEF_MIN_DAGEN dagen;
 *   - punten voor: dagen sinds de laatste controle (nooit = 400), hoe vaak
 *     het sindsdien gepakt/verplaatst is (meer handelingen = meer kans op
 *     een gemiste scan) en de waarde die er ligt; plus een kleine, per dag
 *     wisselende toevalsfactor zodat gelijke kandidaten rouleren.
 * Een product dat vandaag (her)geteld is, blijft in de lijst staan met
 * een vinkje (klaar), zodat je voortgang ziet.
 * Gecontroleerd = een rij in controle_log (migratie 056): hertelling,
 * kast- of planktelling, inventarisatie.
 */
function getSteekproef(int $aantal = 15): array {
    $pdo = db();
    $actief = [];
    foreach (getLocatieInstellingen() as $r) if ($r['actief']) $actief[$r['naam']] = true;
    foreach (getLocatiesExtra() as $r) if ($r['actief']) $actief[$r['naam']] = true;
    $artikelen = artikelenMap();

    $in = sqlInList(TRANSACTIETYPES_INKOMEND);
    $uit = sqlInList(TRANSACTIETYPES_UITGAAND);
    // Voorraad aan het eind van gisteren.
    $voorraad = $pdo->query(
        "SELECT ean, locatie,
                SUM(CASE WHEN transactietype IN ($in) THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN ($uit) THEN hoeveelheid ELSE 0 END) AS huidig
         FROM transactielog WHERE tijdstempel < CURDATE()
         GROUP BY ean, locatie HAVING huidig > 0"
    )->fetchAll();

    $laatste = [];
    foreach ($pdo->query("SELECT ean, locatie, MAX(tijdstempel) AS t FROM controle_log WHERE tijdstempel < CURDATE() GROUP BY ean, locatie") as $r) {
        $laatste[(string) $r['ean'] . '|' . $r['locatie']] = $r['t'];
    }
    $vandaag = [];
    foreach ($pdo->query("SELECT ean, locatie, tijdstempel, gebruiker_naam FROM controle_log WHERE tijdstempel >= CURDATE() ORDER BY tijdstempel") as $r) {
        $vandaag[(string) $r['ean'] . '|' . $r['locatie']] = ['om' => $r['tijdstempel'], 'door' => $r['gebruiker_naam']];
    }
    // Handelingen (verbruik, verplaatsing, retour, afboeken) in het laatste jaar.
    $handelingen = [];
    $stmt = $pdo->query(
        "SELECT ean, locatie, tijdstempel FROM transactielog
         WHERE tijdstempel < CURDATE() AND tijdstempel >= CURDATE() - INTERVAL 365 DAY
           AND transactietype IN ('Verbruik', 'Verplaatsing uit', 'Verplaatsing in', 'Retournering', 'Vervallen')"
    );
    foreach ($stmt as $r) $handelingen[(string) $r['ean'] . '|' . $r['locatie']][] = $r['tijdstempel'];

    $vandaagDatum = new DateTime('today');
    $grens = (clone $vandaagDatum)->modify('-' . STEEKPROEF_MIN_DAGEN . ' days')->format('Y-m-d H:i:s');
    $kandidaten = [];
    foreach ($voorraad as $v) {
        $ean = (string) $v['ean'];
        $loc = $v['locatie'];
        $artikel = $artikelen[$ean] ?? null;
        if ($artikel === null || !isset($actief[$loc])) continue;
        if (magazijnOnbeperktOp($ean, $loc, (string) $artikel['besteltype'])) continue;
        $sleutel = $ean . '|' . $loc;
        $lc = $laatste[$sleutel] ?? null;
        if ($lc !== null && $lc >= $grens) continue;
        $dagen = $lc === null ? null : (int) (new DateTime(substr($lc, 0, 10)))->diff($vandaagDatum)->days;
        $sinds = array_filter($handelingen[$sleutel] ?? [], fn($t) => $lc === null || $t > $lc);
        $nHandelingen = count($sinds);
        $waarde = (int) $v['huidig'] * (float) $artikel['prijs'];
        $score = ($dagen === null ? 400 : min(365, $dagen))
            + 8 * min(20, $nHandelingen)
            + min(60, $waarde / 25)
            + (crc32($sleutel . '|' . $vandaagDatum->format('Y-m-d')) % 1000) / 50;
        $redenen = [];
        $redenen[] = $dagen === null ? ['nooit', null] : ['dagen', $dagen];
        if ($nHandelingen >= 3) $redenen[] = ['handelingen', $nHandelingen];
        if ($waarde >= 500) $redenen[] = ['waarde', (int) round($waarde)];
        $kandidaten[] = [
            'ean' => $ean, 'naam' => $artikel['productnaam'], 'locatie' => $loc,
            'kastlocatie' => artikelKastlocatie($artikel, $loc),
            'systeemGisteren' => (int) $v['huidig'],
            'laatstGecontroleerd' => $lc, 'dagen' => $dagen,
            'handelingen' => $nHandelingen, 'waarde' => round($waarde, 2),
            'redenen' => $redenen, 'score' => $score,
            'klaar' => isset($vandaag[$sleutel]),
            'klaarOm' => $vandaag[$sleutel]['om'] ?? null,
            'klaarDoor' => $vandaag[$sleutel]['door'] ?? null,
        ];
    }
    usort($kandidaten, fn($a, $b) => $b['score'] <=> $a['score']);
    $gekozen = array_slice($kandidaten, 0, $aantal);
    // Binnen elk blok van STEEKPROEF_PER_DAG op locatie + kast, zodat je
    // in één keer langsloopt.
    $blokken = array_chunk($gekozen, STEEKPROEF_PER_DAG);
    foreach ($blokken as &$blok) {
        usort($blok, fn($a, $b) => strcmp($a['locatie'], $b['locatie']) ?: strnatcasecmp($a['kastlocatie'], $b['kastlocatie']) ?: strcmp($a['naam'], $b['naam']));
    }
    unset($blok);
    return [
        'items' => array_merge(...($blokken ?: [[]])),
        'perDag' => STEEKPROEF_PER_DAG,
        'minDagen' => STEEKPROEF_MIN_DAGEN,
        'kandidaten' => count($kandidaten),
    ];
}

/**
 * Kasten per actieve locatie met wanneer ze voor het laatst (helemaal)
 * geteld zijn en hoeveel producten er hun vaste plek hebben. Geen taak,
 * alleen een overzicht om op een rustig moment een kast of plank te
 * kiezen (v1.0.84).
 */
function getKastenOverzicht(): array {
    $kastTellingen = kastLaatstGeteldMap();
    $artikelen = artikelenMap();
    $locaties = [];
    foreach (getLocatieInstellingen() as $r) if ($r['actief']) $locaties[] = $r;
    foreach (getLocatiesExtra() as $r) if ($r['actief']) $locaties[] = $r;
    $uit = [];
    foreach ($locaties as $r) {
        $naam = $r['naam'];
        $sleutel = locatieSleutel($naam);
        $perKast = [];
        foreach ($artikelen as $a) {
            $k = artikelKastlocatie($a, $naam);
            if ($k !== '') $perKast[$k] = ($perKast[$k] ?? 0) + 1;
        }
        $kasten = [];
        $indeling = plekKastIndeling($naam);
        foreach (kastlocatiesVoorLocatie($naam, true) as $kast) {
            $laatst = max((string) ($r['laatst_geteld_op'] ?? ''), (string) ($kastTellingen[$sleutel][$kast] ?? '')) ?: null;
            $kasten[] = ['naam' => (string) $kast, 'laatstGeteld' => $laatst, 'producten' => $perKast[$kast] ?? 0,
                'ouder' => $indeling[$kast]['ouder'] ?? null, 'noodvoorraad' => $indeling[$kast]['nood'] ?? false];
        }
        // Laden van een kar bij elkaar, onder de naam van de kar.
        usort($kasten, fn($a, $b) => strnatcasecmp($a['ouder'] ?? $a['naam'], $b['ouder'] ?? $b['naam']) ?: strnatcasecmp($a['naam'], $b['naam']));
        $uit[] = ['locatie' => $naam, 'kasten' => $kasten];
    }
    return $uit;
}

/**
 * Lots die al over de vervaldatum zijn en nog voorraad hebben. Zelfde
 * in/uitgaand-indeling als voorraadLot()/transactieNettoPerLocatie()
 * (voorraad.php), via TRANSACTIETYPES_INKOMEND/_UITGAAND, dus een
 * 'Vervallen'-afboeking of een 'Telling: tekort' voor dit lot telt hier
 * meteen mee -- geen kans dat deze query en de voorraadberekening uit
 * elkaar gaan lopen.
 */
function getVervallenProductenTaken(): array {
    $rows = db()->query(
        "SELECT ean, lot, vervaldatum, locatie,
                MAX(productnaam) AS productnaam,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_INKOMEND) . ") THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_UITGAAND) . ") THEN hoeveelheid ELSE 0 END) AS huidig
         FROM transactielog
         WHERE vervaldatum IS NOT NULL AND vervaldatum < CURDATE()
         GROUP BY ean, lot, vervaldatum, locatie
         HAVING huidig > 0
         ORDER BY vervaldatum ASC"
    )->fetchAll();

    $result = [];
    foreach ($rows as $r) {
        $result[] = [
            'ean' => $r['ean'],
            'productnaam' => $r['productnaam'],
            'lot' => $r['lot'],
            'vervaldatum' => $r['vervaldatum'],
            'locatie' => $r['locatie'],
            'huidig' => (int) $r['huidig'],
        ];
    }
    return $result;
}

/**
 * EAN+locatie-combinaties die nog voorraad hebben, maar waarvan GEEN
 * enkele scan tot nu toe een lot- of vervaldatum heeft vastgelegd (beide
 * NULL) -- : een doos die alleen op de
 * GTIN-barcode is binnengeboekt (batch-/vervaldatumcode gemist of
 * bewust overgeslagen via de scanhulp, zie assets/js/app.js) levert
 * voorraad op zonder dat er ooit een lot/vervaldatum bekend is geworden.
 * Zelfde afgeleide-taak-aanpak als getVervallenProductenTaken(): geen
 * aparte tabel, geen handmatig "afvinken" -- zodra deze voorraad
 * daadwerkelijk verbruikt is (huidig <= 0) verdwijnt de melding vanzelf.
 * "Afronden" betekent hier: de betreffende transactie(s) verwijderen
 * (Recente Transacties, binnen het bewerkbare venster) en het product
 * opnieuw scannen mét de batch-/vervaldatumcode -- lot/vervaldatum zijn
 * bewust niet los te bewerken (zie bewerkTransactieRegel() in
 * includes/transacties.php), dat blijft ongewijzigd.
 *
 * Bewust ALLEEN meegeteld wanneer lot ÉN vervaldatum beide ontbreken (niet
 * als er maar één van de twee mist) -- dat is het duidelijkste signaal dat
 * de batch-/vervaldatumcode nooit gescand is, en voorkomt ruis van
 * producten die legitiem maar één van de twee gegevens voeren.
 *
 * 'Correctie: negatieve voorraad' (includes/transacties.php::
 * voorkomNegatieveVoorraad()) uitgesloten -- dat is een automatische
 * bijstelling, geen gemiste batch-scan, en zou hier anders een taak
 * tonen die niemand kan "oplossen" (zie dezelfde uitsluiting in
 * voorraadLot(), includes/voorraad.php, voor de volledige toelichting).
 */
function getOntbrekendeBatchTaken(): array {
    $rows = db()->query(
        "SELECT ean, locatie,
                MAX(productnaam) AS productnaam,
                SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_INKOMEND) . ") THEN hoeveelheid ELSE 0 END)
                - SUM(CASE WHEN transactietype IN (" . sqlInList(TRANSACTIETYPES_UITGAAND) . ") THEN hoeveelheid ELSE 0 END) AS huidig
         FROM transactielog
         WHERE lot IS NULL AND vervaldatum IS NULL AND transactietype != 'Correctie: negatieve voorraad'
         GROUP BY ean, locatie
         HAVING huidig > 0
         ORDER BY productnaam ASC"
    )->fetchAll();

    $result = [];
    foreach ($rows as $r) {
        $result[] = [
            'ean' => $r['ean'], 'productnaam' => $r['productnaam'] ?: $r['ean'],
            'locatie' => $r['locatie'], 'huidig' => (int) $r['huidig'],
        ];
    }
    return $result;
}

/** Laborant-dashboard: fysiek vloerwerk (steekproef, kasten, vervallen voorraad). */
function getTakenLaborant(): array {
    $steekproef = getSteekproef();
    $vervallen = getVervallenProductenTaken();
    // Binnenkort vervallen (≤ 30 dagen): eerst gebruiken.
    $binnenkort = [];
    foreach (voorraadLot() as $l) {
        if ((int) $l['huidig'] <= 0 || $l['daysLeft'] === null || $l['daysLeft'] < 0 || $l['daysLeft'] > 30) continue;
        $binnenkort[] = ['ean' => $l['ean'], 'productnaam' => $l['product'], 'lot' => $l['lot'], 'vervaldatum' => $l['vervaldatum_sql'],
            'locatie' => $l['locatie'], 'huidig' => (int) $l['huidig'], 'dagen' => (int) $l['daysLeft']];
    }
    usort($binnenkort, fn($a, $b) => $a['dagen'] <=> $b['dagen']);
    // In welke kast(en) ligt het lot (v1.1.5): "Noodbak 🚨" voor noodvoorraad.
    $kastTekst = function (array $r): string {
        static $perEan = [];
        $perEan[$r['ean']] ??= plekLotKasten((string) $r['ean']);
        $kasten = $perEan[$r['ean']][$r['locatie'] . '|' . $r['lot'] . '|' . $r['vervaldatum']] ?? [];
        return implode(', ', array_map(fn($k) => $k['kast'] . ($k['nood'] ? ' 🚨' : ''), array_filter($kasten, fn($k) => $k['kast'] !== '' && $k['aantal'] > 0)));
    };
    foreach ($binnenkort as &$b) $b['kasten'] = $kastTekst($b);
    unset($b);
    foreach ($vervallen as &$v) $v['kasten'] = $kastTekst($v);
    unset($v);
    // Op locatie en kast, zodat je in één keer langs de kasten loopt (v1.1.8).
    usort($vervallen, fn($a, $b) => strnatcasecmp((string) $a['locatie'], (string) $b['locatie'])
        ?: strnatcasecmp((string) $a['kasten'], (string) $b['kasten'])
        ?: strnatcasecmp((string) $a['productnaam'], (string) $b['productnaam'])
        ?: strcmp((string) $a['vervaldatum'], (string) $b['vervaldatum']));
    $vandaag = array_slice($steekproef['items'], 0, STEEKPROEF_PER_DAG);
    $steekproefOpen = count(array_filter($vandaag, fn($i) => !$i['klaar']));
    return [
        'steekproef' => $steekproef,
        'steekproefOpen' => $steekproefOpen,
        'kasten' => getKastenOverzicht(),
        'vervallen' => $vervallen,
        'binnenkort' => $binnenkort,
        'totaal' => $steekproefOpen + count($vervallen),
    ];
}

/**
 * Beheerder-dashboard: databeheer (onbekende barcodes, onvolledige
 * productgegevens, ontbrekende batch-/vervaldatumgegevens).
 * "ontbrekende batch-/vervaldatumgegevens"
 * stond eerder bij Laborant-taken, maar is een databeheerkwestie (iemand
 * heeft ooit een doos gescand zonder lot/vervaldatum mee te scannen) --
 * geen fysiek vloerwerk zoals de rest van dat dashboard, dus verplaatst
 * naar Beheerder-taken waar het qua aard thuishoort.
 */
function getTakenBeheerder(): array {
    $onbekendeScans = getOpenOnbekendeScans();
    $onvolledigeProducten = getOnvolledigeProducten();
    $ontbrekendeBatch = getOntbrekendeBatchTaken();
    return [
        'onbekendeScans' => $onbekendeScans,
        'onvolledigeProducten' => $onvolledigeProducten,
        'ontbrekendeBatch' => $ontbrekendeBatch,
        'totaal' => count($onbekendeScans) + count($onvolledigeProducten) + count($ontbrekendeBatch),
    ];
}
