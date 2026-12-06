<?php
/**
 * Karakteriseringstest (V2, stap 1): legt alle uitkomsten vast die van
 * locaties, kasten en min/max afhangen, als JSON. Draai vóór en na een
 * verbouwing en vergelijk: elk verschil is een gedragsverandering.
 *
 *   docker exec stocuro-app-1 php tests/snapshot.php > /tmp/voor.json
 *   ... verbouwen ...
 *   docker exec stocuro-app-1 php tests/snapshot.php > /tmp/na.json
 *   docker exec stocuro-app-1 php tests/vergelijk.php /tmp/voor.json /tmp/na.json
 *
 * Alleen lezen; schrijft niets naar de database.
 */
declare(strict_types=1);
ini_set('memory_limit', '2G'); // foto's zitten nog als blob in artikelen
require __DIR__ . '/../config/database.php';
foreach (['locaties', 'voorraad', 'voorraad_tabel', 'compleetheid', 'minmax', 'inventarisatie', 'artikelen', 'taken', 'telling'] as $m) {
    require_once __DIR__ . "/../includes/$m.php";
}

$uit = [];
$uit['locatieInstellingen'] = getLocatieInstellingen();
$uit['locatiesExtra'] = getLocatiesExtra();
$uit['actieveLocaties'] = actieveLocatieNamen();
$uit['actieveLocatiesBestelling'] = actieveLocatieNamenBestelling();
$alleLocaties = array_merge(array_column(getLocatieInstellingen(), 'naam'), array_column(getLocatiesExtra(), 'naam'));

foreach ($alleLocaties as $loc) {
    $kasten = kastlocatiesVoorLocatie($loc);
    $uit['kasten'][$loc] = $kasten;
    $uit['locatieSleutel'][$loc] = locatieSleutel($loc);
    foreach ($kasten as $k) $uit['kastProducten'][$loc][$k] = kastProducten($loc, (string) $k);
    $uit['tellingArtikelen'][$loc] = getTellingArtikelen($loc);
}
$uit['kastenOverzicht'] = kastenOverzicht();
$uit['kastenOverzichtTaken'] = getKastenOverzicht();
$uit['kastlocatieSuggesties'] = getKastlocatieSuggesties();

$artikelen = artikelenMap();
ksort($artikelen, SORT_STRING);
foreach ($artikelen as $ean => $a) {
    $ean = (string) $ean;
    foreach ($alleLocaties as $loc) {
        $uit['plek'][$ean][$loc] = [
            'minmax' => artikelMinMax($a, $loc),
            'kast' => artikelKastlocatie($a, $loc),
            'invMax' => inventarisatieHuidigeMax($a, $loc),
            'invMin' => inventarisatieHuidigeMin($a, $loc),
            'invKast' => inventarisatieHuidigeKast($a, $loc),
        ];
    }
    $uit['extraOverzicht'][$ean] = getArtikelLocatieExtraOverzicht($ean);
    $edit = getArtikelEditData($ean);
    foreach ($edit as $k => $v) if (is_string($v) && strlen($v) > 2000) $edit[$k] = 'lang:' . md5($v);
    $uit['editData'][$ean] = $edit;
}
// Grote overzichten zonder foto's (die veranderen niet en zijn groot).
$zonderFoto = function (array $rijen): array {
    return array_map(function ($r) { if (is_array($r)) unset($r['foto'], $r['foto_data'], $r['fotoDataUri']); return $r; }, $rijen);
};
$uit['voorraadStatus'] = voorraadStatus();
$uit['voorraadTabel'] = $zonderFoto(getVoorraadTabel());
$uit['overzicht'] = $zonderFoto(getOverzichtData());
$uit['onvolledig'] = getOnvolledigeProducten();
$uit['minmaxAdvies'] = getMinMaxAdviesOverzicht(null, true);
$uit['berging'] = getBergingData();
$uit['boodschappen'] = getBoodschappenData();
$uit['productList'] = $zonderFoto(getProductList());

echo json_encode($uit, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
