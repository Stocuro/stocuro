<?php
/**
 * Compleetheidscheck productgegevens (takenlijst-item): welke artikelen
 * missen essentiële informatie? Geen aparte
 * tabel/vlaggen -- net als de rest van includes/taken.php wordt dit
 * live afgeleid uit de bestaande artikelen-/transactielog-data, dus er
 * is niets om handmatig bij te houden of te laten verlopen.
 *
 * Gecontroleerde velden, met per stuk de reden waarom dat "essentieel"
 * is voor de rest van de app:
 *   - producent      : nodig om te weten bij wie te bestellen/navragen.
 *   - foto           : helpt bij het herkennen op het schap tijdens scannen.
 *   - minMax         : zonder enige min/max ergens ingesteld verschijnt
 *                       dit artikel NOOIT in Berging/Boodschappenlijst,
 *                       ook niet als de voorraad op is.
 *   - kastlocatie     : helpt fysiek terugvinden op de juiste locatie.
 *   - houdbaarheid    : GEEN los veld (bewuste eerdere keuze, zie
 *                       includes/minmax.php::houdbaarheidMaandenPerEan())
 *                       -- "ontbreekt" betekent hier dat dit EAN nog nooit
 *                       een vervaldatum via een Ontvangst-scan heeft
 *                       gekregen, waardoor het min/max-advies geen
 *                       houdbaarheidsplafond kan toepassen.
 *   - prijs           : prijs = 0 breekt kosten-/besparingsrapportages
 *                       stilzwijgend (geen fout, gewoon een 0 in elk totaal).
 *   - categorie       : onzichtbaar in categorie-gebaseerde schermen.
 *   - doosInconsistent: alleen doos_ean OF alleen eenheden_per_doos
 *                       Ingevuld -- dan werkt de
 *                       doosherkenning bij het scannen stil niet zoals
 *                       bedoeld.
 *   - doosInterneCode : de interne logistiekcode staat voor een doos/pak
 *                       van N stuks (logistiek_eenheden >= 2, migratie
 *                       054), maar Stocuro kent die doos niet (geen
 *                       eenheden_per_doos) of kent een andere doosgrootte.
 *                       Dan rondt het bestel-/aanvuladvies niet af op de
 *                       doos waarin het magazijn levert, en wordt een
 *                       doosbarcode niet herkend.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/** EANs die minstens één Ontvangst-scan met een vervaldatum hebben gehad. */
function eansMetHoudbaarheidData(): array {
    $rows = db()->query(
        "SELECT DISTINCT ean FROM transactielog WHERE transactietype = 'Ontvangst' AND vervaldatum IS NOT NULL"
    )->fetchAll();
    return array_flip(array_column($rows, 'ean'));
}

/**
 * Vergelijkt de maten in een productnaam met de ingevulde eigenschappen
 * (specs) en geeft per afwijking een korte omschrijving terug. Bedoeld om
 * tikfouten zoals "3.0mm x 1200mm" (eigenschap 40) te vangen. Zelfde
 * regels als naamMatenAfwijkingen() in assets/js/app.js (live waarschuwing
 * op het bewerkscherm) -- houd die twee gelijk.
 *
 * Herkent in de naam:
 *   - "D x L" met optioneel "x S": diameter (mm), lengte (mm, of cm -> mm)
 *     en schachtlengte (cm), bijv. "5.0mm x 40mm x 135cm", "6 x 40 mm";
 *   - een French-maat "6F"/"2.6Fr" (alleen als er precies één is);
 *   - zonder "D x L": precies één "NNcm" als lengte van een katheter/
 *     sheath/voerdraad.
 * Alleen eigenschappen die er zijn en één getal bevatten worden vergeleken
 * (een bereik als "2.5 - 3.0" wordt overgeslagen).
 *
 * @return list<string>
 */
function naamMatenAfwijkingen(string $naam, array $specs): array {
    $getal = function ($v): ?float {
        $v = trim(str_replace(',', '.', (string) $v));
        return preg_match('/^\d*\.?\d+$/', $v) ? (float) $v : null;
    };
    $afw = [];
    $vergelijk = function (string $wat, ?float $inNaam, $spec) use (&$afw, $getal) {
        $s = $getal($spec);
        if ($inNaam === null || $s === null) return;
        if (abs($inNaam - $s) > 0.001) $afw[] = "$wat: naam " . rtrim(rtrim(number_format($inNaam, 2, '.', ''), '0'), '.') . ", eigenschap " . trim((string) $spec);
    };
    $n = str_replace(',', '.', $naam);
    $num = '(\d*\.?\d+)';
    if (preg_match("/$num\s*(mm)?\s*x\s*$num\s*(mm|cm)?(?:\s*x\s*$num\s*cm)?/i", $n, $m)) {
        $vergelijk('diameter', (float) $m[1], $specs['diameter_mm'] ?? null);
        $lengte = (float) $m[3];
        if (strtolower($m[4] ?? '') === 'cm') $lengte *= 10;
        $vergelijk('lengte', $lengte, $specs['lengte_mm'] ?? null);
        if (isset($m[5]) && $m[5] !== '') $vergelijk('schacht', (float) $m[5], $specs['schacht_cm'] ?? null);
    } elseif (preg_match_all("/$num\s*cm\b/i", $n, $cm) === 1) {
        $vergelijk('lengte', (float) $cm[1][0], $specs['lengte_cm'] ?? null);
    }
    if (preg_match_all("/(?<![\w.])$num\s*Fr?\b/", $n, $fr) === 1) {
        $vergelijk('French', (float) $fr[1][0], $specs['sheath_fr'] ?? $specs['french_size'] ?? null);
    }
    return $afw;
}

/**
 * @return array<int, array{ean:string, naam:string, ontbrekend:array<int,string>}>
 *         'ontbrekend' bevat een subset van:
 *         producent, foto, minMax, kastlocatie, houdbaarheid, prijs,
 *         categorie, doosInconsistent, naamMaten, lotNogAanvullen.
 */
function getOnvolledigeProducten(): array {
    // Min_ik/min_hybok/min_kar bestaan
    // niet meer (kamers hebben geen eigen minimum meer) -- "minMax"
    // hieronder checkt voor kamers dus alleen nog max, en voor Berging
    // (die wél een echt reorder-minimum heeft) blijft min meetellen.
    $artikelen = db()->query(
        // SELECT *: de plek-kolommen (min/max/kast) leest plekCompleetheid().
        "SELECT * FROM artikelen ORDER BY productnaam"
    )->fetchAll();

    $houdbaarBekend = eansMetHoudbaarheidData();

    $result = [];
    foreach ($artikelen as $a) {
        $ean = $a['ean'];
        $ontbrekend = [];

        if (trim((string) ($a['producent'] ?? '')) === '') $ontbrekend[] = 'producent';

        // Bugfix: controleerde voorheen alleen
        // foto_link (de oude, verwijderde Drive-link-invoer, zie taak
        // #258). Sinds de fotoUpload naar foto_data (MEDIUMBLOB)
        // is verhuisd, staat foto_link bij nieuw/bewerkte
        // producten altijd leeg -- ook als er wel degelijk een foto is
        // geupload. Daardoor werd elk product met alleen een foto_data
        // ten onrechte als "foto ontbreekt" op de Takenlijst gezet. Nu
        // pas "ontbrekend" als ALLEBEI leeg zijn.
        $heeftFotoData = !empty($a['foto_data']);
        $heeftFotoLink = trim((string) ($a['foto_link'] ?? '')) !== '';
        if (!$heeftFotoData && !$heeftFotoLink) $ontbrekend[] = 'foto';

        $plek = plekCompleetheid($a);
        if (!$plek['heeftMinMax']) $ontbrekend[] = 'minMax';
        if (!$plek['heeftKastlocatie']) $ontbrekend[] = 'kastlocatie';

        if (!isset($houdbaarBekend[$ean])) $ontbrekend[] = 'houdbaarheid';
        if ((float) $a['prijs'] === 0.0) $ontbrekend[] = 'prijs';
        if (trim((string) ($a['categorie'] ?? '')) === '') $ontbrekend[] = 'categorie';

        // XOR: precies één van de twee ingevuld = inconsistent. Beide
        // leeg (geen doosverpakking) of beide gevuld (correct) is prima.
        $heeftDoosEan = !empty($a['doos_ean']);
        $heeftEenhedenPerDoos = !empty($a['eenheden_per_doos']);
        if ($heeftDoosEan !== $heeftEenhedenPerDoos) $ontbrekend[] = 'doosInconsistent';

        // Interne code per doos (migratie 054), maar geen of een andere
        // doosgrootte in Stocuro.
        $stuksPerCode = (int) ($a['logistiek_eenheden'] ?? 0);
        if (trim((string) ($a['logistiek_code'] ?? '')) !== '' && $stuksPerCode >= 2
            && (int) ($a['eenheden_per_doos'] ?? 0) !== $stuksPerCode) {
            $ontbrekend[] = 'doosInterneCode';
        }

        // Maten in de naam wijken af van de eigenschappen (bijv. "1200mm"
        // in de naam, 40 als eigenschap) -- zie naamMatenAfwijkingen().
        $specs = !empty($a['specs']) ? (json_decode((string) $a['specs'], true) ?: []) : [];
        if (naamMatenAfwijkingen((string) $a['productnaam'], $specs)) $ontbrekend[] = 'naamMaten';

        // Lot voorlopig onbekend (migratie 050): nog aan te vullen.
        if (($a['lot_tracking'] ?? '') === 'nog_aanvullen') $ontbrekend[] = 'lotNogAanvullen';
        // Lot via de doos (v1.1.17) zonder doosverpakking: dan kan het lot
        // nergens vandaan komen.
        if (($a['lot_tracking'] ?? '') === 'via_doos' && (!$heeftDoosEan || !$heeftEenhedenPerDoos)) $ontbrekend[] = 'lotViaDoosZonderDoos';

        if (!empty($ontbrekend)) {
            $result[] = ['ean' => $ean, 'naam' => $a['productnaam'], 'ontbrekend' => $ontbrekend];
        }
    }

    return $result;
}
