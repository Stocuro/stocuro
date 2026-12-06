<?php
/**
 * V2 stap 1c-2: een product in meerdere kasten. Controleert extra kast met
 * eigen min/max, verdeling van ontvangst over kasten, tellen per kast
 * (de andere kast blijft ongemoeid), "meetellen en verplaatsen", kast
 * weghalen, vaste kast verhuizen, kast hernoemen en de V1-synchronisatie.
 * Alles in een transactie die wordt teruggedraaid.
 *
 *   docker exec stocuro-app-1 php tests/meerdere_kasten_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
foreach (['transacties', 'telling', 'plekken', 'locaties', 'voorraad'] as $m) require_once __DIR__ . "/../includes/$m.php";
require_once __DIR__ . '/plekken_sync.php';

$pdo = db();
$goed = 0; $fout = 0;
$check = function (string $naam, $is, $verwacht) use (&$goed, &$fout) {
    if ($is == $verwacht) { $goed++; return; }
    $fout++;
    echo "FOUT $naam: " . json_encode($is, JSON_UNESCAPED_UNICODE) . ' verwacht ' . json_encode($verwacht, JSON_UNESCAPED_UNICODE) . "\n";
};
$kamer = locatieNaamVoorSlot('ik');
// Twee producten met een vaste kast, voorraad en een bekende barcode, in verschillende kasten.
$kandidaten = $pdo->query("SELECT p.ean, k.naam AS kast, MAX(t.gs1_raw) AS gs1 FROM product_plek p JOIN kasten k ON k.id = p.kast_id
    JOIN transactielog t ON t.ean = p.ean AND t.gs1_raw IS NOT NULL AND t.gs1_raw <> '' AND t.transactietype = 'Ontvangst'
    WHERE p.locatie_sleutel = 'ik' GROUP BY p.ean, k.naam")->fetchAll();
$P = $Q = null;
foreach ($kandidaten as $c) {
    $voorraad = (int) (huidigeVoorraadPerLocatie((string) $c['ean'])[$kamer] ?? 0);
    $parsed = parseGS1Raw($c["gs1"]);
    if ($voorraad < 2 || ($parsed['ean'] ?? '') === '') continue;
    // Uitgangspunt: een product met precies één kast (geen noodvoorraad) en al zijn voorraad daarin.
    $eigenKasten = plekKastenVan((string) $c['ean'], $kamer);
    if (count($eigenKasten) !== 1 || $eigenKasten[0]['nood'] || $eigenKasten[0]['voorraad'] !== $voorraad) continue;
    if ($P === null) { $P = $c + ['voorraad' => $voorraad]; continue; }
    if ($c['kast'] !== $P['kast']) { $Q = $c + ['voorraad' => $voorraad]; break; }
}
if ($P === null || $Q === null) { echo "Overgeslagen: geen geschikte producten\n"; exit(0); }
$pE = (string) $P['ean']; $qE = (string) $Q['ean'];
$kastA = $P['kast'];
$som = fn($ean) => array_sum(plekVoorraadPerKast($ean, $kamer));
$inKast = function ($ean, $kast) use ($kamer) { foreach (plekKastenVan($ean, $kamer) as $k) if ($k['kast'] === $kast) return $k['voorraad']; return null; };

$pdo->beginTransaction();
try {
    plekCacheLegen();
    $voorA = $inKast($pE, $kastA);
    // 1. Extra kast met eigen min/max; locatie = optelsom.
    $maxA = plekVanEan($pE, $kamer)['max'];
    zetKastPlek($pE, $kamer, 'Testkast B', 0, 3);
    $check('extra kast: twee kasten', count(plekKastenVan($pE, $kamer)), 2);
    $check('extra kast: max locatie = som', plekVanEan($pE, $kamer)['max'], $maxA + 3);
    $check('extra kast: vaste kast blijft', plekVanEan($pE, $kamer)['kast'], $kastA);

    // 2. Ontvangst verdeeld naar tekort per kast: A vol, B mist 3.
    zetKastPlek($pE, $kamer, $kastA, 0, max(0, $voorA));
    insertTransactieRegel(date('Y-m-d H:i:s'), $pE, 'LOT-T', '2031-01-31', $kamer, 'Ontvangst', 5, 1.0, null, null, null, null, 'Test');
    $check('ontvangst: B krijgt zijn tekort (3)', $inKast($pE, 'Testkast B'), 3);
    $check('ontvangst: rest naar vaste kast (+2)', $inKast($pE, $kastA), $voorA + 2);

    // 3. Tellen van kast B: 1 stuk gevonden -> tekort alleen in B, A ongemoeid.
    $voorAnu = $inKast($pE, $kastA);
    $lijn = 'LOT-T-scan';
    $r = verwerkTelling($kamer, "01" . substr(str_pad($pE, 14, '0', STR_PAD_LEFT), 0, 14) . "17310131" . "10LOT-T", 'Test', [], 'Testkast B', [], 'Kastcontrole');
    $check('kasttelling gelukt', $r['success'] ?? false, true);
    $check('kasttelling: B nu 1', $inKast($pE, 'Testkast B'), 1);
    $check('kasttelling: A ongemoeid', $inKast($pE, $kastA), $voorAnu);

    // 4. Meetellen en verplaatsen: Q (ligt in een andere kast) gevonden in B.
    $voorQ = $som($qE);
    $qGs1 = (string) $Q['gs1'];
    $r = verwerkTelling($kamer, $qGs1, 'Test', [], 'Testkast B', [], 'Kastcontrole', null, true);
    $check('plank met product uit andere kast gelukt', $r['success'] ?? false, true);
    $check('verplaatst gemeld', count($r['verplaatst'] ?? []) >= 1, true);
    $check('Q heeft kast B erbij', in_array('Testkast B', array_column(plekKastenVan($qE, $kamer), 'kast'), true), true);
    $check('Q locatietotaal gelijk', $som($qE), $voorQ);
    $check('Q in B >= 1', ($inKast($qE, 'Testkast B') ?? 0) >= 1, true);

    // 5. Kast weghalen bij P: voorraad van B naar de vaste kast.
    $voorTotaal = $som($pE);
    verwijderKastPlek($pE, $kamer, 'Testkast B', 'Test');
    $check('weghalen: één kast over', count(plekKastenVan($pE, $kamer)), 1);
    $check('weghalen: totaal gelijk', $som($pE), $voorTotaal);

    // 6. Vaste kast wijzigen (verhuizen): voorraad gaat mee.
    zetPlek($pE, $kamer, null, null, 'Testkast C', 'Test');
    $check('verhuizen: vaste kast C', plekVanEan($pE, $kamer)['kast'], 'Testkast C');
    $check('verhuizen: alles in C', $inKast($pE, 'Testkast C'), $voorTotaal);
    $check('verhuizen: A weg', $inKast($pE, $kastA), null);

    // 7. Kast met voorraad niet verwijderen; hernoemen neemt voorraad mee.
    $check('kast met voorraad niet verwijderbaar', kastVerwijderen($kamer, 'Testkast C')['success'], false);
    hernoemKast($kamer, 'Testkast C', 'Testkast D');
    $check('hernoemen: voorraad mee', $inKast($pE, 'Testkast D'), $voorTotaal);

    // 8. V1-opslag gelijk; locatie = som kasten overal.
    $check('V1-opslag gelijk', plekSyncVerschillen(), []);
    $check('locatie = som kasten (P)', (int) (huidigeVoorraadPerLocatie($pE)[$kamer] ?? 0), $som($pE));
} finally {
    $pdo->rollBack();
}
echo "$goed goed, $fout fout\n";
exit($fout ? 1 : 0);
