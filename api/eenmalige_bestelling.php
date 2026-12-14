<?php
/**
 * Patiëntgebonden materiaalaanvragen (migratieplan hoofdstuk 4.7/8/9).
 * Bevat een persoonsgegeven (patientnummer) -- apiRequireLogin() is
 * hier bewust geen "kan later", zie migratieplan hoofdstuk 8.
 *
 * Gast-modus : GET werkt ook zonder in te loggen
 * (net als elk ander leesendpoint, zie apiRequireLogin() in
 * includes/api_helpers.php), zodat Open Orders en het One-off Order-
 * overzicht ook voor een gast zichtbaar zijn. Maar patientnummer blijft
 * een persoonsgegeven ongeacht wie er kijkt -- dus voor een gast wordt
 * het gemaskeerd (maskeerPatientnummer() hieronder) in plaats van het
 * hele endpoint te blokkeren. Schrijven (POST) blijft wél volledig
 * geblokkeerd voor gast/bekijker via apiRequireWriteAccess().
 *
 * GET  ?id=N    -> volledige details van één aanvraag (incl. opmerking) --
 *                  voor de detailpagina die je vanuit Open Orders bereikt
 * GET  ?open=1  -> alleen open aanvragen (niet Gebruikt/Retourneren),
 *                  met dagenOpen -- voor het Open Orders-overzicht
 * GET  ?mijn=1  -> voor elke ingelogde gebruiker met het
 *                  'mijn-bestellingen'-scherm-recht -- de eigen aanvragen
 *                  (besteller = ingelogde gebruiker OF specialist =
 *                  ingelogde gebruiker) voor de Home-widget
 *                  "Mijn Bestellingen". Dit beperkte zich ooit tot
 *                  Besteller-only; later verbreed naar
 *                  "alle bestellingen VOOR en DOOR de persoon die is
 *                  ingelogd", dus specialist telt er ook weer bij -- zie
 *                  includes/eenmalige_bestellingen.php::
 *                  getEigenEenmaligeBestellingen().
 * GET  (anders) -> laatste 200 aanvragen, alle statussen
 * POST { actie: 'bewerken', id, patientnummer, artikelomschrijving,
 *      gs1_raw?, omschrijvingen?, procedure_type?, specialist?, besteller?,
 *      opmerking?, status } -> volledige bewerking vanaf de detailpagina,
 *      inclusief status (Aangevraagd/Besteld/Ontvangen/Gebruikt/
 *      Retourneren) -- geen apart status-only endpoint meer,
 *      zie includes/eenmalige_bestellingen.php::updateEenmaligeBestelling().
 *      Gs1_raw wordt itemized verwerkt
 *      (elke gescande regel een eigen EAN/lot/vervaldatum, i.p.v.
 *      samengevoegd) -- bevat gs1_raw regels met een onbekende EAN zonder
 *      omschrijving, dan slaat deze aanroep NIETS op (ook de andere
 *      velden niet) en komt de response terug als
 *      { success:false, onbekend:true, onbekendeRegels:[...] }, zelfde
 *      twee-fase-patroon als Ontvangst/Verbruik/Verplaatsing.
 * POST (geen actie, backwards compatible met het bestaande
 *      aanvraagformulier) -> nieuwe aanvraag: { patientnummer,
 *      artikelomschrijving, ean?, hoeveelheid?, procedure_type?,
 *      specialist?, besteller?, opmerking? }
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/eenmalige_bestellingen.php';
require_once __DIR__ . '/../includes/procedure_catalogus.php';

$user = apiRequireLogin();
// Patiëntnummer verbergen voor gast (demo) én voor het gedeelde
// scanaccount: daar kan iedereen aan het apparaat meekijken.
$isGast = ($user['rol'] ?? '') === ROL_GAST || verbergPatientnummerVoor($user);

const PATIENTNUMMER_MASKER = '••••';

/** Vervangt een (oud) patientnummer door een placeholder; zonder nummer blijft het leeg. */
function maskeerPatientnummer(array $rij): array {
    if (($rij['patientnummer'] ?? null) === null || $rij['patientnummer'] === '') return $rij;
    $rij['patientnummer'] = PATIENTNUMMER_MASKER . ' (verborgen, log in met je eigen account om het te zien)';
    return $rij;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // GET (lezen) is hierboven al gastvriendelijk; schrijven blijft
    // alleen voor echt ingelogde, niet-alleen-lezen accounts.
    apiRequireWriteAccess();
    apiRequireScherm('eenmalige-bestelling');

    $body = readJsonBody();
    pasVoorActie($user, $body); // scanaccount: personeelspas verplicht
    // v1.1.30: Stocuro slaat geen patiëntnummer meer op (ordernummer i.p.v.
    // patiëntnummer, migratie 073). Een meegestuurd nummer wordt genegeerd.
    unset($body['patientnummer']);
    $actie = (string) ($body['actie'] ?? '');
    if ($actie === 'patientnummers_wissen') {
        $beheerder = apiRequireBeheerder();
        apiTry(fn() => wisOudePatientnummers($beheerder['naam']));
    }
    // Aanvragen met meerdere regels uit de procedurecatalogus (v1.1.10).
    if ($actie === 'aanvraag_ontvangst') {
        // v1.1.21: via dezelfde weg als Goederenontvangst (onbekende barcodes
        // krijgen een product), geboekt in het magazijn.
        require_once __DIR__ . '/../includes/patientorder_ontvangst.php';
        apiTry(fn() => verwerkPatientorderOntvangst((string) ($body['aanvraag_id'] ?? ''), (string) ($body['gs1_raw'] ?? ''),
            locatieNaamVoorSlot('berging') ?? 'Berging', $user['naam'], (array) ($body['omschrijvingen'] ?? []), (array) ($body['lotloos'] ?? [])));
    } elseif ($actie === 'aanvraag_regels') { // producten uit de catalogus bij een bestaande bestelling
        apiTry(fn() => voegCatalogusRegelsToe((int) ($body['id'] ?? 0), (array) ($body['regels'] ?? []), !empty($body['vervang']), (string) ($body['procedure'] ?? ''), $user['naam']));
    } elseif ($actie === 'aanvraag_bewerken') { // hele patiëntorder bewerken (v1.1.10)
        apiTry(fn() => updateEenmaligeAanvraag((string) ($body['aanvraag_id'] ?? ''), $body, $user['naam']));
    } elseif ($actie === 'aanvraag_besteld') {
        apiTry(fn() => markeerAanvraagBesteld((string) ($body['aanvraag_id'] ?? ''), isset($body['ids']) ? (array) $body['ids'] : null, !isset($body['besteld']) || !empty($body['besteld']), $user['naam']));
    } elseif (isset($body['regels']) && is_array($body['regels'])) {
        apiTry(fn() => addEenmaligeAanvraag($body, $user['naam']));
    } elseif ($actie === 'bewerken') {
        apiTry(fn() => updateEenmaligeBestelling((int) ($body['id'] ?? 0), $body, $user['naam']));
    } else {
        apiTry(fn() => addEenmaligeBestelling($body, $user['naam']));
    }
} else {
    // Dit bestand bedient drie schermen (Eenmalige
    // Bestelling zelf, Open Orders en Mijn Bestellingen), dus welk
    // scherm-recht nodig is hangt af van de branch, niet van het bestand.
    if (($_GET['mijn'] ?? '') === '1') {
        // Niet langer beperkt tot een
        // specialist/laborant-account -- getEigenEenmaligeBestellingen()
        // matcht nu op besteller (wie de aanvraag plaatste), niet meer op
        // specialist (voor wie hij klinisch is), dus is dit voor elke
        // ingelogde gebruiker met het 'mijn-bestellingen'-scherm-recht
        // zinvol. apiRequireScherm() hieronder is de enige poort.
        apiRequireScherm('mijn-bestellingen');
        apiTry(fn() => getEigenEenmaligeBestellingen($user['naam']));
    } elseif (isset($_GET['gepland'])) {
        // v1.1.30: geplande procedures met de stand van de order, voor Home.
        apiRequireScherm('eenmalige-bestelling');
        apiTry(fn() => getGeplandeProcedures());
    } elseif (isset($_GET['oude_patientnummers'])) {
        // v1.1.30: hoeveel regels nog een oud patiëntnummer hebben (voor de wisknop).
        apiRequireScherm('eenmalige-bestelling');
        apiTry(fn() => ['aantal' => aantalOudePatientnummers()]);
    } elseif (isset($_GET['catalogus'])) {
        apiRequireScherm('eenmalige-bestelling');
        apiTry(fn() => getProcedureCatalogus((string) $_GET['catalogus']));
    } elseif (isset($_GET['aanvraag'])) {
        apiRequireScherm('eenmalige-bestelling');
        apiTry(function () use ($isGast) {
            $a = getEenmaligeAanvraag((string) $_GET['aanvraag']);
            return ($isGast && !isset($a['error'])) ? maskeerPatientnummer($a) : $a;
        });
    } elseif (isset($_GET['id'])) {
        apiRequireScherm('eenmalige-bestelling');
        apiTry(function () use ($isGast) {
            $detail = getEenmaligeBestellingDetail((int) $_GET['id']);
            return ($isGast && !isset($detail['error'])) ? maskeerPatientnummer($detail) : $detail;
        });
    } else {
        $open = ($_GET['open'] ?? '') === '1';
        apiRequireScherm($open ? 'open-orders' : 'eenmalige-bestelling');
        apiTry(function () use ($open, $isGast) {
            $rows = $open ? getOpenEenmaligeBestellingen() : getEenmaligeBestellingen();
            return $isGast ? array_map('maskeerPatientnummer', $rows) : $rows;
        });
    }
}
