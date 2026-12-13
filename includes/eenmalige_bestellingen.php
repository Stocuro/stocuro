<?php
/**
 * Eenmalige bestellingen: patiëntgebonden materiaalaanvragen, los van
 * de reguliere orders-tabel (migratieplan hoofdstuk 4.7). Bevat een
 * persoonsgegeven (patientnummer) -- elk endpoint dat dit bestand
 * gebruikt, moet requireLogin() aanroepen (zie hoofdstuk 8/9).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/gs1_parser.php';
// Het itemized-GS1-scannen hieronder
// (verwerkEenmaligeBestellingGs1Regels()) hergebruikt bewust dezelfde
// bekend/onbekend-splitsing en two-phase onbekende-scan-afhandeling als
// Ontvangst/Verbruik/Verplaatsing (splitsBekendOnbekend()/
// ontbrekendeOmschrijvingen()/loggeOnbekendeScans()/lookupArtikelen()),
// i.p.v. dat opnieuw uit te vinden.
require_once __DIR__ . '/transacties.php';
// De "echte" Ontvangst-boeking
// hieronder (verwerkEenmaligeBestellingGs1Regels()) moet altijd op de
// Berging-locatie geboekt worden -- locatieNaamVoorSlot() zoekt de
// huidige (herbenoembare) naam van die vaste locatie-slot op.
require_once __DIR__ . '/locaties.php';

/**
 * Leest een optioneel gescand GS1-barcode-blok ('gs1_raw' in $data) en
 * Zet die om naar ean/lot/vervaldatum/aantal -- : bij
 * het AANMAKEN van een eenmalige bestelling is het product er nog niet,
 * dus wordt hier nog helemaal niets gescand (gs1_raw blijft leeg, dan
 * komt deze functie niet verder dan de lege fallback hieronder). Pas
 * zodra de bestelling binnenkomt (op de bewerkpagina) wordt de GS1-
 * barcode gescand -- dat levert in één keer ean + lot + vervaldatum op,
 * wat een handmatig ean-veld nooit deed. Er is bewust GEEN apart
 * handmatig EAN-veld meer in de UI (alleen GS1 wordt gescand); de
 * ean/lot/vervaldatum-sleutels in $data hieronder zijn puur een
 * terugval/doorgeefluik voor wanneer er GEEN nieuwe scan wordt
 * meegestuurd, zodat een eerder vastgelegde waarde niet per ongeluk
 * wordt overschreven met leeg bij een bewerking die niet over de
 * barcode zelf gaat (zie updateEenmaligeBestelling()).
 *
 * 'aantal' (nieuw, ): het aantal ontvangen stuks
 * wordt NIET meer los ingetypt, maar afgeleid uit het aantal gescande
 * GS1-regels zelf (één regel = één stuk) -- null wanneer er geen nieuwe
 * scan is meegestuurd, zodat de aanroeper weet dat de bestaande
 * hoeveelheid (de oorspronkelijk aangevraagde) ongemoeid moet blijven.
 *
 * Meerdere regels: bij een grotere hoeveelheid komt een
 * bestelling vaak in meerdere dozen/lots tegelijk binnen, dus mag
 * gs1_raw -- net als bij Ontvangst/Verbruik/Verplaatsing -- meerdere
 * barcodes bevatten (één per regel, zelfde preg_split-conventie als
 * includes/transacties.php). Het EAN komt van de eerste regel die er één
 * oplevert (één bestelling is één product, dus dat zou toch overal
 * hetzelfde EAN moeten zijn). Lotnummers worden allemaal verzameld en
 * kommagescheiden opgeslagen (lot is nu VARCHAR(255))
 * -- vervaldatum blijft een enkele DATE-kolom, dus daar wordt de
 * VROEGSTE van alle gescande regels in bewaard: dat is de datum die er
 * het meest toe doet om te weten (het eerste risico), niet een lijst.
 */
function gs1VoorEenmaligeBestelling(array $data): array {
    if (!empty($data['gs1_raw'])) {
        $lines = preg_split('/\r?\n/', trim((string) $data['gs1_raw'], "\" \t\n\r\0\x0B"));
        $ean = null;
        $lots = [];
        $vervaldatums = [];
        $aantalScans = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            $parsed = parseGS1Raw($line);
            // Zelfde correctietoepassing als
            // splitsBekendOnbekend() (includes/transacties.php) -- deze
            // functie is los daarvan een eigen parseGS1Raw()-aanroep,
            // zie de toelichting bovenaan dit bestand.
            $parsed = pasGs1CorrectieToe($line, $parsed);
            if ($parsed['ean'] === '') continue;

            $aantalScans++;
            if ($ean === null) $ean = normalizeEAN($parsed['ean']);
            if ($parsed['lot'] !== null && !in_array($parsed['lot'], $lots, true)) $lots[] = $parsed['lot'];
            $sqlDatum = gs1ExpiryToSqlDate($parsed['expiry']);
            if ($sqlDatum !== null) $vervaldatums[] = $sqlDatum;
        }

        if ($ean !== null) {
            return [
                'ean' => $ean,
                'lot' => $lots ? implode(', ', $lots) : null,
                'vervaldatum' => $vervaldatums ? min($vervaldatums) : null,
                'aantal' => $aantalScans,
            ];
        }
    }
    return [
        'ean' => !empty($data['ean']) ? normalizeEAN($data['ean']) : null,
        'lot' => !empty($data['lot']) ? trim((string) $data['lot']) : null,
        'vervaldatum' => !empty($data['vervaldatum']) ? $data['vervaldatum'] : null,
        'aantal' => null,
    ];
}

// =====================================================================
// EENMALIGE_BESTELLING_ITEMS: EAN,
// Lot en Vervaldatum werden hierboven (gs1VoorEenmaligeBestelling())
// samengevoegd tot ÉÉN rij, terwijl een eenmalige bestelling best uit
// meerdere VERSCHILLENDE producten kan bestaan -- dat liet de gegevens
// van verschillende producten door elkaar lopen. Vanaf hier wordt elke
// gescande GS1-regel als eigen item bewaard (net als transactielog dat al
// deed voor gewone scans), inclusief herkenning of de EAN een bestaand
// artikel is. Onbekende EAN's volgen exact hetzelfde two-phase-patroon
// als Ontvangst/Verbruik/Verplaatsing (includes/transacties.php): pas
// opslaan zodra er een korte omschrijving bij is, en altijd ook naar
// onbekende_scans zodat de beheerder er via het bestaande "Onbekende
// Producten"-scherm een nieuw artikel van kan maken.
// =====================================================================

/**
 * Alle gescande regels voor één eenmalige bestelling, oudste eerst --
 * voor de itemized weergave op de bewerkpagina (i.p.v. de vlakke
 * ean/lot/vervaldatum-velden).
 */
function getEenmaligeBestellingItems(int $bestellingId): array {
    $stmt = db()->prepare(
        'SELECT i.id, i.ean, i.productnaam, i.lot, i.vervaldatum, i.onbekend, i.status, i.ontvangst_verwerkt,
                i.afgehandeld_op, i.afgehandeld_door, i.aangemaakt_op, a.prijs, (a.ean IS NOT NULL) AS artikel_bestaat
         FROM eenmalige_bestelling_items i LEFT JOIN artikelen a ON a.ean = i.ean
         WHERE i.eenmalige_bestelling_id = :id ORDER BY i.id ASC'
    );
    $stmt->execute([':id' => $bestellingId]);
    return array_map(function (array $r): array {
        return [
            'id' => (int) $r['id'], 'ean' => $r['ean'], 'productnaam' => $r['productnaam'],
            'lot' => $r['lot'], 'vervaldatum' => $r['vervaldatum'], 'onbekend' => (bool) $r['onbekend'],
            // Lifecycle van dit item --
            // 'ontvangen' (standaard) / 'verbruikt' / 'retour', bijgewerkt
            // door koppelScanAanEenmaligeBestellingItems() (includes/
            // transacties.php) zodra een latere Verbruik- of Retour-scan op
            // EAN+lot matcht. ontvangstVerwerkt: staat dit item al echt in
            // het normale voorraadsysteem (transactielog, Berging)?
            'status' => $r['status'], 'ontvangstVerwerkt' => (bool) $r['ontvangst_verwerkt'],
            'afgehandeldOp' => $r['afgehandeld_op'], 'afgehandeldDoor' => $r['afgehandeld_door'],
            'aangemaaktOp' => $r['aangemaakt_op'],
            // v1.1.24: prijs per stuk uit het artikel; null = nog geen prijs ingevuld.
            'prijs' => $r['prijs'] !== null && (float) $r['prijs'] > 0 ? (float) $r['prijs'] : null,
            'artikelBestaat' => (bool) $r['artikel_bestaat'],
        ];
    }, $stmt->fetchAll());
}

/**
 * Ververst de vlakke ean/lot/vervaldatum/hoeveelheid-samenvatting op de
 * ouderrij vanuit ALLE items die er inmiddels voor bestaan (niet alleen
 * de zojuist toegevoegde regels) -- zo blijven bestaande weergaven die
 * deze vlakke velden gebruiken (Bestellingen-tabel, de mailto-knop op de
 * detailpagina) gewoon werken, ook als een bestelling in meerdere losse
 * scanmomenten binnenkomt. ean = het eerst toegevoegde item met een
 * HERKEND product (valt terug op het allereerste item als geen enkele
 * regel herkend is); lot = alle lots kommagescheiden; vervaldatum = de
 * vroegste van alle regels; hoeveelheid = totaal aantal regels.
 */
function herbereekenEenmaligeBestellingRollup(int $bestellingId): void {
    $items = getEenmaligeBestellingItems($bestellingId);
    if (empty($items)) return;

    $eersteBekend = null;
    foreach ($items as $item) {
        if (!$item['onbekend']) { $eersteBekend = $item; break; }
    }
    $ean = ($eersteBekend ?? $items[0])['ean'];

    $lots = [];
    $vervaldatums = [];
    foreach ($items as $item) {
        if ($item['lot'] !== null && $item['lot'] !== '' && !in_array($item['lot'], $lots, true)) $lots[] = $item['lot'];
        if ($item['vervaldatum'] !== null) $vervaldatums[] = $item['vervaldatum'];
    }

    db()->prepare(
        'UPDATE eenmalige_bestellingen SET ean = :ean, lot = :lot, vervaldatum = :vervaldatum, hoeveelheid = :hoeveelheid WHERE id = :id'
    )->execute([
        ':ean' => $ean, ':lot' => $lots ? implode(', ', $lots) : null,
        ':vervaldatum' => $vervaldatums ? min($vervaldatums) : null,
        ':hoeveelheid' => count($items), ':id' => $bestellingId,
    ]);
}

/**
 * Verwerkt een nieuw gescand GS1-blok voor een BESTAANDE eenmalige
 * bestelling: elke regel wordt een eigen item (zie hierboven), i.p.v. ze
 * samen te voegen tot één rij. Zelfde blokkerende two-phase-aanpak als
 * verwerkScan() (includes/transacties.php): zolang niet elke onbekende
 * regel een omschrijving heeft, wordt er NIETS opgeslagen (ook niet de
 * wel-herkende regels) en komt de aanroeper terug met welke regels dat
 * nog missen.
 *
 * "het is namelijk ingescand en dan
 * weten we dat het op voorraad is" -- een HERKENDE regel boekt hier niet
 * meer alleen een itemrij, maar ook een echte Ontvangst-transactie in
 * het normale voorraadsysteem (transactielog, via insertTransactieRegel()
 * uit transacties.php), altijd op de Berging-locatie (de centrale
 * aanvulbron -- zie includes/locaties.php::locatieNaamVoorSlot()). Zo
 * telt dit stuk meteen mee in de gewone voorraadberekeningen (Voorraad-
 * dashboard, Min/Max Advies, etc.), niet alleen op de bestelling zelf.
 * Een ONBEKENDE regel kan nog niet geboekt worden (er bestaat nog geen
 * artikel om aan te boeken) -- dat item krijgt ontvangst_verwerkt = 0 en
 * wordt met terugwerkende kracht alsnog geboekt zodra een beheerder een
 * artikel voor die EAN aanmaakt, zie
 * verwerkAchterstalligeEenmaligeBestellingOntvangsten() hieronder.
 *
 * @return array{success:true, toegevoegd:int}|array{success:false, onbekend:true, onbekendeRegels:array, verwerkt:0}
 */
/**
 * v1.1.21: onbekende barcodes in een patiëntorder krijgen meteen een product,
 * net als bij Ontvangst (maakArtikelenVoorOnbekendeRegels()), met de
 * ingevulde omschrijving als naam en besteltype Eenmalig. Zo staan ze op
 * "Onbekende producten" met Afronden én Koppelen, en wordt de ontvangst
 * meteen geboekt. Bestaande producten blijven ongemoeid.
 */
function maakPatientorderArtikelen(array $onbekend, array $omschrijvingen, ?string $gebruikerNaam, array $lotloos = []): array {
    if (!$onbekend) return ['nieuwBekend' => [], 'nogOnbekend' => []];
    $bestaat = db()->prepare('SELECT 1 FROM artikelen WHERE ean = ?');
    $nieuw = [];
    foreach ($onbekend as $item) {
        if ($item['parsed']['ean'] === '') continue;
        $ean = normalizeEAN($item['parsed']['ean']);
        $bestaat->execute([$ean]);
        if (!$bestaat->fetchColumn()) $nieuw[$ean] = true;
    }
    $r = maakArtikelenVoorOnbekendeRegels($onbekend, $omschrijvingen, $gebruikerNaam, $lotloos);
    $eenmalig = db()->prepare("UPDATE artikelen SET besteltype = 'Eenmalig' WHERE ean = ?");
    foreach ($r['nieuwBekend'] as $b) if (isset($nieuw[$b['artikel']['ean']])) $eenmalig->execute([$b['artikel']['ean']]);
    return $r;
}

function verwerkEenmaligeBestellingGs1Regels(int $bestellingId, string $gs1RawBlock, array $omschrijvingen, ?string $gebruikerNaam = null, ?string $locatie = null, array $lotloos = []): array {
    $lines = preg_split('/\r?\n/', trim($gs1RawBlock, "\" \t\n\r\0\x0B"));
    $split = splitsBekendOnbekend($lines);

    $ontbrekend = ontbrekendeOmschrijvingen($split['onbekend'], $omschrijvingen);
    if (!empty($ontbrekend)) {
        return ['success' => false, 'onbekend' => true, 'onbekendeRegels' => $ontbrekend, 'verwerkt' => 0];
    }

    $insert = db()->prepare(
        'INSERT INTO eenmalige_bestelling_items
            (eenmalige_bestelling_id, ean, productnaam, lot, vervaldatum, onbekend, ontvangst_verwerkt, gs1_raw, aangemaakt_door)
         VALUES (:bestelling_id, :ean, :naam, :lot, :vervaldatum, :onbekend, :ontvangst_verwerkt, :gs1_raw, :door)'
    );

    $tijdstempel = date('Y-m-d H:i:s');
    $batchId = nieuweBatchId();
    // v1.1.10: bij Goederenontvangst de daar gekozen locatie (bijv. de EVAR Kar), anders het magazijn.
    $bergingNaam = ($locatie !== null && trim($locatie) !== '') ? $locatie : (locatieNaamVoorSlot('berging') ?? 'Berging');
    $aangemaakt = maakPatientorderArtikelen($split['onbekend'], $omschrijvingen, $gebruikerNaam, $lotloos);

    foreach (array_merge($split['bekend'], $aangemaakt['nieuwBekend']) as $item) {
        $parsed = $item['parsed'];
        $artikel = $item['artikel'];
        $vervaldatumSql = gs1ExpiryToSqlDate($parsed['expiry']);
        $insert->execute([
            ':bestelling_id' => $bestellingId, ':ean' => $artikel['ean'], ':naam' => $artikel['naam'],
            ':lot' => $parsed['lot'], ':vervaldatum' => $vervaldatumSql,
            ':onbekend' => 0, ':ontvangst_verwerkt' => 1, ':gs1_raw' => $item['line'], ':door' => $gebruikerNaam,
        ]);

        insertTransactieRegel(
            $tijdstempel, $artikel['ean'], $parsed['lot'], $vervaldatumSql, $bergingNaam,
            'Ontvangst', $artikel['hoeveelheid'], $artikel['prijs'], null, null,
            'Patiëntgebonden bestelling #' . $bestellingId, $item['line'], $artikel['naam'], $gebruikerNaam, $batchId
        );
    }
    foreach ($aangemaakt['nogOnbekend'] as $item) {
        $parsed = $item['parsed'];
        // VeiligeEanOfPlaatshouder() (includes/transacties.php) i.p.v.
        // rechtstreeks normalizeEAN($item['line']) -- die laatste gooit
        // een exception voor een niet-EAN-achtige scan (bijv. een per
        // ongeluk gescande QR-code met een URL), wat anders deze hele
        // indiening zou laten vastlopen.
        $ean = $parsed['ean'] !== '' ? normalizeEAN($parsed['ean']) : veiligeEanOfPlaatshouder($item['line'])['ean'];
        $insert->execute([
            ':bestelling_id' => $bestellingId, ':ean' => $ean, ':naam' => null,
            ':lot' => $parsed['lot'], ':vervaldatum' => gs1ExpiryToSqlDate($parsed['expiry']),
            ':onbekend' => 1, ':ontvangst_verwerkt' => 0, ':gs1_raw' => $item['line'], ':door' => $gebruikerNaam,
        ]);
    }

    // Zelfde admin-datakwaliteit-vangnet als elk ander scanformulier: elke
    // onbekende regel komt óók in onbekende_scans terecht, zodat de
    // beheerder 'm terugziet op het "Onbekende Producten"-scherm en er
    // desgewenst een nieuw artikel van kan maken.
    loggeOnbekendeScans($split['onbekend'], $omschrijvingen, $bergingNaam, 'Patiëntgebonden bestelling', $gebruikerNaam);

    herbereekenEenmaligeBestellingRollup($bestellingId);
    splitsGemengdeEenmaligeBestelling($bestellingId, $gebruikerNaam);

    return ['success' => true, 'toegevoegd' => count($split['bekend']) + count($split['onbekend'])];
}

/**
 * Eén bestelregel waarop verschillende producten zijn gescand (een losse
 * bestelling met vrije tekst, bijv. "Gore", die als hele set binnenkomt)
 * wordt opgesplitst: één regel per product binnen dezelfde patiëntorder
 * (aanvraag_id). Anders lijkt het alsof er 10× hetzelfde product besteld is
 * (de rollup zet ean = het eerste gescande product, hoeveelheid = alle items).
 * Elke nieuwe regel krijgt de items van zijn product en als aantal precies
 * wat er gescand is. Onbekende items blijven op de oorspronkelijke regel.
 * Geeft het aantal nieuwe regels terug (0 = niets te splitsen).
 */
function splitsGemengdeEenmaligeBestelling(int $bestellingId, ?string $door = null): int {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM eenmalige_bestellingen WHERE id = ?');
    $st->execute([$bestellingId]);
    $rij = $st->fetch();
    if (!$rij) return 0;
    $perEan = [];
    foreach (getEenmaligeBestellingItems($bestellingId) as $item) {
        if (!$item['onbekend']) $perEan[(string) $item['ean']][] = (int) $item['id'];
    }
    if (count($perEan) < 2) return 0;
    $hoofdEan = isset($perEan[(string) $rij['ean']]) ? (string) $rij['ean'] : (string) array_key_first($perEan);
    $aanvraagId = $rij['aanvraag_id'] ?: bin2hex(random_bytes(16));
    // Wat gescand is, is binnen.
    $status = in_array($rij['status'], ['Aangevraagd', 'Besteld'], true) ? 'Ontvangen' : $rij['status'];

    $eigenTransactie = !$pdo->inTransaction();
    if ($eigenTransactie) $pdo->beginTransaction();
    try {
        $artikel = $pdo->prepare('SELECT productnaam, artikelref FROM artikelen WHERE ean = ?');
        $omschrijving = function (string $ean) use ($artikel): string {
            $artikel->execute([$ean]);
            $a = $artikel->fetch();
            return $a ? $a['productnaam'] . ($a['artikelref'] ? ' (' . $a['artikelref'] . ')' : '') : $ean;
        };
        $insert = $pdo->prepare('INSERT INTO eenmalige_bestellingen
                (aanvraag_id, tijdstempel, patientnummer, artikelomschrijving, ean, hoeveelheid, aantal_aangevraagd, procedure_type, specialist, besteller, opmerking, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $samenvatting = [];
        foreach ($perEan as $ean => $itemIds) {
            if ($ean === $hoofdEan) continue;
            $n = count($itemIds);
            $insert->execute([$aanvraagId, $rij['tijdstempel'], $rij['patientnummer'], $omschrijving($ean), $ean, $n, $n,
                $rij['procedure_type'], $rij['specialist'], $rij['besteller'], $rij['opmerking'], $status]);
            $nieuwId = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE eenmalige_bestelling_items SET eenmalige_bestelling_id = ? WHERE id IN (' . implode(',', array_fill(0, $n, '?')) . ')')
                ->execute(array_merge([$nieuwId], $itemIds));
            herbereekenEenmaligeBestellingRollup($nieuwId);
            $samenvatting[] = "{$n}× $ean";
        }
        $pdo->prepare('UPDATE eenmalige_bestellingen SET aanvraag_id = ?, ean = ?, aantal_aangevraagd = ?, artikelomschrijving = ?, status = ? WHERE id = ?')
            ->execute([$aanvraagId, $hoofdEan, count($perEan[$hoofdEan]), $omschrijving($hoofdEan), $status, $bestellingId]);
        herbereekenEenmaligeBestellingRollup($bestellingId);
        if ($eigenTransactie) $pdo->commit();
    } catch (Throwable $e) {
        if ($eigenTransactie && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    logAudit($door ?? 'systeem', 'patientorder_gesplitst', 'eenmalige_bestelling', (string) $bestellingId,
        "'{$rij['artikelomschrijving']}' opgesplitst per product: " . implode(', ', $samenvatting));
    return count($samenvatting);
}

/**
 * Tegenhanger van de "onbekend"-tak
 * hierboven. Zodra een beheerder alsnog een artikel aanmaakt voor een
 * EAN die eerder als onbekend in een (of meerdere) eenmalige
 * bestelling(en) was gescand -- zie showArtikelToevoegen()/
 * api/artikel_toevoegen.php -- moet dat item niet langer als "onbekend"
 * getoond worden, EN moet de destijds uitgestelde Ontvangst-boeking
 * (er bestond nog geen artikel om aan te boeken) alsnog gebeuren, één
 * transactie per openstaande regel, met terugwerkende kracht.
 *
 * Aan te roepen ALTIJD na een succesvolle addArtikel(), ongeacht waar
 * het artikel vandaan komt (Onbekende Producten-scherm of gewoon
 * handmatig Artikel Toevoegen met precies deze EAN) -- als er geen
 * enkele openstaande regel voor deze EAN bestaat, gebeurt er simpelweg
 * niets.
 *
 * "koppel besteltype Eenmalig sowieso
 * aan producten die worden gescand/aangemaakt binnen Eenmalige
 * bestellingen". Als deze functie hieronder openstaande regels vindt,
 * bestaat dit artikel per definitie ALLEEN omdat het ooit binnen een
 * Eenmalige Bestelling is gescand (zie verwerkEenmaligeBestellingGs1Regels()
 * hierboven: een onbekende regel daar krijgt pas een echt artikel via de
 * Onbekende Producten-omweg) -- dus wordt besteltype hier altijd
 * geforceerd naar 'Eenmalig', ONGEACHT wat er in het aanmaakformulier
 * gekozen was. Een gewoon artikel dat al bestond en toevallig ook een
 * keer voor een eenmalige bestelling gebruikt is, komt hier NIET binnen
 * (dat had immers al een artikel, dus geen "onbekend"-regel om op te
 * wachten), dus blijft gewoon Automatisch/Handmatig zoals het al was.
 */
function verwerkAchterstalligeEenmaligeBestellingOntvangsten(string $ean, ?string $gebruikerNaam = null): void {
    $eanNorm = normalizeEAN($ean);
    $artikel = lookupArtikelen($eanNorm);
    if (!$artikel) return; // defensief: zou niet moeten gebeuren vlak na addArtikel()

    $stmt = db()->prepare(
        'SELECT id, lot, vervaldatum, gs1_raw, eenmalige_bestelling_id
         FROM eenmalige_bestelling_items
         WHERE ean = :ean AND onbekend = 1 AND ontvangst_verwerkt = 0'
    );
    $stmt->execute([':ean' => $eanNorm]);
    $rijen = $stmt->fetchAll();
    if (!$rijen) return;

    db()->prepare('UPDATE artikelen SET besteltype = \'Eenmalig\' WHERE ean = :ean')->execute([':ean' => $eanNorm]);

    $bergingNaam = locatieNaamVoorSlot('berging') ?? 'Berging';
    $tijdstempel = date('Y-m-d H:i:s');
    $batchId = nieuweBatchId();
    $update = db()->prepare(
        'UPDATE eenmalige_bestelling_items SET onbekend = 0, productnaam = :naam, ontvangst_verwerkt = 1 WHERE id = :id'
    );

    $bijgewerkteBestellingen = [];
    foreach ($rijen as $rij) {
        $update->execute([':naam' => $artikel['naam'], ':id' => $rij['id']]);

        insertTransactieRegel(
            $tijdstempel, $artikel['ean'], $rij['lot'], $rij['vervaldatum'], $bergingNaam,
            'Ontvangst', $artikel['hoeveelheid'], $artikel['prijs'], null, null,
            'Patiëntgebonden bestelling #' . $rij['eenmalige_bestelling_id'] . ' (alsnog geboekt na aanmaken artikel)',
            $rij['gs1_raw'], $artikel['naam'], $gebruikerNaam, $batchId
        );

        $bijgewerkteBestellingen[(int) $rij['eenmalige_bestelling_id']] = true;
    }

    foreach (array_keys($bijgewerkteBestellingen) as $bestellingId) {
        herbereekenEenmaligeBestellingRollup($bestellingId);
        // v1.1.21: het item was onbekend en bleef daarom bij het splitsen op
        // de oorspronkelijke regel staan. Nu het een product is: alsnog per
        // product splitsen, anders telt die regel alles als één product
        // (bijv. "7× PLC271000" terwijl er 5 verschillende producten op staan).
        splitsGemengdeEenmaligeBestelling($bestellingId, $gebruikerNaam);
    }
}

/**
 * v1.1.21: herstel van regels waarop al verschillende producten staan (zie
 * hierboven; ontstaan vóór deze versie). Draait na elke migratieronde
 * (includes/installer.php::voerMigratiesUit()); doet niets als er niets te
 * herstellen is. Geeft het aantal herstelde regels terug.
 */
function herstelGemengdePatientorderRegels(): int {
    $ids = db()->query('SELECT eenmalige_bestelling_id FROM eenmalige_bestelling_items WHERE onbekend = 0
                        GROUP BY eenmalige_bestelling_id HAVING COUNT(DISTINCT ean) > 1')->fetchAll(PDO::FETCH_COLUMN);
    $n = 0;
    foreach ($ids as $id) if (splitsGemengdeEenmaligeBestelling((int) $id, 'systeem') > 0) $n++;
    return $n;
}

/**
 * v1.0.82: een eenmalige bestelling is voor een specialist. Een laborant mag
 * alleen gekozen worden bij een procedure die daarvoor is opengezet
 * (procedure_typen.laborant_toegestaan, bv. PICC-lijn) -- zelfde regel als
 * bij Verbruik (includes/transacties.php::verwerkScan()). Geeft een
 * foutmelding terug, of null als het mag. Onbekende namen blokkeren niet.
 */
function eenmaligeSpecialistFout(string $specialistNaam, string $procedureNaam): ?string {
    if ($specialistNaam === '') return null;
    $st = db()->prepare("SELECT rol FROM users WHERE naam = :naam AND rol IN ('specialist', 'laborant')");
    $st->execute([':naam' => $specialistNaam]);
    $rol = $st->fetchColumn();
    if ($rol !== 'laborant') return null;
    if ($procedureNaam !== '') {
        $p = db()->prepare('SELECT laborant_toegestaan FROM procedure_typen WHERE naam = :naam');
        $p->execute([':naam' => $procedureNaam]);
        if ((int) $p->fetchColumn() === 1) return null;
    }
    return 'Een patiëntgebonden bestelling is voor een specialist. Een laborant kan alleen gekozen worden bij een procedure die daarvoor is opengezet (zoals PICC-lijn).';
}

function addEenmaligeBestelling(array $data, ?string $gebruikerNaam = null): array {
    $fout = eenmaligeSpecialistFout(trim((string) ($data['specialist'] ?? '')), trim((string) ($data['procedure_type'] ?? '')));
    if ($fout !== null) return ['success' => false, 'error' => $fout];
    $patientnummer = trim($data['patientnummer'] ?? '');
    $omschrijving = trim($data['artikelomschrijving'] ?? '');
    if ($patientnummer === '') return ['success' => false, 'error' => 'Patiëntnummer is verplicht'];
    if ($omschrijving === '') return ['success' => false, 'error' => 'Artikelomschrijving is verplicht'];

    // Licentiecontrole ("Licentiemodel: geen naam-
    // registratie zonder licentie"): een eenmalige bestelling mag niet op
    // naam van een specialist/laborant zonder geldige licentie gezet
    // worden -- zelfde redenering en cache-kolom als bij
    // includes/transacties.php::verwerkScan(). Onbekende namen blokkeren
    // niet (geen bevoegdheidsbeslissing, gewoon onbekende invoer).
    $specialistNaam = trim((string) ($data['specialist'] ?? ''));
    if ($specialistNaam !== '') {
        $licStmt = db()->prepare("SELECT licentie_geblokkeerd FROM users WHERE naam = :naam AND rol IN ('specialist', 'laborant')");
        $licStmt->execute([':naam' => $specialistNaam]);
        $licRij = $licStmt->fetch();
        if ($licRij && (int) $licRij['licentie_geblokkeerd'] === 1) {
            return ['success' => false, 'error' => "Voor '" . $specialistNaam . "' ontbreekt een geldige licentie -- koppel eerst een activatiecode aan dit account voordat er op naam besteld kan worden."];
        }
    }

    $gs1 = gs1VoorEenmaligeBestelling($data);
    // 'aantal' is alleen gezet als er daadwerkelijk een GS1-scan is
    // meegestuurd (zie gs1VoorEenmaligeBestelling()) -- bij het aanmaken
    // is dat vrijwel nooit het geval (het product is er nog niet), dus
    // valt dit terug op de handmatig aangevraagde hoeveelheid.
    $hoeveelheid = $gs1['aantal'] !== null ? $gs1['aantal'] : max(1, (int) ($data['hoeveelheid'] ?? 1));

    // aanvraag_id/aantal_aangevraagd (v1.1.10): regels van één aanvraag met
    // meerdere producten, zie includes/procedure_catalogus.php.
    db()->prepare(
        'INSERT INTO eenmalige_bestellingen
            (aanvraag_id, tijdstempel, patientnummer, artikelomschrijving, ean, lot, vervaldatum, hoeveelheid, aantal_aangevraagd, procedure_type, specialist, besteller, opmerking, status)
         VALUES (:aanvraag, NOW(), :patientnummer, :omschrijving, :ean, :lot, :vervaldatum, :hoeveelheid, :aangevraagd, :procedure, :specialist, :besteller, :opmerking, \'Aangevraagd\')'
    )->execute([
        ':aanvraag' => $data['aanvraag_id'] ?? null, ':aangevraagd' => isset($data['aantal_aangevraagd']) ? (int) $data['aantal_aangevraagd'] : null,
        ':patientnummer' => $patientnummer, ':omschrijving' => $omschrijving,
        ':ean' => $gs1['ean'], ':lot' => $gs1['lot'], ':vervaldatum' => $gs1['vervaldatum'],
        ':hoeveelheid' => $hoeveelheid,
        ':procedure' => $data['procedure_type'] ?? null, ':specialist' => $data['specialist'] ?? null,
        // Besteller is altijd de ingelogde gebruiker -- niet een vrij,
        // door de client meegestuurd tekstveld.
        // $gebruikerNaam komt van apiRequireWriteAccess() in
        // api/eenmalige_bestelling.php, dus is er in de praktijk altijd;
        // de $data-terugval is alleen voor eventuele directe aanroepen
        // zonder ingelogde gebruiker (bijv. migratiescripts).
        ':besteller' => $gebruikerNaam ?? ($data['besteller'] ?? null), ':opmerking' => $data['opmerking'] ?? null,
    ]);

    $ean = $gs1['ean'];

    if ($gebruikerNaam !== null) {
        // Bewust GEEN patientnummer in de audit-details -- dat is een
        // persoonsgegeven (zie ook toelichting bovenin dit bestand), de
        // koppeling ligt al vast in eenmalige_bestellingen zelf.
        logAudit($gebruikerNaam, 'eenmalige_bestelling_aangemaakt', 'eenmalige_bestelling', $ean, "omschrijving=$omschrijving");
    }

    return ['success' => true, 'message' => 'Patiëntgebonden bestelling aangevraagd'];
}

/**
 * Eén db-rij (eenmalige_bestellingen) naar het array-formaat dat alle
 * lees-functies hieronder teruggeven -- één plek voor de veldmapping
 * i.p.v. hem drie keer te herhalen (lijst/open-lijst/detail).
 */
function eenmaligeBestellingNaarArray(array $r): array {
    return [
        'id' => (int) $r['id'], 'tijdstempel' => $r['tijdstempel'],
        'patientnummer' => $r['patientnummer'], 'artikelomschrijving' => $r['artikelomschrijving'],
        'ean' => $r['ean'], 'lot' => $r['lot'], 'vervaldatum' => $r['vervaldatum'],
        'hoeveelheid' => (int) $r['hoeveelheid'],
        'procedure' => $r['procedure_type'], 'specialist' => $r['specialist'],
        'besteller' => $r['besteller'], 'opmerking' => $r['opmerking'], 'status' => $r['status'],
        'aanvraagId' => $r['aanvraag_id'] ?? null,
    ];
}

/**
 * Laatste 200 eenmalige bestellingen, nieuwste eerst.
 */
function getEenmaligeBestellingen(): array {
    $rows = db()->query(
        'SELECT * FROM eenmalige_bestellingen ORDER BY tijdstempel DESC LIMIT 200'
    )->fetchAll();

    // Catalogusnummer erbij: het overzicht toont per patiëntorder de inhoud.
    return array_map(fn($r) => eenmaligeBestellingNaarArray($r)
        + ['artikelref' => ($r['ean'] ?? null) ? (artikelrefMap()[(string) $r['ean']] ?? '') : ''], $rows);
}

/**
 * Eén eenmalige bestelling, met alle velden (incl. opmerking) -- voor de
 * detailpagina die je bereikt door in Open Orders op een regel te
 * Klikken. : niet meer inline de status wijzigen
 * vanuit het overzicht zelf, maar eerst doorklikken naar de volledige
 * inhoud (ook de opmerkingen, die nergens in het overzicht zelf pasten)
 * en van daaruit bewerken.
 */
function getEenmaligeBestellingDetail(int $id): array {
    $stmt = db()->prepare('SELECT * FROM eenmalige_bestellingen WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $r = $stmt->fetch();
    if (!$r) return ['error' => 'Patiëntgebonden bestelling niet gevonden'];

    $result = eenmaligeBestellingNaarArray($r);

    // Contactadres voor de "Mail specialist"-knop, opgezocht in 'users'
    // i.p.v. de opgeheven 'specialisten'-tabel -- elke specialist/
    // laborant IS nu een account
    // met een echt inlog-e-mailadres, dus is dit vrijwel altijd gevuld,
    // in plaats van het vroegere losse, vaak lege contactveld). Opgezocht
    // via de naam (geen FK, zie de toelichting bovenin dit bestand), en
    // alleen hier nodig (detailpagina), niet in de lijstweergaven.
    // Leeg/null als de specialist geen naam heeft of geen match heeft in
    // Gebruikers -- de frontend laat de mailto dan gewoon een leeg
    // "aan"-veld hebben.
    $result['specialistEmail'] = null;
    if (!empty($r['specialist'])) {
        $stmt = db()->prepare("SELECT email FROM users WHERE naam = :naam AND rol IN ('specialist', 'laborant')");
        $stmt->execute([':naam' => $r['specialist']]);
        $email = $stmt->fetchColumn();
        $result['specialistEmail'] = $email !== false && $email !== null && $email !== '' ? $email : null;
    }

    // Itemlijst (per gescande GS1-regel
    // een eigen EAN/product/lot/vervaldatum) voor de bewerkpagina, naast
    // de vlakke ean/lot/vervaldatum-samenvatting die hierboven al in
    // $result zit (blijft bestaan voor andere weergaven, zie
    // herbereekenEenmaligeBestellingRollup()).
    $result['items'] = getEenmaligeBestellingItems($id);

    return $result;
}

/**
 * Statussen die als "afgerond" gelden -- een eenmalige bestelling in een
 * van deze statussen hoort niet meer thuis in het Open Orders-overzicht,
 * exact dezelfde regel als "Volledig ontvangen" die een reguliere order
 * daar al uit laat verdwijnen (includes/orders.php::openOrderStatusMap()).
 * 'Gebruikt' = het artikel is in de procedure gebruikt (succesvol
 * Afgerond); 'Retourneren' = het artikel is NIET gebruikt
 * en gaat terug (ook afgerond, alleen niet als verbruik).
 */
const EENMALIGE_BESTELLING_AFGEROND = ['Gebruikt', 'Retourneren', 'Op voorraad'];
const EENMALIGE_BESTELLING_STATUSSEN = ['Aangevraagd', 'Besteld', 'Ontvangen', 'Gebruikt', 'Retourneren', 'Op voorraad'];

/**
 * Volledige bewerking (niet alleen de status, maar
 * "de eigenschappen" wijzigen vanaf de detailpagina) -- alle velden
 * inclusief status in één keer, geen los status-only endpoint meer.
 *
 * Gs1VoorEenmaligeBestelling() (die
 * alles samenvoegde tot één ean/lot/vervaldatum) wordt hier niet meer
 * gebruikt -- een nieuwe scan (gs1_raw) wordt nu, VÓÓR er iets anders op
 * deze rij wordt opgeslagen, itemized verwerkt door
 * verwerkEenmaligeBestellingGs1Regels() (nieuwe items + rollup van de
 * vlakke ean/lot/vervaldatum/hoeveelheid-velden). Bevat die scan
 * onbekende barcodes zonder omschrijving, dan wordt -- zelfde
 * alles-of-niets-aanpak als verwerkScan() -- ook de rest van deze
 * bewerking (patiëntnummer/omschrijving/status/etc.) NIET opgeslagen; de
 * aanroeper krijgt terug welke regels nog een omschrijving nodig hebben.
 * Zonder nieuwe scan (gs1_raw leeg) wordt dit hele blok overgeslagen en
 * verandert er niets aan de items/vlakke velden.
 */
function updateEenmaligeBestelling(int $id, array $data, ?string $gebruikerNaam = null): array {
    $patientnummer = trim($data['patientnummer'] ?? '');
    $omschrijving = trim($data['artikelomschrijving'] ?? '');
    $status = $data['status'] ?? '';
    if ($patientnummer === '') return ['success' => false, 'error' => 'Patiëntnummer is verplicht'];
    if ($omschrijving === '') return ['success' => false, 'error' => 'Artikelomschrijving is verplicht'];
    if (!in_array($status, EENMALIGE_BESTELLING_STATUSSEN, true)) {
        return ['success' => false, 'error' => 'Ongeldige status'];
    }

    $gs1Raw = trim((string) ($data['gs1_raw'] ?? ''));
    if ($gs1Raw !== '') {
        $omschrijvingVoor = db()->prepare('SELECT artikelomschrijving FROM eenmalige_bestellingen WHERE id = ?');
        $omschrijvingVoor->execute([$id]);
        $voor = (string) $omschrijvingVoor->fetchColumn();
        $itemResultaat = verwerkEenmaligeBestellingGs1Regels($id, $gs1Raw, (array) ($data['omschrijvingen'] ?? []), $gebruikerNaam, null, (array) ($data['lotloos'] ?? []));
        if (!empty($itemResultaat['onbekend'])) {
            return $itemResultaat;
        }
        // v1.1.21: het formulier mag niet terugdraaien wat het scannen net
        // vastlegde. Wat gescand is, is binnen (zelfde regel als
        // splitsGemengdeEenmaligeBestelling()); en heeft het splitsen de
        // omschrijving vervangen door de productnaam, dan wint die van de
        // oude vrije tekst uit het formulier (bijv. "Gore").
        if (in_array($status, ['Aangevraagd', 'Besteld'], true)) $status = 'Ontvangen';
        $omschrijvingVoor->execute([$id]);
        $na = (string) $omschrijvingVoor->fetchColumn();
        if ($na !== $voor) $omschrijving = $na;
    }

    // Licentiecontrole, zelfde als addEenmaligeBestelling()
    // hierboven -- maar hier alleen afdwingen als het specialist-veld
    // daadwerkelijk WIJZIGT naar een andere naam zonder geldige licentie.
    // Een bestaande, al langer toegewezen specialist die inmiddels
    // geblokkeerd is blijft zo bewerkbaar op elk ander veld (status,
    // opmerking, ...) zonder dat deze update daarop struikelt -- alleen
    // het actief KIEZEN van een geblokkeerde naam wordt geweigerd.
    $specialistNaam = trim((string) ($data['specialist'] ?? ''));
    if ($specialistNaam !== '') {
        $huidigeRij = db()->prepare('SELECT specialist FROM eenmalige_bestellingen WHERE id = :id');
        $huidigeRij->execute([':id' => $id]);
        $huidigeSpecialist = $huidigeRij->fetchColumn();
        if ($specialistNaam !== $huidigeSpecialist) {
            $licStmt = db()->prepare("SELECT licentie_geblokkeerd FROM users WHERE naam = :naam AND rol IN ('specialist', 'laborant')");
            $licStmt->execute([':naam' => $specialistNaam]);
            $licRij = $licStmt->fetch();
            if ($licRij && (int) $licRij['licentie_geblokkeerd'] === 1) {
                return ['success' => false, 'error' => "Voor '" . $specialistNaam . "' ontbreekt een geldige licentie -- koppel eerst een activatiecode aan dit account voordat er op naam besteld kan worden."];
            }
        }
    }

    db()->prepare(
        'UPDATE eenmalige_bestellingen SET
            patientnummer = :patientnummer, artikelomschrijving = :omschrijving,
            procedure_type = :procedure, specialist = :specialist,
            besteller = :besteller, opmerking = :opmerking, status = :status
         WHERE id = :id'
    )->execute([
        ':patientnummer' => $patientnummer, ':omschrijving' => $omschrijving,
        ':procedure' => $data['procedure_type'] ?? null, ':specialist' => $data['specialist'] ?? null,
        ':besteller' => $data['besteller'] ?? null, ':opmerking' => $data['opmerking'] ?? null,
        ':status' => $status, ':id' => $id,
    ]);

    if ($gebruikerNaam !== null) {
        // Zelfde overweging als addEenmaligeBestelling(): bewust GEEN
        // patientnummer in de audit-details, dat is een persoonsgegeven.
        logAudit($gebruikerNaam, 'eenmalige_bestelling_bewerkt', 'eenmalige_bestelling', (string) $id, "status=$status");
    }

    return ['success' => true];
}

/**
 * Eenmalige bestellingen die nog "open" staan (niet Gebruikt/Retourneren),
 * met dagenOpen erbij -- voor het Open Orders-overzicht, naast (niet
 * i.p.v.) de reguliere orders uit includes/orders.php::getOpenOrders().
 * : eenmalige bestellingen waren nergens in een
 * overzicht met statusbeheer zichtbaar, alleen in een platte, alleen-
 * lezen lijst binnen het aanvraagformulier zelf.
 */
function getOpenEenmaligeBestellingen(): array {
    $placeholders = implode(',', array_fill(0, count(EENMALIGE_BESTELLING_AFGEROND), '?'));
    $stmt = db()->prepare("SELECT * FROM eenmalige_bestellingen WHERE status NOT IN ($placeholders) ORDER BY tijdstempel DESC");
    $stmt->execute(EENMALIGE_BESTELLING_AFGEROND);

    $today = new DateTime('today');
    $result = [];
    foreach ($stmt->fetchAll() as $r) {
        $besteldOp = new DateTime($r['tijdstempel']);
        $result[] = array_merge(eenmaligeBestellingNaarArray($r), [
            'datum' => $besteldOp->format('d-m-Y H:i'),
            'dagenOpen' => (int) $today->diff($besteldOp)->format('%a'),
            'artikelref' => ($r['ean'] ?? null) ? (artikelrefMap()[(string) $r['ean']] ?? '') : '',
        ]);
    }

    usort($result, fn($a, $b) => $b['dagenOpen'] <=> $a['dagenOpen']);
    return $result;
}

/**
 * Eigen eenmalige bestellingen: "de widget Mijn Bestellingen moet alle
 * bestellingen VOOR en DOOR de persoon die is ingelogd laten zien".
 * Matcht dus op BEIDE rollen: BESTELLER (wie de aanvraag heeft geplaatst)
 * EN specialist (voor wie de aanvraag klinisch is) -- dat is bewust
 * breder dan de volledige Bestellingen-tabel/'mijn'-filterchip
 * (bestellingenNormaliseer() in assets/js/app.js), die juist naar
 * besteller-only gaat, maar dat is een ander scherm met een andere,
 * expliciet gekozen betekenis van "van mij" -- deze functie hier voedt
 * uitsluitend de Home-widget, die zowel de eigen aanvragen als de
 * aanvragen die klinisch voor de ingelogde gebruiker bestemd zijn moet
 * tonen. Besteller/specialist kunnen dus onafhankelijk
 * van elkaar matchen (OR, geen AND) en een rij die op allebei matcht
 * (besteller = specialist = deze gebruiker) komt vanzelfsprekend maar
 * één keer terug (geen UNION met dubbele rijen, gewoon één WHERE-conditie).
 */
function getEigenEenmaligeBestellingen(string $eigenNaam): array {
    $stmt = db()->prepare('SELECT * FROM eenmalige_bestellingen WHERE besteller = :naam OR specialist = :naam2 ORDER BY tijdstempel DESC LIMIT 200');
    $stmt->execute([':naam' => $eigenNaam, ':naam2' => $eigenNaam]);

    return array_map('eenmaligeBestellingNaarArray', $stmt->fetchAll());
}
