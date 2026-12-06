<?php
/**
 * Test van de schrijfpaden voor min/max/kast per locatie (V2, stap 1,
 * includes/plekken.php): bewerken, inventarisatie, min/max-advies, nieuw
 * product, dupliceren, kast hernoemen/verwijderen. Alles gebeurt in één
 * transactie die aan het eind wordt teruggedraaid: de database blijft
 * ongewijzigd.
 *
 *   docker exec stocuro-app-1 php tests/plekken_test.php
 *
 * Gebruikt de eigen inrichting: de vaste kamer (slot ik), het magazijn
 * (slot berging) en de eerste actieve extra locatie (als die er is).
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['artikelen', 'inventarisatie', 'minmax', 'locaties', 'plekken'] as $m) require_once __DIR__ . "/../includes/$m.php";
require_once __DIR__ . '/plekken_integriteit.php';

$pdo = db();
$kamer = locatieNaamVoorSlot('ik');
$magazijn = locatieNaamVoorSlot('berging');
$extra = null;
foreach (getLocatiesExtra() as $l) if ($l['actief']) { $extra = $l; break; }
// De kast met de meeste producten: na het verplaatsen van één product blijft hij dan gevuld.
$aantallen = plekKastAantallen((string) $kamer);
usort($aantallen, fn($a, $b) => $b['aantal'] <=> $a['aantal']);
$kast = ($aantallen[0]['aantal'] ?? 0) >= 2 ? $aantallen[0]['naam'] : null;
if ($kamer === null || $magazijn === null || $kast === null) { echo "Overgeslagen: geen kamer, magazijn of kast met producten\n"; exit(0); }
$ean = plekEansInKast($kamer, $kast)[0];

// Zelfde vorm als de vroegere kolommen, nu uit de plekken (product_plek).
$kol = function ($e) use ($kamer, $magazijn) {
    $k = plekVanEan((string) $e, $kamer);
    $m = plekVanEan((string) $e, $magazijn);
    return ['min_ik' => $k['min'], 'max_ik' => $k['max'], 'locatie_ik' => $k['kast'] !== '' ? $k['kast'] : null,
        'min_berging' => $m['min'], 'max_berging' => $m['max'], 'locatie_berging' => $m['kast'] !== '' ? $m['kast'] : null];
};
$ext = fn($e) => $extra ? plekVanEan($e, $extra['naam']) : null;
$goed = 0; $fout = 0;
$check = function (string $naam, $is, $verwacht) use (&$goed, &$fout) {
    if ($is == $verwacht) { $goed++; return; }
    $fout++;
    echo "FOUT $naam: " . json_encode($is, JSON_UNESCAPED_UNICODE) . ' verwacht ' . json_encode($verwacht, JSON_UNESCAPED_UNICODE) . "\n";
};

$pdo->beginTransaction();
try {
    plekCacheLegen();
    $velden = ['min_ik' => 2, 'max_ik' => 5, 'locatie_ik' => 'Testkast', 'prijs' => 12.5];
    if ($extra) $velden += ['extra_min_' . $extra['id'] => 1, 'extra_max_' . $extra['id'] => 4];
    $r = updateArtikelVeld($ean, $velden);
    $check('bewerken', $r['success'], true);
    $check('bewerken: kamer', array_slice($kol($ean), 0, 3), ['min_ik' => 2, 'max_ik' => 5, 'locatie_ik' => 'Testkast']);
    if ($extra) $check('bewerken: extra locatie', [$ext($ean)['min'], $ext($ean)['max']], [1, 4]);
    $r = updateArtikelVeld($ean, ['min_ik' => 9]);
    $check('bewerken: min > max geweigerd', [$r['success'], $r['error'] ?? ''], [false, minMaxFout($kamer, 9, 5)]);
    updateArtikelVeld($ean, ['locatie_ik' => '']);
    $check('bewerken: kast leeg', $kol($ean)['locatie_ik'], null);

    inventarisatieZet($ean, $kamer, 7, 'Kast X', 3);
    $check('inventarisatie: kamer', array_slice($kol($ean), 0, 3), ['min_ik' => 3, 'max_ik' => 7, 'locatie_ik' => 'Kast X']);
    if ($extra) {
        inventarisatieZet($ean, $extra['naam'], 2, 'Extra kast');
        $check('inventarisatie: extra locatie', [$ext($ean)['max'], $ext($ean)['kast']], [2, 'Extra kast']);
    }
    try {
        inventarisatieZet($ean, $kamer, 1, false, 5);
        $check('inventarisatie: min > max', 'geen fout', 'fout');
    } catch (RuntimeException $e) {
        $check('inventarisatie: min > max', str_contains($e->getMessage(), 'Min (5) is groter dan max (1)'), true);
    }

    $r = applyMinMaxAdvies($ean, $magazijn, 4, 8);
    $check('advies: magazijn', [$r['success'], $kol($ean)['min_berging'], $kol($ean)['max_berging']], [true, 4, 8]);
    $r = applyMinMaxAdvies($ean, $kamer, 1, 6);
    $check('advies: kamer laat min staan', [$r['success'], $kol($ean)['min_ik'], $kol($ean)['max_ik']], [true, 3, 6]);
    if ($extra) {
        $r = applyMinMaxAdvies($ean, $extra['naam'], 0, 3);
        $check('advies: extra locatie', [$r['success'], $ext($ean)['max']], [true, 3]);
    }

    $nieuw = '09999999999994';
    $r = addArtikel(['ean' => $nieuw, 'productnaam' => 'Testproduct plekken', 'min_ik' => 1, 'max_ik' => 3, 'locatie_ik' => 'Kast X', 'min_berging' => 2, 'max_berging' => 10]);
    $check('nieuw product', $r['success'] ?? false, true);
    $check('nieuw product: plekken', $kol($nieuw), ['min_ik' => 1, 'max_ik' => 3, 'locatie_ik' => 'Kast X', 'min_berging' => 2, 'max_berging' => 10, 'locatie_berging' => null]);
    if ($extra) {
        kopieerArtikelExtras($ean, $nieuw);
        $check('dupliceren: extra locatie', [$ext($nieuw)['max'], $ext($nieuw)['kast']], [3, 'Extra kast']);
    }
    $r = addArtikel(['ean' => '09999999999987', 'productnaam' => 'Fout', 'min_ik' => 5, 'max_ik' => 2]);
    $check('nieuw product: min > max geweigerd', $r['success'], false);

    $aantal = count(plekEansInKast($kamer, $kast));
    $r = hernoemKast($kamer, $kast, $kast . ' (test)');
    $check('kast hernoemen', [$r['success'], $r['aantal'], count(plekEansInKast($kamer, $kast . ' (test)'))], [true, $aantal, $aantal]);
    $check('kastenlijst', in_array($kast . ' (test)', kastlocatiesVoorLocatie($kamer), true), true);
    $check('volle kast verwijderen geweigerd', kastVerwijderen($kamer, $kast . ' (test)')['success'], false);

    $check('plekVeld', [plekVeld('min_ik'), plekVeld('locatie_berging'), plekVeld('prijs')], [['min', $kamer], ['kast', $magazijn], null]);
    $check('plekVeldSleutel', [plekVeldSleutel('max', $kamer), plekVeldSleutel('kast', $magazijn)], ['max_ik', 'locatie_berging']);
    $check('opslag klopt na alle wijzigingen', plekIntegriteitProblemen(), []);
    if ($extra) $check('plekVeld extra', [plekVeld('extra_max_' . $extra['id']), plekVeldSleutel('min', $extra['naam'])], [['max', $extra['naam']], 'extra_min_' . $extra['id']]);
} finally {
    $pdo->rollBack();
}
echo "$goed goed, $fout fout\n";
exit($fout ? 1 : 0);
