<?php
/**
 * Configureerbare locatienamen + onbeperkt aantal extra
 * Locaties. Stocuro is generiek bedoeld -- niet elke
 * gebruiker heeft een "Interventiekamer" of "Hybride OK" -- dus de vier
 * vaste locatie-"slots" (ik/hybok/kar/berging) zijn herbenoembaar, en
 * daarnaast kunnen er willekeurig veel extra locaties worden toegevoegd
 * (sinds migratie 061 ook in de tabel locaties, met sleutel 'extra_<nr>').
 *
 * De vier vaste slots behouden hun eigen kolommen op `artikelen`
 * (vroeger min_ik/max_ik/etc., nu product_plek) en hun eigen vaste gedrag: 'kar' is mobiel (geen
 * kastlocatie), 'berging' is de centrale aanvulbron (uitgesloten van de
 * boodschappenlijst als bestemming, wél de bron waarmee bijvultekorten
 * worden vergeleken). Dat gedrag verandert niet.
 *
 * Extra locaties gedragen zich altijd als een gewone algemene locatie
 * (zoals 'ik'/'hybok'): eigen min/max per artikel (min optioneel, migratie 044), meegenomen als
 * bestembestemming in de boodschappenlijst, nooit een aanvulbron. Hun
 * min/max staat niet als kolom op `artikelen` (dat zou een nieuwe kolom
 * per locatie vereisen, niet schaalbaar) maar in een aparte tabel
 * (product_plek), opgezocht via includes/plekken.php.
 *
 * Om bestaande code die met een simpele lijst van locatienamen werkt
 * (actieveLocatieNamen() e.d.) niet overal te hoeven aanpassen, worden
 * extra locaties daar gewoon aan toegevoegd na de vier vaste slots.
 * api/locaties.php geeft ze naar de frontend toe als rijen met hetzelfde
 * vorm als de vaste slots, met een gesynthetiseerd "slot"-veld
 * ('extra_<id>') zodat de bestaande frontend-helpers (die op
 * naam/volgorde/actief filteren) ongewijzigd kunnen blijven.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/hernoemingen.php';
require_once __DIR__ . '/plekken.php';

// V2 stap 1e (migratie 061): alle locaties staan in één tabel locaties.
// De vier oorspronkelijke locaties (vast_slot = 1) houden hun vaste rol via
// hun sleutel ('ik', 'hybok', 'kar', 'berging'); extra locaties hebben de
// sleutel 'extra_<nr>'. De functies hieronder geven nog dezelfde vorm terug
// als vroeger, zodat de rest van de code niet verandert.
// Per aanvraag onthouden (v1.1.12, performance): deze twee lijsten werden
// honderden keren per aanvraag opgehaald (o.a. via actieveLocatieNamen() in
// lussen per product). Elke schrijfactie op de tabel locaties staat in dit
// bestand en roept locatiesCacheLeeg() aan, zodat na een wijziging altijd
// opnieuw gelezen wordt.
$GLOBALS['__locatiesCache'] = [];
function locatiesCacheLeeg(): void {
    $GLOBALS['__locatiesCache'] = [];
}

function getLocatieInstellingen(): array {
    return $GLOBALS['__locatiesCache']['vast'] ??= db()->query('SELECT sleutel AS slot, naam, volgorde, actief, laatst_geteld_op, logistiek_automatisch FROM locaties WHERE vast_slot = 1 ORDER BY volgorde')->fetchAll();
}

/**
 * Migratie 048: beheert Logistiek het magazijn (Berging-slot) voor
 * Automatisch-producten? Dan is de magazijnvoorraad van die producten
 * onbekend/onbeperkt -- zie magazijnOnbeperkt() in includes/voorraad.php.
 */
function logistiekBeheertMagazijn(): bool {
    static $waarde = null;
    if ($waarde === null) {
        $waarde = (int) db()->query("SELECT logistiek_automatisch FROM locaties WHERE sleutel = 'berging' AND actief = 1")->fetchColumn() === 1;
    }
    return $waarde;
}

/** Namen van actieve locaties (vaste slots + extra), in volgorde -- vervangt de oude LOCATIES-constante. */
function actieveLocatieNamen(): array {
    $namen = [];
    foreach (getLocatieInstellingen() as $r) {
        if ($r['actief']) $namen[] = $r['naam'];
    }
    foreach (getLocatiesExtra() as $r) {
        if ($r['actief']) $namen[] = $r['naam'];
    }
    return $namen;
}

/**
 * Actieve locatienamen exclusief de 'berging'-slot (die is de aanvulbron,
 * geen bestembestemming) -- vervangt LOCATIES_BESTELLING. Extra locaties
 * zijn altijd wél een bestembestemming (ze gedragen zich als een
 * algemene locatie, nooit als aanvulbron).
 */
function actieveLocatieNamenBestelling(): array {
    $namen = [];
    foreach (getLocatieInstellingen() as $r) {
        if ($r['actief'] && $r['slot'] !== 'berging') $namen[] = $r['naam'];
    }
    foreach (getLocatiesExtra() as $r) {
        if ($r['actief']) $namen[] = $r['naam'];
    }
    return $namen;
}

// ---------------------------------------------------------------------
// Extra locaties -- onbeperkt aantal, naast de vier vaste
// slots hierboven.
// ---------------------------------------------------------------------
function getLocatiesExtra(): array {
    if (isset($GLOBALS['__locatiesCache']['extra'])) return $GLOBALS['__locatiesCache']['extra'];
    $rows = db()->query("SELECT sleutel, naam, volgorde, actief, laatst_geteld_op FROM locaties WHERE vast_slot = 0 ORDER BY volgorde, naam")->fetchAll();
    return $GLOBALS['__locatiesCache']['extra'] = array_map(fn($r) => ['id' => (int) substr($r['sleutel'], 6), 'naam' => $r['naam'], 'volgorde' => $r['volgorde'], 'actief' => $r['actief'], 'laatst_geteld_op' => $r['laatst_geteld_op']], $rows);
}

function voegLocatieToe(string $naam, ?string $gebruikerNaam = null): array {
    $naam = trim($naam);
    if ($naam === '') return ['success' => false, 'error' => 'Naam is verplicht'];

    foreach (getLocatieInstellingen() as $r) {
        if (strcasecmp($r['naam'], $naam) === 0) {
            return ['success' => false, 'error' => 'Er bestaat al een locatie met deze naam'];
        }
    }

    // Nieuwe locaties achteraan (hoogste bestaande volgorde + 1), zowel
    // t.o.v. de vaste slots als t.o.v. andere extra locaties.
    $maxVolgorde = 0;
    foreach (getLocatieInstellingen() as $r) $maxVolgorde = max($maxVolgorde, (int) $r['volgorde']);
    foreach (getLocatiesExtra() as $r) $maxVolgorde = max($maxVolgorde, (int) $r['volgorde']);

    // Volgend vrij nummer voor de sleutel 'extra_<nr>'. Nooit een nummer
    // hergebruiken waar al kasten, plekken of teldatums bij horen.
    $nieuwId = 1 + (int) db()->query("SELECT COALESCE(MAX(CAST(SUBSTRING(sleutel, 7) AS UNSIGNED)), 0) FROM locaties WHERE vast_slot = 0")->fetchColumn();
    $inGebruik = db()->prepare('SELECT (SELECT COUNT(*) FROM kasten WHERE locatie_sleutel = :s1) + (SELECT COUNT(*) FROM product_plek WHERE locatie_sleutel = :s2) + (SELECT COUNT(*) FROM kast_tellingen WHERE locatie_sleutel = :s3)');
    while (true) {
        $s = 'extra_' . $nieuwId;
        $inGebruik->execute([':s1' => $s, ':s2' => $s, ':s3' => $s]);
        if ((int) $inGebruik->fetchColumn() === 0) break;
        $nieuwId++;
    }
    try {
        db()->prepare('INSERT INTO locaties (sleutel, vast_slot, naam, volgorde) VALUES (:s, 0, :naam, :volgorde)')
            ->execute([':s' => 'extra_' . $nieuwId, ':naam' => $naam, ':volgorde' => $maxVolgorde + 1]);
        locatiesCacheLeeg();
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['success' => false, 'error' => 'Er bestaat al een locatie met deze naam'];
        }
        throw $e;
    }
    if ($gebruikerNaam !== null) {
        logAudit($gebruikerNaam, 'locatie_toegevoegd', 'locatie', (string) $nieuwId, "naam=$naam");
    }

    return ['success' => true, 'id' => $nieuwId];
}

function updateLocatieExtra(int $id, string $naam, bool $actief, ?string $gebruikerNaam = null): array {
    $naam = trim($naam);
    if ($naam === '') return ['success' => false, 'error' => 'Naam is verplicht'];

    // (locatie-hernoemen cascade-bug):
    // oude naam opzoeken VOORDAT die overschreven wordt, zodat de
    // hernoeming geregistreerd kan worden -- zie includes/hernoemingen.php.
    $stmtOud = db()->prepare('SELECT naam FROM locaties WHERE sleutel = :s AND vast_slot = 0');
    $stmtOud->execute([':s' => 'extra_' . $id]);
    $oudeNaam = $stmtOud->fetchColumn();

    try {
        db()->prepare('UPDATE locaties SET naam = :naam, actief = :actief WHERE sleutel = :s AND vast_slot = 0')
            ->execute([':naam' => $naam, ':actief' => $actief ? 1 : 0, ':s' => 'extra_' . $id]);
        locatiesCacheLeeg();
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['success' => false, 'error' => 'Er bestaat al een locatie met deze naam'];
        }
        throw $e;
    }

    if ($oudeNaam !== false) {
        registreerHernoeming('locatie', (string) $oudeNaam, $naam);
    }

    if ($gebruikerNaam !== null) {
        logAudit($gebruikerNaam, 'locatie_gewijzigd', 'locatie', 'extra_' . $id, "naam=$naam, actief=" . ($actief ? '1' : '0'));
    }

    return ['success' => true];
}

// Opslag van min/max/kast per product per locatie: zie includes/plekken.php.

/**
 * Naam -> nummer van een extra locatie (sleutel 'extra_<nr>'), of null als de naam een vast slot is (of
 * helemaal niet bestaat). Spiegelbeeld van locatieSlotVoorNaam() hieronder
 * -- gebruikt door includes/minmax.php om bij het toepassen van een
 * min/max-advies op een extra locatie de juiste extra_min_<id>/extra_max_<id>
 * sleutel voor updateArtikelVeld() te synthetiseren.
 */
function locatieExtraIdVoorNaam(string $naam): ?int {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (getLocatiesExtra() as $r) $cache[$r['naam']] = (int) $r['id'];
    }
    return $cache[$naam] ?? null;
}

/** Naam -> slot, met een kleine statische cache binnen één request. */
function locatieSlotVoorNaam(string $naam): ?string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (getLocatieInstellingen() as $r) $cache[$r['naam']] = $r['slot'];
    }
    return $cache[$naam] ?? null;
}

function locatieNaamVoorSlot(string $slot): ?string {
    foreach (getLocatieInstellingen() as $r) {
        if ($r['slot'] === $slot) return $r['naam'];
    }
    return null;
}

/**
 * ("het is niet heel waarschijnlijk dat
 * ik de hele berging in 1 keer ga scannen"): distincte kastlocatie-
 * waarden binnen ÉÉN specifieke locatie -- in tegenstelling tot
 * getKastlocatieSuggesties() (includes/artikelen.php), die een globale
 * suggestielijst over ALLE locaties heen geeft (puur voor het invulveld
 * bij Artikel Toevoegen/bewerken), is deze functie bedoeld om bij een
 * vrijwillige herhaalde voorraadtelling (zie includes/telling.php) een
 * keuzelijst van "welke kasten bestaan er binnen deze ene locatie" te
 * tonen, zodat een laborant een kastcontrole kan beperken tot bijv.
 * "Berging - Plank A3" i.p.v. verplicht de hele Berging in één keer te
 * moeten scannen.
 *
 * Zelfde vaste-slot-vs-extra-locatie-onderscheid als artikelKastlocatie()
 * (includes/voorraad.php): 'kar' is mobiel en heeft geen kastlocatie
 * (geeft altijd een lege lijst), de drie overige vaste slots lezen
 * product_plek (zie includes/plekken.php).
 */
function kastlocatiesVoorLocatie(string $locatieNaam, bool $zonderKarren = false): array {
    // Magazijn beheerd door Logistiek: kasten met alleen Automatisch-
    // producten zijn niet aan ons om te tellen (migratie 048).
    $zonderAutomatisch = locatieSlotVoorNaam($locatieNaam) === 'berging' && logistiekBeheertMagazijn();
    if (!plekLocatieHeeftKasten($locatieNaam)) return [];
    $kasten = metAangemaakteKasten($locatieNaam, plekKastNamen($locatieNaam, $zonderAutomatisch));
    if ($zonderKarren) {
        // Een kar met laden is zelf geen kast om te tellen of te vullen: alleen de laden.
        $indeling = plekKastIndeling($locatieNaam);
        $kasten = array_values(array_filter($kasten, fn($k) => ($indeling[$k]['kinderen'] ?? 0) === 0));
    }
    return $kasten;
}

/** Namen van de vooraf aangemaakte kasten op een locatie (migratie 053). */
function aangemaakteKasten(string $locatieNaam): array {
    $sleutel = locatieSleutel($locatieNaam);
    if ($sleutel === null) return [];
    try {
        $stmt = db()->prepare('SELECT naam FROM kasten WHERE locatie_sleutel = :s');
        $stmt->execute([':s' => $sleutel]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return []; // tabel nog niet gemigreerd
    }
}

/** Kastenlijst aangevuld met de vooraf aangemaakte (lege) kasten, natuurlijk gesorteerd. */
function metAangemaakteKasten(string $locatieNaam, array $kasten): array {
    $alle = array_values(array_unique(array_merge(array_map('strval', $kasten), aangemaakteKasten($locatieNaam))));
    usort($alle, 'strnatcasecmp');
    return $alle;
}

/** Nieuwe (lege) kast aanmaken op een locatie, voor Inventarisatie en kastcontrole. */
function kastToevoegen(string $locatieNaam, string $naam, ?string $gebruikerNaam = null): array {
    $naam = trim($naam);
    if ($naam === '') return ['success' => false, 'error' => 'Vul een kastnaam in'];
    if (mb_strlen($naam) > 100) return ['success' => false, 'error' => 'Kastnaam is te lang'];
    $sleutel = locatieSleutel($locatieNaam);
    if ($sleutel === null) return ['success' => false, 'error' => 'Onbekende locatie'];
    foreach (kastlocatiesVoorLocatie($locatieNaam) as $bestaand) {
        if (mb_strtolower((string) $bestaand) === mb_strtolower($naam)) {
            return ['success' => false, 'error' => "Kast \"$bestaand\" bestaat al op $locatieNaam"];
        }
    }
    db()->prepare('INSERT INTO kasten (locatie_sleutel, naam) VALUES (:s, :n)')->execute([':s' => $sleutel, ':n' => $naam]);
    if ($gebruikerNaam !== null) logAudit($gebruikerNaam, 'kast_aangemaakt', 'locatie', $locatieNaam, $naam);
    return ['success' => true];
}

/** Een lege kast weghalen. Kasten met producten blijven (die volgen uit de producten). */
function kastVerwijderen(string $locatieNaam, string $naam, ?string $gebruikerNaam = null): array {
    $sleutel = locatieSleutel($locatieNaam);
    if (!plekLocatieHeeftKasten($locatieNaam) || $sleutel === null) return ['success' => false, 'error' => 'Onbekende locatie'];
    if (plekEansInKast($locatieNaam, $naam) || plekKastVoorraadPerLot($locatieNaam, $naam)) {
        return ['success' => false, 'error' => 'Deze kast bevat nog producten. Geef die eerst een andere kast, of hernoem de kast.'];
    }
    db()->prepare('DELETE FROM kasten WHERE locatie_sleutel = :s AND naam = :n')->execute([':s' => $sleutel, ':n' => $naam]);
    db()->prepare('DELETE FROM kast_tellingen WHERE locatie_sleutel = :s AND kastlocatie = :n')->execute([':s' => $sleutel, ':n' => $naam]);
    if ($gebruikerNaam !== null) logAudit($gebruikerNaam, 'kast_verwijderd', 'locatie', $locatieNaam, $naam);
    return ['success' => true];
}

/**
 * Producten in één kast op één locatie, met de voorraad op die locatie --
 * voor het uitklappen van een kast onder Beheer -> Locaties.
 */
function kastProducten(string $locatieNaam, string $kast): array {
    // v1.1.24: lege kastnaam = producten die hier nog geen kastlocatie hebben.
    $zonderKast = trim($kast) === '';
    $inKast = [];
    if ($zonderKast) {
        $eans = array_flip(productenZonderKast($locatieNaam));
    } else {
        // V2 stap 1c: voorraad en min/max van deze kast; de status volgt de
        // hele locatie (zoals op de voorraadlijsten).
        $eans = array_flip(plekEansInKast($locatieNaam, $kast));
        foreach (plekKastVoorraadPerLot($locatieNaam, $kast) as $r) {
            $inKast[$r['ean']] = ($inKast[$r['ean']] ?? 0) + $r['huidig'];
            $eans[$r['ean']] = true;
        }
    }
    if (!$eans) return [];

    $voorraad = [];
    foreach (voorraadStatus() as $r) {
        if ($r['locatie'] === $locatieNaam && isset($eans[(string) $r['ean']])) $voorraad[(string) $r['ean']] = $r;
    }
    if ($zonderKast) foreach ($voorraad as $ean => $r) $inKast[$ean] = (int) $r['huidig'];
    $artikelen = artikelenMap();
    $rijen = [];
    foreach (array_keys($eans) as $ean) {
        $ean = (string) $ean;
        $a = $artikelen[$ean] ?? null;
        if ($a === null) continue;
        $min = 0; $max = 0; $vast = false; $aantalKasten = 0;
        foreach (plekKastenVan($ean, $locatieNaam) as $k) {
            if ($zonderKast) { $min += $k['min']; $max += $k['max']; continue; }
            $aantalKasten++;
            if (mb_strtolower($k['kast']) === mb_strtolower($kast)) { $min = $k['min']; $max = $k['max']; $vast = $k['vast']; }
        }
        $rijen[] = [
            'ean' => $ean, 'naam' => $a['productnaam'], 'categorie' => $a['categorie'] ?? '',
            'producent' => $a['producent'] ?? '', 'status' => $a['status'] ?? 'Actief',
            'besteltype' => $a['besteltype'] ?? '',
            'eenhedenPerDoos' => !empty($a['eenheden_per_doos']) ? (int) $a['eenheden_per_doos'] : null,
            'foto' => !empty($a['foto_data']) ? 'data:' . ($a['foto_mime'] ?: 'image/jpeg') . ';base64,' . base64_encode($a['foto_data']) : null,
            'huidig' => (int) ($inKast[$ean] ?? 0), 'min' => $min, 'max' => $max,
            'vasteKast' => $vast, 'aantalKasten' => $aantalKasten,
            'huidigLocatie' => (int) ($voorraad[$ean]['huidig'] ?? 0),
            'voorraadStatus' => $voorraad[$ean]['voorraadStatus'] ?? '',
        ];
    }
    return sorteerArtikelRijen($rijen, $artikelen);
}

function updateLocatieInstelling(string $slot, string $naam, bool $actief, ?string $gebruikerNaam = null, ?bool $logistiekAutomatisch = null): array {
    $naam = trim($naam);
    if ($naam === '') return ['success' => false, 'error' => 'Naam is verplicht'];
    if (!in_array($slot, ['ik', 'hybok', 'kar', 'berging'], true)) {
        return ['success' => false, 'error' => 'Onbekende locatie-slot'];
    }

    // (locatie-hernoemen cascade-bug):
    // oude naam opzoeken VOORDAT die overschreven wordt, zie
    // includes/hernoemingen.php.
    $oudeNaam = locatieNaamVoorSlot($slot);

    db()->prepare('UPDATE locaties SET naam = :naam, actief = :actief WHERE sleutel = :slot AND vast_slot = 1')
        ->execute([':naam' => $naam, ':actief' => $actief ? 1 : 0, ':slot' => $slot]);
    locatiesCacheLeeg();
    // Alleen zinvol voor het magazijn (Berging-slot), zie logistiekBeheertMagazijn().
    if ($slot === 'berging' && $logistiekAutomatisch !== null) {
        db()->prepare("UPDATE locaties SET logistiek_automatisch = :v WHERE sleutel = 'berging'")
            ->execute([':v' => $logistiekAutomatisch ? 1 : 0]);
        locatiesCacheLeeg();
    }

    if ($oudeNaam !== null) {
        registreerHernoeming('locatie', $oudeNaam, $naam);
    }

    if ($gebruikerNaam !== null) {
        logAudit($gebruikerNaam, 'locatie_gewijzigd', 'locatie', $slot, "naam=$naam, actief=" . ($actief ? '1' : '0')
            . ($slot === 'berging' && $logistiekAutomatisch !== null ? ', logistiek_automatisch=' . ($logistiekAutomatisch ? '1' : '0') : ''));
    }

    return ['success' => true];
}

/**
 * Zet laatst_geteld_op (kastcontrole, zie includes/taken.php) voor een
 * locatie op basis van naam -- werkt zowel voor een vast slot als een
 * extra locatie, dus de aanroeper (includes/telling.php) hoeft dat
 * onderscheid niet te kennen.
 */
/**
 * Vaste sleutel voor een locatie die een hernoeming overleeft: het slot
 * ('ik', 'hybok', 'kar', 'berging') of 'extra_<id>'. null = onbekend.
 */
function locatieSleutel(string $locatieNaam): ?string {
    $slot = locatieSlotVoorNaam($locatieNaam);
    if ($slot !== null) return $slot;
    $id = locatieExtraIdVoorNaam($locatieNaam);
    return $id !== null ? 'extra_' . $id : null;
}

/** Laatst-geteld voor één kast binnen een locatie (migratie 046). */
function zetKastLaatstGeteld(string $locatieNaam, string $kastlocatie, string $tijdstempel): void {
    $sleutel = locatieSleutel($locatieNaam);
    if ($sleutel === null || trim($kastlocatie) === '') return;
    db()->prepare(
        'INSERT INTO kast_tellingen (locatie_sleutel, kastlocatie, laatst_geteld_op) VALUES (:s, :k, :t)
         ON DUPLICATE KEY UPDATE laatst_geteld_op = VALUES(laatst_geteld_op)'
    )->execute([':s' => $sleutel, ':k' => trim($kastlocatie), ':t' => $tijdstempel]);
}

/** [locatie_sleutel][kastlocatie] => laatst_geteld_op */
function kastLaatstGeteldMap(): array {
    $map = [];
    foreach (db()->query('SELECT locatie_sleutel, kastlocatie, laatst_geteld_op FROM kast_tellingen')->fetchAll() as $r) {
        $map[$r['locatie_sleutel']][$r['kastlocatie']] = $r['laatst_geteld_op'];
    }
    return $map;
}

/**
 * Beheer -> Locaties: alle kasten per actieve locatie, met het aantal
 * producten dat er een kastlocatie heeft. Bewust ALLE producten (ook
 * Automatisch in een door Logistiek beheerd magazijn) -- dit is het
 * naambeheer, niet de tellijst.
 * @return list<array{locatie:string, kasten:list<array{naam:string, aantal:int}>}>
 */
/**
 * v1.1.24: producten die op deze locatie voorraad of een min/max hebben,
 * maar nog geen enkele kast (Locaties -> "Nog geen kastlocatie").
 * @return list<string>
 */
function productenZonderKast(string $locatieNaam): array {
    $sleutel = plekSleutel($locatieNaam);
    if ($sleutel === null) return [];
    $uit = [];
    foreach (voorraadStatus() as $r) {
        if ($r['locatie'] !== $locatieNaam) continue;
        if ((int) $r['huidig'] <= 0 && (int) $r['min'] <= 0 && (int) $r['max'] <= 0) continue;
        $ean = (string) $r['ean'];
        $heeftKast = false;
        foreach (plekCache()[$ean][$sleutel]['kasten'] ?? [] as $k) if (($k['kastId'] ?? null) !== null) { $heeftKast = true; break; }
        if (!$heeftKast) $uit[] = $ean;
    }
    return $uit;
}

function kastenOverzicht(): array {
    $result = [];
    foreach (actieveLocatieNamen() as $locatie) {
        if (!plekLocatieHeeftKasten($locatie)) continue;
        $kasten = plekKastAantallen($locatie);
        // Vooraf aangemaakte, nog lege kasten (migratie 053).
        $metProducten = array_column($kasten, 'naam');
        foreach (aangemaakteKasten($locatie) as $naam) {
            if (!in_array($naam, $metProducten, true)) $kasten[] = ['naam' => (string) $naam, 'aantal' => 0];
        }
        // V2 stap 1d: kar met laden en vlaggen erbij; laden direct onder hun kar.
        $indeling = plekKastIndeling($locatie);
        foreach ($kasten as &$k) {
            $i = $indeling[$k['naam']] ?? null;
            $k += ['ouder' => $i['ouder'] ?? null, 'kinderen' => $i['kinderen'] ?? 0, 'noodvoorraad' => $i['nood'] ?? false, 'scanKeuze' => $i['scan'] ?? false];
        }
        unset($k);
        usort($kasten, function ($a, $b) {
            $ka = $a['ouder'] ?? $a['naam'];
            $kb = $b['ouder'] ?? $b['naam'];
            return strnatcasecmp($ka, $kb) ?: (($a['ouder'] !== null) <=> ($b['ouder'] !== null)) ?: strnatcasecmp($a['naam'], $b['naam']);
        });
        $result[] = ['locatie' => $locatie, 'kasten' => $kasten, 'zonderKast' => count(productenZonderKast($locatie))];
    }
    return $result;
}

/**
 * Hernoemt een kast binnen ÉÉN locatie (Kast 1 op de ene kamer is niet
 * Kast 1 op de andere): de kastlocatie van elk product op die locatie, en
 * de teldatum in kast_tellingen. Bestaat de nieuwe naam al op deze
 * locatie, dan worden de twee kasten samengevoegd (de recentste teldatum
 * blijft staan).
 */
function hernoemKast(string $locatieNaam, string $oud, string $nieuw, ?string $gebruikerNaam = null): array {
    $oud = trim($oud);
    $nieuw = trim($nieuw);
    if ($oud === '' || $nieuw === '') return ['success' => false, 'error' => 'Oude en nieuwe kastnaam zijn verplicht'];
    if (mb_strlen($nieuw) > 100) return ['success' => false, 'error' => 'Kastnaam is te lang'];
    if ($oud === $nieuw) return ['success' => true, 'aantal' => 0];
    if (!plekLocatieHeeftKasten($locatieNaam)) return ['success' => false, 'error' => 'Onbekende locatie'];

    $pdo = db();
    $samengevoegd = count(plekEansInKast($locatieNaam, $nieuw)) > 0;

    $eigen = !$pdo->inTransaction();
    if ($eigen) $pdo->beginTransaction();
    try {
        $aantal = plekHernoemKast($locatieNaam, $oud, $nieuw);

        $sleutel = locatieSleutel($locatieNaam);
        if ($sleutel !== null) {
            // De kast zelf (tabel kasten) is al hernoemd/samengevoegd door plekHernoemKast().
            $data = $pdo->prepare('SELECT kastlocatie, laatst_geteld_op FROM kast_tellingen WHERE locatie_sleutel = :s AND kastlocatie IN (:oud, :nieuw)');
            $data->execute([':s' => $sleutel, ':oud' => $oud, ':nieuw' => $nieuw]);
            $datums = array_column($data->fetchAll(), 'laatst_geteld_op');
            if ($datums) {
                $pdo->prepare('DELETE FROM kast_tellingen WHERE locatie_sleutel = :s AND kastlocatie IN (:oud, :nieuw)')
                    ->execute([':s' => $sleutel, ':oud' => $oud, ':nieuw' => $nieuw]);
                $pdo->prepare('INSERT INTO kast_tellingen (locatie_sleutel, kastlocatie, laatst_geteld_op) VALUES (:s, :k, :t)')
                    ->execute([':s' => $sleutel, ':k' => $nieuw, ':t' => max($datums)]);
            }
        }
        if ($gebruikerNaam !== null) {
            logAudit($gebruikerNaam, 'kast_hernoemd', 'locatie', $locatieNaam,
                "\"$oud\" -> \"$nieuw\" ($aantal product(en)" . ($samengevoegd ? ', samengevoegd' : '') . ')');
        }
        if ($eigen) $pdo->commit();
    } catch (Throwable $e) {
        if ($eigen && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return ['success' => true, 'aantal' => $aantal, 'samengevoegd' => $samengevoegd];
}

/**
 * Kast onder een andere kast hangen (een lade onder een kar), of weer los
 * ($ouder = ''). Eén niveau: een kar hangt zelf nergens onder en een lade
 * heeft geen laden.
 */
function kastOuderZetten(string $locatieNaam, string $kast, string $ouder, ?string $gebruikerNaam = null): array {
    $indeling = plekKastIndeling($locatieNaam);
    $deze = $indeling[$kast] ?? null;
    if ($deze === null) return ['success' => false, 'error' => 'Onbekende kast'];
    $ouderId = null;
    if (trim($ouder) !== '') {
        $o = $indeling[$ouder] ?? null;
        if ($o === null || $o['id'] === $deze['id']) return ['success' => false, 'error' => 'Kies een andere kast'];
        if ($o['ouder'] !== null) return ['success' => false, 'error' => "\"$ouder\" hoort zelf al bij \"{$o['ouder']}\""];
        if ($deze['kinderen'] > 0) return ['success' => false, 'error' => "\"$kast\" heeft zelf laden"];
        if (plekEansInKast($locatieNaam, $ouder)) return ['success' => false, 'error' => "In \"$ouder\" liggen producten; kies een kast zonder producten als kar"];
        $ouderId = $o['id'];
    }
    db()->prepare('UPDATE kasten SET ouder_id = :o WHERE id = :id')->execute([':o' => $ouderId, ':id' => $deze['id']]);
    if ($gebruikerNaam !== null) logAudit($gebruikerNaam, 'kast_indeling', 'locatie', $locatieNaam, $ouderId ? "\"$kast\" onder \"$ouder\"" : "\"$kast\" los");
    return ['success' => true];
}

function zetLaatstGeteld(string $locatieNaam, string $tijdstempel): void {
    db()->prepare('UPDATE locaties SET laatst_geteld_op = :t WHERE naam = :naam')
        ->execute([':t' => $tijdstempel, ':naam' => $locatieNaam]);
    locatiesCacheLeeg();
}
