<?php
/**
 * Locatie-instellingen: de vier vaste slots + een onbeperkt aantal extra
 * locaties. Iedereen ingelogd mag
 * de lijst opvragen (nodig voor scanformulieren); alleen beheerder mag
 * namen wijzigen, een locatie uitzetten of een nieuwe toevoegen.
 *
 * GET  -> vaste slots + extra locaties, samengevoegd tot één vlakke
 *         lijst met hetzelfde vorm ({slot, naam, volgorde, actief}) --
 *         extra locaties krijgen een gesynthetiseerd "slot"-veld
 *         ('extra_<id>') zodat de bestaande frontend-helpers
 *         (actieveLocatieNamen() e.d. in app.js, die simpelweg op
 *         naam/volgorde/actief filteren) niets hoeven te weten van het
 *         onderscheid tussen vast en extra.
 * POST -> { actie: 'toevoegen', naam }              nieuwe extra locatie
 *      -> { slot: 'extra_<id>', naam, actief }       extra locatie bewerken
 *      -> { slot: 'ik'|'hybok'|'kar'|'berging', naam, actief }  vaste slot bewerken
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/locaties.php';

$user = apiRequireLogin();

function alleLocatiesSamengevoegd(): array {
    $rijen = getLocatieInstellingen();
    foreach (getLocatiesExtra() as $r) {
        $rijen[] = ['slot' => 'extra_' . $r['id'], 'naam' => $r['naam'], 'volgorde' => $r['volgorde'], 'actief' => $r['actief']];
    }
    // V2 stap 1d: kasten die bij het scannen als eigen keuze verschijnen
    // (bijv. de Noodbak in de Container). Alleen de scanformulieren tonen
    // ze (scanLocatieNamen() in app.js); verder geen locatie.
    require_once __DIR__ . '/../includes/plekken.php';
    foreach (plekScanAliassen() as $naam => $a) {
        $rijen[] = ['slot' => 'kast_' . $a['kastId'], 'naam' => $naam, 'volgorde' => $a['volgorde'] + 0.5, 'actief' => 1,
            'scanKeuze' => 1, 'locatie' => $a['locatie'], 'noodvoorraad' => $a['nood'] ? 1 : 0];
    }
    return $rijen;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // apiRequireWriteAccess() eerst: geeft een gast/alleen-lezen-account
    // de duidelijke "alleen-lezen demo"-melding i.p.v. de generieke
    // "niet ingelogd"/"onvoldoende rechten" die apiRequireRole() alleen
    // zou geven. Voor een echte medewerker (mag wel schrijven, geen
    // beheerder) verandert er niets: die komt hier voorbij en wordt
    // daarna alsnog door apiRequireRole('beheerder') tegengehouden.
    apiRequireWriteAccess();
    apiRequireBeheerder();
    $body = readJsonBody();
    $actie = (string) ($body['actie'] ?? '');
    $slot = (string) ($body['slot'] ?? '');

    if ($actie === 'kast_toevoegen') {
        apiTry(fn() => kastToevoegen((string) ($body['locatie'] ?? ''), (string) ($body['naam'] ?? ''), $user['naam']));
    } elseif ($actie === 'kast_verwijderen') {
        apiTry(fn() => kastVerwijderen((string) ($body['locatie'] ?? ''), (string) ($body['naam'] ?? ''), $user['naam']));
    } elseif ($actie === 'kast_ouder') {
        apiTry(fn() => kastOuderZetten((string) ($body['locatie'] ?? ''), (string) ($body['kast'] ?? ''), (string) ($body['ouder'] ?? ''), $user['naam']));
    } elseif ($actie === 'kast_hernoemen') {
        apiTry(fn() => hernoemKast((string) ($body['locatie'] ?? ''), (string) ($body['oud'] ?? ''), (string) ($body['nieuw'] ?? ''), $user['naam']));
    } elseif ($actie === 'toevoegen') {
        apiTry(fn() => voegLocatieToe((string) ($body['naam'] ?? ''), $user['naam']));
    } elseif (str_starts_with($slot, 'extra_')) {
        $id = (int) substr($slot, strlen('extra_'));
        apiTry(fn() => updateLocatieExtra($id, (string) ($body['naam'] ?? ''), (bool) ($body['actief'] ?? true), $user['naam']));
    } else {
        apiTry(fn() => updateLocatieInstelling($slot, (string) ($body['naam'] ?? ''), (bool) ($body['actief'] ?? true), $user['naam'],
            array_key_exists('logistiek_automatisch', $body) ? (bool) $body['logistiek_automatisch'] : null));
    }
} elseif (($_GET['actie'] ?? '') === 'kast_producten') {
    // Producten in één kast (Locaties, kast uitklappen). Lezen mag met het
    // scherm-recht 'locaties' (ook het scanaccount); wijzigen alleen beheerder.
    apiRequireScherm('locaties');
    require_once __DIR__ . '/../includes/voorraad.php';
    apiTry(fn() => kastProducten((string) ($_GET['locatie'] ?? ''), (string) ($_GET['kast'] ?? '')));
} elseif (($_GET['actie'] ?? '') === 'kasten') {
    // Kasten per locatie voor Locaties (zie kastenOverzicht()); lezen met
    // het scherm-recht 'locaties', wijzigen (POST hierboven) alleen beheerder.
    apiRequireScherm('locaties');
    apiTry(fn() => kastenOverzicht());
} else {
    apiTry(fn() => alleLocatiesSamengevoegd());
}
