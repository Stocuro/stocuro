<?php
/**
 * Configureerbare locatienamen + onbeperkt aantal extra
 * Locaties. Stocuro is generiek bedoeld -- niet elke
 * gebruiker heeft een "Interventiekamer" of "Hybride OK" -- dus de vier
 * vaste locatie-"slots" (ik/hybok/kar/berging) zijn herbenoembaar, en
 * daarnaast kunnen er willekeurig veel extra locaties worden toegevoegd
 * (tabel locaties_extra).
 *
 * De vier vaste slots behouden hun eigen kolommen op `artikelen`
 * (min_ik/max_ik/etc.) en hun eigen vaste gedrag: 'kar' is mobiel (geen
 * kastlocatie), 'berging' is de centrale aanvulbron (uitgesloten van de
 * boodschappenlijst als bestemming, wél de bron waarmee bijvultekorten
 * worden vergeleken). Dat gedrag verandert niet.
 *
 * Extra locaties gedragen zich altijd als een gewone algemene locatie
 * (zoals 'ik'/'hybok'): eigen min/max per artikel (min optioneel, migratie 044), meegenomen als
 * bestembestemming in de boodschappenlijst, nooit een aanvulbron. Hun
 * min/max staat niet als kolom op `artikelen` (dat zou een nieuwe kolom
 * per locatie vereisen, niet schaalbaar) maar in een aparte tabel
 * (artikel_locatie_extra), opgezocht via artikelLocatieExtraMinMax().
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

function getLocatieInstellingen(): array {
    return db()->query('SELECT slot, naam, volgorde, actief, laatst_geteld_op, logistiek_automatisch FROM locatie_instellingen ORDER BY volgorde')->fetchAll();
}

/**
 * Migratie 048: beheert Logistiek het magazijn (Berging-slot) voor
 * Automatisch-producten? Dan is de magazijnvoorraad van die producten
 * onbekend/onbeperkt -- zie magazijnOnbeperkt() in includes/voorraad.php.
 */
function logistiekBeheertMagazijn(): bool {
    static $waarde = null;
    if ($waarde === null) {
        $waarde = (int) db()->query("SELECT logistiek_automatisch FROM locatie_instellingen WHERE slot = 'berging' AND actief = 1")->fetchColumn() === 1;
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
    return db()->query('SELECT id, naam, volgorde, actief, laatst_geteld_op FROM locaties_extra ORDER BY volgorde, naam')->fetchAll();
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

    try {
        db()->prepare('INSERT INTO locaties_extra (naam, volgorde) VALUES (:naam, :volgorde)')
            ->execute([':naam' => $naam, ':volgorde' => $maxVolgorde + 1]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['success' => false, 'error' => 'Er bestaat al een locatie met deze naam'];
        }
        throw $e;
    }

    $nieuwId = (int) db()->lastInsertId();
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
    $stmtOud = db()->prepare('SELECT naam FROM locaties_extra WHERE id = :id');
    $stmtOud->execute([':id' => $id]);
    $oudeNaam = $stmtOud->fetchColumn();

    try {
        db()->prepare('UPDATE locaties_extra SET naam = :naam, actief = :actief WHERE id = :id')
            ->execute([':naam' => $naam, ':actief' => $actief ? 1 : 0, ':id' => $id]);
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

/**
 * Min/max voor een artikel op een extra (niet-vaste) locatie, in-memory
 * gecached voor de rest van dit request. Voorkomt een N+1-queryprobleem:
 * dit wordt aangeroepen vanuit artikelMinMax() binnen een dubbele lus
 * over elk artikel x elke actieve locatie (voorraadStatus()).
 *
 * Extra locaties gedragen zich als een kamer (nooit als aanvulbron):
 * min is optioneel (0 = bijvullen tot max zodra er iets ontbreekt), zie
 * locatieHeeftGat() in includes/voorraad.php.
 */
function artikelLocatieExtraMinMax(string $ean, string $locatieNaam): array {
    $rij = artikelLocatieExtraCache()[$ean][$locatieNaam] ?? null;
    return $rij ? [$rij['min'], $rij['max']] : [0, 0];
}

function artikelLocatieExtraKastlocatie(string $ean, string $locatieNaam): string {
    return artikelLocatieExtraCache()[$ean][$locatieNaam]['kast'] ?? '';
}

/**
 * Gedeelde per-request cache van artikel_locatie_extra (max + kastlocatie
 * per ean+locatienaam). $vernieuw = true leegt de cache: nodig na een
 * schrijfactie die in HETZELFDE verzoek nog gelezen wordt, zoals de
 * Inventarisatie (includes/inventarisatie.php), die eerst de kastlocatie
 * zet en daarna de telling draait.
 */
function artikelLocatieExtraCache(bool $vernieuw = false): array {
    static $cache = null;
    if ($vernieuw) {
        $cache = null;
        return [];
    }
    if ($cache === null) {
        $cache = [];
        $rows = db()->query(
            'SELECT ale.ean, le.naam AS locatie_naam, ale.min_aantal, ale.max_aantal, ale.kastlocatie
             FROM artikel_locatie_extra ale
             JOIN locaties_extra le ON le.id = ale.locatie_extra_id'
        )->fetchAll();
        foreach ($rows as $r) {
            $cache[$r['ean']][$r['locatie_naam']] = ['min' => (int) $r['min_aantal'], 'max' => (int) $r['max_aantal'], 'kast' => (string) ($r['kastlocatie'] ?? '')];
        }
    }
    return $cache;
}

/**
 * Overzicht van alle actieve extra locaties voor één artikel, met
 * min/max (0 als er nog geen rij bestaat) -- gebruikt door
 * getArtikelEditData() om het generieke bewerk-formulier aan te vullen.
 */
function getArtikelLocatieExtraOverzicht(string $ean): array {
    $stmt = db()->prepare(
        'SELECT locatie_extra_id, min_aantal, max_aantal, kastlocatie FROM artikel_locatie_extra WHERE ean = :ean'
    );
    $stmt->execute([':ean' => $ean]);
    $bestaand = [];
    foreach ($stmt->fetchAll() as $r) $bestaand[(int) $r['locatie_extra_id']] = $r;

    $result = [];
    foreach (getLocatiesExtra() as $loc) {
        if (!$loc['actief']) continue;
        $b = $bestaand[(int) $loc['id']] ?? null;
        $result[] = [
            'locatie_extra_id' => (int) $loc['id'],
            'locatie_naam' => $loc['naam'],
            'min_aantal' => $b ? (int) $b['min_aantal'] : 0,
            'max_aantal' => $b ? (int) $b['max_aantal'] : 0,
            'kastlocatie' => $b['kastlocatie'] ?? null,
        ];
    }
    return $result;
}

// $min (migratie 044, optionele kamer-min): null = bestaande min
// ongemoeid laten (0 bij een nieuwe rij).
function setArtikelLocatieExtra(string $ean, int $locatieExtraId, int $max, ?string $kastlocatie, ?int $min = null): void {
    db()->prepare(
        'INSERT INTO artikel_locatie_extra (ean, locatie_extra_id, min_aantal, max_aantal, kastlocatie)
         VALUES (:ean, :loc, :min, :max, :kastlocatie)
         ON DUPLICATE KEY UPDATE max_aantal = VALUES(max_aantal), kastlocatie = VALUES(kastlocatie)'
         . ($min !== null ? ', min_aantal = VALUES(min_aantal)' : '')
    )->execute([
        ':ean' => $ean, ':loc' => $locatieExtraId, ':min' => max(0, (int) $min),
        ':max' => max(0, $max), ':kastlocatie' => $kastlocatie,
    ]);
}

/**
 * Naam -> locaties_extra.id, of null als de naam een vast slot is (of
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
 * artikelen.locatie_ik/locatie_berging/locatie_hybok, een extra locatie
 * leest artikel_locatie_extra.kastlocatie via locatieExtraIdVoorNaam().
 */
function kastlocatiesVoorLocatie(string $locatieNaam): array {
    $slot = locatieSlotVoorNaam($locatieNaam);

    if ($slot !== null) {
        $kolom = match ($slot) {
            'ik' => 'locatie_ik',
            'berging' => 'locatie_berging',
            'hybok' => 'locatie_hybok',
            'kar' => 'locatie_kar', // ook de kar heeft kasten (migratie 047)
            default => null,
        };
        if ($kolom === null) return [];
        // Magazijn beheerd door Logistiek: kasten met alleen Automatisch-
        // producten zijn niet aan ons om te tellen (migratie 048).
        $filter = ($slot === 'berging' && logistiekBeheertMagazijn()) ? " AND besteltype <> 'Automatisch'" : '';
        $stmt = db()->query(
            "SELECT DISTINCT $kolom AS v FROM artikelen WHERE $kolom IS NOT NULL AND $kolom <> ''$filter ORDER BY $kolom"
        );
        return metAangemaakteKasten($locatieNaam, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    $locatieExtraId = locatieExtraIdVoorNaam($locatieNaam);
    if ($locatieExtraId === null) return [];
    $stmt = db()->prepare(
        'SELECT DISTINCT kastlocatie AS v FROM artikel_locatie_extra
         WHERE locatie_extra_id = :id AND kastlocatie IS NOT NULL AND kastlocatie <> \'\'
         ORDER BY kastlocatie'
    );
    $stmt->execute([':id' => $locatieExtraId]);
    return metAangemaakteKasten($locatieNaam, $stmt->fetchAll(PDO::FETCH_COLUMN));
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
    $o = kastOpslag($locatieNaam);
    $sleutel = locatieSleutel($locatieNaam);
    if ($o === null || $sleutel === null) return ['success' => false, 'error' => 'Onbekende locatie'];
    $tel = db()->prepare("SELECT COUNT(*) FROM {$o['tabel']} WHERE {$o['waar']} AND {$o['kolom']} = :k");
    $tel->execute($o['params'] + [':k' => $naam]);
    if ((int) $tel->fetchColumn() > 0) {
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
    $o = kastOpslag($locatieNaam);
    if ($o === null) return [];
    $stmt = db()->prepare("SELECT ean FROM {$o['tabel']} WHERE {$o['waar']} AND {$o['kolom']} = :k");
    $stmt->execute($o['params'] + [':k' => $kast]);
    $eans = array_flip(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    if (!$eans) return [];

    $voorraad = [];
    foreach (voorraadStatus() as $r) {
        if ($r['locatie'] === $locatieNaam && isset($eans[(string) $r['ean']])) $voorraad[(string) $r['ean']] = $r;
    }
    $artikelen = artikelenMap();
    $rijen = [];
    foreach (array_keys($eans) as $ean) {
        $ean = (string) $ean;
        $a = $artikelen[$ean] ?? null;
        if ($a === null) continue;
        [$min, $max] = artikelMinMax($a, $locatieNaam);
        $rijen[] = [
            'ean' => $ean, 'naam' => $a['productnaam'], 'categorie' => $a['categorie'] ?? '',
            'producent' => $a['producent'] ?? '', 'status' => $a['status'] ?? 'Actief',
            'besteltype' => $a['besteltype'] ?? '',
            'foto' => !empty($a['foto_data']) ? 'data:' . ($a['foto_mime'] ?: 'image/jpeg') . ';base64,' . base64_encode($a['foto_data']) : null,
            'huidig' => (int) ($voorraad[$ean]['huidig'] ?? 0), 'min' => $min, 'max' => $max,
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

    db()->prepare('UPDATE locatie_instellingen SET naam = :naam, actief = :actief WHERE slot = :slot')
        ->execute([':naam' => $naam, ':actief' => $actief ? 1 : 0, ':slot' => $slot]);
    // Alleen zinvol voor het magazijn (Berging-slot), zie logistiekBeheertMagazijn().
    if ($slot === 'berging' && $logistiekAutomatisch !== null) {
        db()->prepare("UPDATE locatie_instellingen SET logistiek_automatisch = :v WHERE slot = 'berging'")
            ->execute([':v' => $logistiekAutomatisch ? 1 : 0]);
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
 * Waar staat de kastlocatie van een locatie opgeslagen? Vast slot: kolom
 * op artikelen; extra locatie: artikel_locatie_extra.kastlocatie.
 * @return array{tabel:string, kolom:string, waar:string, params:array}|null
 */
function kastOpslag(string $locatieNaam): ?array {
    $slot = locatieSlotVoorNaam($locatieNaam);
    if ($slot !== null) {
        if (!in_array($slot, ['ik', 'hybok', 'kar', 'berging'], true)) return null;
        return ['tabel' => 'artikelen', 'kolom' => 'locatie_' . $slot, 'waar' => '1 = 1', 'params' => []];
    }
    $id = locatieExtraIdVoorNaam($locatieNaam);
    if ($id === null) return null;
    return ['tabel' => 'artikel_locatie_extra', 'kolom' => 'kastlocatie', 'waar' => 'locatie_extra_id = :loc', 'params' => [':loc' => $id]];
}

/**
 * Beheer -> Locaties: alle kasten per actieve locatie, met het aantal
 * producten dat er een kastlocatie heeft. Bewust ALLE producten (ook
 * Automatisch in een door Logistiek beheerd magazijn) -- dit is het
 * naambeheer, niet de tellijst.
 * @return list<array{locatie:string, kasten:list<array{naam:string, aantal:int}>}>
 */
function kastenOverzicht(): array {
    $result = [];
    foreach (actieveLocatieNamen() as $locatie) {
        $o = kastOpslag($locatie);
        if ($o === null) continue;
        $stmt = db()->prepare(
            "SELECT {$o['kolom']} AS naam, COUNT(*) AS aantal FROM {$o['tabel']}
             WHERE {$o['waar']} AND {$o['kolom']} IS NOT NULL AND {$o['kolom']} <> ''
             GROUP BY {$o['kolom']}"
        );
        $stmt->execute($o['params']);
        $kasten = array_map(fn($r) => ['naam' => (string) $r['naam'], 'aantal' => (int) $r['aantal']], $stmt->fetchAll());
        // Vooraf aangemaakte, nog lege kasten (migratie 053).
        $metProducten = array_column($kasten, 'naam');
        foreach (aangemaakteKasten($locatie) as $naam) {
            if (!in_array($naam, $metProducten, true)) $kasten[] = ['naam' => (string) $naam, 'aantal' => 0];
        }
        usort($kasten, fn($a, $b) => strnatcasecmp($a['naam'], $b['naam']));
        $result[] = ['locatie' => $locatie, 'kasten' => $kasten];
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
    $o = kastOpslag($locatieNaam);
    if ($o === null) return ['success' => false, 'error' => 'Onbekende locatie'];

    $pdo = db();
    $bestondAl = $pdo->prepare("SELECT COUNT(*) FROM {$o['tabel']} WHERE {$o['waar']} AND {$o['kolom']} = :nieuw");
    $bestondAl->execute($o['params'] + [':nieuw' => $nieuw]);
    $samengevoegd = (int) $bestondAl->fetchColumn() > 0;

    $eigen = !$pdo->inTransaction();
    if ($eigen) $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("UPDATE {$o['tabel']} SET {$o['kolom']} = :nieuw WHERE {$o['waar']} AND {$o['kolom']} = :oud");
        $stmt->execute($o['params'] + [':nieuw' => $nieuw, ':oud' => $oud]);
        $aantal = $stmt->rowCount();

        $sleutel = locatieSleutel($locatieNaam);
        if ($sleutel !== null) {
            // Vooraf aangemaakte kast (migratie 053) meenemen.
            $pdo->prepare('DELETE FROM kasten WHERE locatie_sleutel = :s AND naam = :oud')->execute([':s' => $sleutel, ':oud' => $oud]);
            $pdo->prepare('INSERT IGNORE INTO kasten (locatie_sleutel, naam) VALUES (:s, :nieuw)')->execute([':s' => $sleutel, ':nieuw' => $nieuw]);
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
    artikelLocatieExtraCache(true);
    return ['success' => true, 'aantal' => $aantal, 'samengevoegd' => $samengevoegd];
}

function zetLaatstGeteld(string $locatieNaam, string $tijdstempel): void {
    $slot = locatieSlotVoorNaam($locatieNaam);
    if ($slot !== null) {
        db()->prepare('UPDATE locatie_instellingen SET laatst_geteld_op = :t WHERE slot = :slot')
            ->execute([':t' => $tijdstempel, ':slot' => $slot]);
        return;
    }
    db()->prepare('UPDATE locaties_extra SET laatst_geteld_op = :t WHERE naam = :naam')
        ->execute([':t' => $tijdstempel, ':naam' => $locatieNaam]);
}
