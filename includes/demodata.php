<?php
/**
 * Demodata (v1.1.20): een grote, volledig VERZONNEN dataset voor een demo-
 * of testomgeving, te laden via install.php (beheerder) of vanaf de
 * opdrachtregel (migratie/genereer_demodata.php).
 *
 * Opzet
 *  - Verhoudingen zoals een echte afdeling interventieradiologie: ~450
 *    producten in dezelfde categoriemix, 4 locaties met 17 kasten, een paar
 *    honderd boekingen per werkdag, standaard twee jaar geschiedenis.
 *  - Inhoud volledig verzonnen: productnamen, merken, producenten, prijzen,
 *    collega's en specialisten. EAN's in de GS1-reeks 2xx ("restricted
 *    circulation"), die nooit met een echt handelsproduct botst.
 *    Patiëntgebonden bestellingen krijgen alleen een ordernummer (IO-...).
 *  - Gemaakt op het moment van laden, met de datum van vandaag als einde:
 *    de demo veroudert dus niet. Met dezelfde seed steeds dezelfde opbouw.
 *  - Simulatie zoals de app rekent: voorraad = som van transactielog per
 *    locatie/kast/lot; verbruik en bijvullen FEFO; bijvullen van de kamers
 *    vanuit de berging in hele dozen; berging bestelt onder het minimum
 *    (afgerond op dozen), levertijd per producent, soms in delen; tellingen
 *    per kwartaal; verlopen loten worden afgeboekt (behalve de laatste twee
 *    weken, zodat er signalen openstaan).
 *
 * Veiligheid
 *  - Laden mag alleen op een database zonder producten en boekingen, of op
 *    een database waar al eerder demodata is geladen (marker in
 *    app_instellingen). Zo kan het nooit echte gegevens overschrijven.
 *  - Gebruikers, groepen, rechten, licenties, instellingen, het auditlog en
 *    de migratiestatus worden NOOIT aangeraakt: je eigen account blijft.
 */

declare(strict_types=1);

const DEMODATA_MARKER = 'demodata_geladen';

/** Tabellen die bij het laden worden leeggemaakt en opnieuw gevuld. */
const DEMODATA_TABELLEN = [
    'eenmalige_bestelling_items', 'eenmalige_bestellingen', 'order_ontvangsten', 'orders',
    'transactielog_wijzigingen', 'transactielog', 'product_plek', 'kast_tellingen', 'controle_log',
    'scan_log', 'schap_leeg_meldingen', 'schap_leeg', 'product_opmerkingen', 'onbekende_scans',
    'foutlog', 'minmax_advies_genegeerd', 'artikel_alternatieve_codes', 'gs1_correcties',
    'artikelen', 'kasten', 'producent_contacten', 'producenten', 'specialisten',
    'procedure_catalogus', 'procedure_typen', 'naam_hernoemingen', 'ordernummer_teller',
];

/** Mag er demodata geladen worden? ['mag' => bool, 'vervangen' => bool, 'reden' => string] */
function demodataMagLaden(PDO $pdo): array {
    $marker = $pdo->prepare('SELECT waarde FROM app_instellingen WHERE sleutel = ?');
    $marker->execute([DEMODATA_MARKER]);
    $w = $marker->fetchColumn();
    if ($w !== false) return ['mag' => true, 'vervangen' => true, 'reden' => 'Deze database bevat al demodata (' . $w . '); die wordt vervangen.'];
    $tel = fn(string $t) => (int) $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    $bezet = [];
    foreach (['artikelen' => 'producten', 'transactielog' => 'boekingen', 'orders' => 'bestellingen', 'eenmalige_bestellingen' => 'patiëntgebonden bestellingen'] as $t => $wat) {
        if ($tel($t) > 0) $bezet[] = $wat;
    }
    if ($bezet) return ['mag' => false, 'vervangen' => false, 'reden' => 'Er staan al ' . implode(', ', $bezet) . ' in deze database. Demodata kan alleen in een lege installatie.'];
    return ['mag' => true, 'vervangen' => false, 'reden' => 'Lege installatie.'];
}

/**
 * Laadt de demodata in $pdo. $log(string) krijgt voortgang. Controleert
 * eerst demodataMagLaden(). Geeft ['success', 'aantallen', 'error'?].
 */
function laadDemodata(PDO $pdo, array $opties = [], ?callable $log = null): array {
    $log ??= static function (string $r): void {};
    $mag = demodataMagLaden($pdo);
    if (!$mag['mag']) return ['success' => false, 'error' => $mag['reden'], 'aantallen' => []];
    @set_time_limit(0);
    try {
        $aantal = 0;
        $stats = genereerDemodata(function (string $sql) use ($pdo, &$aantal): void { $pdo->exec($sql); $aantal++; }, $opties, $log);
        $log("Klaar: $aantal SQL-opdrachten uitgevoerd.");
        return ['success' => true, 'aantallen' => $stats['aantallen'], 'periode' => $stats['periode']];
    } catch (Throwable $e) {
        try { $pdo->exec('SET FOREIGN_KEY_CHECKS = 1'); } catch (Throwable $e2) {}
        return ['success' => false, 'error' => $e->getMessage(), 'aantallen' => []];
    }
}

/** Buffert rijen per tabel en schrijft ze als INSERT's met meerdere rijen. */
final class DemoSink {
    private array $buf = [];
    private array $kol = [];
    public array $aantal = [];
    /** @param callable(string):void $schrijf */
    /** @param ?callable(string,array):void $opRij  meekijken per rij (tests) */
    public function __construct(private $schrijf, private int $batch = 250, private $opRij = null) {}
    public function sql(string $sql): void { ($this->schrijf)($sql); }
    public function rij(string $tabel, array $rij): void {
        if ($this->opRij) ($this->opRij)($tabel, $rij);
        $this->kol[$tabel] ??= array_keys($rij);
        $this->buf[$tabel][] = $rij;
        $this->aantal[$tabel] = ($this->aantal[$tabel] ?? 0) + 1;
        if (count($this->buf[$tabel]) >= $this->batch) $this->leeg($tabel);
    }
    public function leeg(?string $tabel = null): void {
        foreach ($tabel === null ? array_keys($this->buf) : [$tabel] as $t) {
            if (empty($this->buf[$t])) continue;
            $kol = $this->kol[$t];
            $waarden = [];
            foreach ($this->buf[$t] as $r) {
                $v = [];
                foreach ($kol as $k) $v[] = demoSqlWaarde($r[$k] ?? null);
                $waarden[] = '(' . implode(',', $v) . ')';
            }
            ($this->schrijf)('INSERT INTO `' . $t . '` (`' . implode('`,`', $kol) . '`) VALUES ' . implode(',', $waarden));
            $this->buf[$t] = [];
        }
    }
}

function demoSqlWaarde(mixed $v): string {
    if ($v === null) return 'NULL';
    if (is_bool($v)) return $v ? '1' : '0';
    if (is_int($v)) return (string) $v;
    if (is_float($v)) return number_format($v, 2, '.', '');
    return "'" . str_replace(['\\', "'", "\n", "\r"], ['\\\\', "''", '\\n', '\\r'], (string) $v) . "'";
}

// --- toeval (reproduceerbaar via mt_srand) ----------------------------------
function demoRnd(): float { return mt_rand() / (mt_getrandmax() + 1); }
function demoTussen(int $a, int $b): int { return mt_rand($a, $b); }
function demoKies(array $lijst): mixed { return $lijst[mt_rand(0, count($lijst) - 1)]; }
function demoKans(float $p): bool { return demoRnd() < $p; }
function demoPoisson(float $l): int {
    if ($l <= 0) return 0;
    if ($l > 30) return max(0, (int) round($l + sqrt($l) * (demoRnd() + demoRnd() + demoRnd() - 1.5) * 2));
    $L = exp(-$l); $k = 0; $p = 1.0;
    do { $k++; $p *= demoRnd(); } while ($p > $L);
    return $k - 1;
}
/** Gewogen keuze: $gewichten = [sleutel => gewicht]. */
function demoGewogen(array $gewichten): mixed {
    $som = array_sum($gewichten);
    if ($som <= 0) return array_key_first($gewichten);
    $x = demoRnd() * $som;
    foreach ($gewichten as $k => $g) { $x -= $g; if ($x < 0) return $k; }
    return array_key_last($gewichten);
}
function demoGtin(string $basis13): string {
    $som = 0;
    for ($i = 12, $w = 3; $i >= 0; $i--, $w = 4 - $w) $som += (int) $basis13[$i] * $w;
    return $basis13 . ((10 - $som % 10) % 10);
}

/** Eenvoudige productafbeelding (SVG): gekleurde tegel per categorie met de naam. */
function demoFoto(string $naam, string $cat): string {
    $kleur = ['Stent' => '#2f6f9f', 'Catheter' => '#3a8f7a', 'Embolisatie' => '#8a5a9e', 'Ballon' => '#c0663a', 'Sheath' => '#4a6fa5', 'Voerdraad' => '#5b8c3a',
        'Toebehoren' => '#6b7280', 'Geneesmiddelen' => '#b4495a', 'Urologie' => '#c2913a', 'Hechtmateriaal & wondsluiting' => '#7a6a55', 'Afdekmateriaal & sets' => '#3f7f8f',
        'PICC & fixatie' => '#9a4f7a', 'Infusie & oplossingen' => '#3b82b6', 'Naalden' => '#57606f', 'Hemostase & sluitsystemen' => '#a0523d', 'Handschoenen' => '#2e8b8b',
        'Contrast' => '#5a5f9e', 'Overig' => '#777777', 'Desinfectie' => '#4c8f4c'][$cat] ?? '#555555';
    $woorden = explode(' ', $naam); $regels = []; $r = '';
    foreach ($woorden as $w) { if (mb_strlen($r . ' ' . $w) > 18 && $r !== '') { $regels[] = $r; $r = $w; } else { $r = trim($r . ' ' . $w); } }
    $regels[] = $r; $regels = array_slice($regels, 0, 4);
    $tekst = '';
    foreach ($regels as $i => $regel) $tekst .= '<text x="20" y="' . (150 + $i * 22) . '" font-size="17" fill="#fff" font-family="Arial,sans-serif">' . htmlspecialchars($regel, ENT_XML1) . '</text>';
    return '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="240" viewBox="0 0 240 240"><rect width="240" height="240" rx="18" fill="' . $kleur . '"/>'
        . '<circle cx="190" cy="52" r="70" fill="#fff" opacity=".12"/><text x="20" y="48" font-size="13" fill="#fff" opacity=".85" font-family="Arial,sans-serif">'
        . htmlspecialchars(mb_strtoupper($cat), ENT_XML1) . '</text><text x="20" y="72" font-size="11" fill="#fff" opacity=".7" font-family="Arial,sans-serif">DEMO · fictief product</text>' . $tekst . '</svg>';
}

/** De productcatalogus: [categorie => lijst van [naam, specs, extra]]. */
function demoCatalogus(): array {
    $c = [];
    $maat = fn($d, $l) => $d . '×' . $l . ' mm';
    // Stents
    foreach ([['Vasculon SE', 'zelfexpanderend'], ['Strata BX', 'ballonexpandeerbaar'], ['NitiFlex', 'zelfexpanderend'], ['Corsa Covered', 'gecoat'], ['Arcus', 'zelfexpanderend'], ['Vela BX', 'ballonexpandeerbaar']] as [$lijn, $type])
        foreach ([5, 6, 7, 8, 10, 12] as $d) foreach ([20, 30, 40, 60, 80, 100, 120] as $l) foreach ([80, 120, 135] as $s)
            $c['Stent'][] = ["$lijn stent " . $maat($d, $l) . ", $s cm", ['diameter_mm' => $d, 'lengte_mm' => $l, 'schacht_cm' => $s, 'voerdraad_inch' => '0.035', 'sheath_fr' => $d >= 10 ? 7 : 6], ['merk' => $lijn]];
    // Catheters
    foreach (['Cobra 2', 'Simmons 1', 'Berenstein', 'Pigtail', 'Vertebraal', 'Multipurpose', 'Headhunter', 'Rim', 'Universal flush'] as $vorm)
        foreach ([4, 5] as $fr) foreach ([65, 80, 100, 110] as $l)
            $c['Catheter'][] = ["Angiografiekatheter $vorm {$fr}F $l cm", ['french_size_closure' => $fr, 'lengte_cm' => $l, 'voerdraad_inch' => '0.035'], ['merk' => 'Angioform']];
    foreach (['2.4', '2.7', '2.8'] as $fr) foreach ([130, 150] as $l) foreach (['recht', '45°'] as $tip)
        $c['Catheter'][] = ["Microkatheter {$fr}F $l cm, $tip", ['french_size_closure' => $fr, 'lengte_cm' => $l, 'voerdraad_inch' => '0.018'], ['merk' => 'Microlis', 'prijs' => [250, 450]]];
    // Embolisatie
    foreach ([2, 3, 4, 5, 6, 8, 10] as $d) foreach ([2, 4, 6, 8, 10, 14] as $l)
        $c['Embolisatie'][] = ["Pushable coil {$d} mm × {$l} cm", ['type' => 'Coil (pushable)', 'diameter_mm' => $d, 'lengte_cm' => $l, 'toedieningsroute' => 'Microkatheter', 'catheter_inch' => '0.018'], ['merk' => 'Spiralis', 'aantal' => [1, 4]]];
    foreach ([2, 3, 4, 6, 8] as $d) foreach ([4, 6, 10, 15, 20] as $l)
        $c['Embolisatie'][] = ["Detacheerbare coil {$d} mm × {$l} cm", ['type' => 'Coil (detacheerbaar)', 'diameter_mm' => $d, 'lengte_cm' => $l, 'toedieningsroute' => 'Microkatheter', 'catheter_inch' => '0.018'], ['merk' => 'Spiralis DX', 'aantal' => [1, 3], 'prijs' => [450, 900]]];
    foreach ([4, 6, 8, 10, 12, 14, 16] as $d)
        $c['Embolisatie'][] = ["Vasculaire plug {$d} mm", ['type' => 'Plug', 'diameter_mm' => $d, 'toedieningsroute' => 'Katheter'], ['merk' => 'Occlura', 'prijs' => [500, 900]]];
    foreach (['100-300', '300-500', '500-700', '700-900'] as $m)
        $c['Embolisatie'][] = ["Embolisatiepartikels $m µm, 2 ml", ['type' => 'Partikels', 'toedieningsroute' => 'Katheter'], ['merk' => 'Embosfeer', 'prijs' => [120, 250]]];
    // Ballonnen
    foreach (['Dilatra PTA', 'Dilatra HP', 'Lumina DCB', 'Glide PTA'] as $lijn) foreach ([3, 4, 5, 6, 7, 8, 10, 12] as $d) foreach ([20, 40, 60, 80, 100, 120, 150] as $l) foreach ([80, 135, 150] as $s)
        $c['Ballon'][] = ["$lijn ballon " . $maat($d, $l) . ", $s cm", ['diameter_mm' => $d, 'lengte_mm' => $l, 'voerdraad_inch' => $d <= 4 ? '0.018' : '0.035', 'sheath_fr' => $d >= 8 ? 7 : 5], ['merk' => $lijn, 'prijs' => str_contains($lijn, 'DCB') ? [700, 1100] : [150, 450]]];
    // Sheaths
    foreach ([4, 5, 6, 7, 8, 9, 10, 12] as $fr) foreach ([11, 23, 35] as $l)
        $c['Sheath'][] = ["Introducer {$fr}F $l cm", ['french_size' => $fr, 'lengte_cm' => $l, 'voerdraad_inch' => '0.035'], ['merk' => 'Portis', 'prijs' => [15, 60], 'doos' => 5]];
    foreach ([5, 6, 7, 8] as $fr) foreach ([45, 55, 70, 90] as $l)
        $c['Sheath'][] = ["Lange sheath {$fr}F $l cm", ['french_size' => $fr, 'lengte_cm' => $l, 'voerdraad_inch' => '0.035'], ['merk' => 'Portis Long', 'prijs' => [120, 300]]];
    foreach ([5, 6] as $fr) foreach ([10, 16] as $l)
        $c['Sheath'][] = ["Radialis-sheath {$fr}F $l cm", ['french_size' => $fr, 'lengte_cm' => $l, 'voerdraad_inch' => '0.021'], ['merk' => 'Portis Radial', 'prijs' => [40, 90], 'doos' => 5]];
    // Voerdraden
    foreach (['Hydrofiel', 'Superstijf', 'Standaard', 'Stuurbaar'] as $type) foreach (['0.035', '0.018'] as $dia) foreach ([150, 180, 260] as $l) foreach (['recht', 'gebogen', 'J'] as $tip)
        $c['Voerdraad'][] = ["$type voerdraad $dia inch $l cm, $tip", ['diameter_inch' => $dia, 'lengte_cm' => $l, 'tip_type' => $tip, 'coating' => $type === 'Hydrofiel' ? 'hydrofiel' : 'PTFE'], ['merk' => 'Filum ' . $type, 'prijs' => [20, 140], 'doos' => demoKans(0.4) ? 5 : null]];
    // Vaste lijsten
    $lijst = [
        'Toebehoren' => [['Driewegkraan', 50], ['Drukslang 30 cm', 25], ['Drukslang 150 cm', 25], ['Inflatiespuit 30 atm', null], ['Y-connector met hemostaseklep', 10], ['Torque device', 10], ['Spuit 10 ml luer-lock', 100], ['Spuit 20 ml luer-lock', 50], ['Spuit 50 ml luer-lock', 25], ['Injectorspuit 150 ml', 20], ['Verlengslang 75 cm', 50], ['Manifold 3-weg', 10], ['Naaldencontainer 1 l', 24], ['Kom steriel 500 ml', 50], ['Scalpel nr. 11', 10], ['Snare 10 mm', null], ['Snare 25 mm', null], ['Retrievalset vena cava-filter', null], ['Drukopnemerset', 10], ['Gaasjes 10×10 cm steriel', 50], ['Injectorslang 150 cm', 25]],
        'Geneesmiddelen' => [['Lidocaïne 1% 10 ml', 10], ['Lidocaïne 2% 5 ml', 10], ['Heparine 5.000 IE/ml 5 ml', 10], ['Nitroglycerine 0,1 mg/ml 10 ml', 10], ['Verapamil 2,5 mg/ml 2 ml', 10], ['Protamine 10 mg/ml 5 ml', 10], ['Paracetamol 10 mg/ml 100 ml', 10], ['Midazolam 5 mg/ml 1 ml', 10], ['Atropine 0,5 mg/ml 1 ml', 10], ['Ondansetron 2 mg/ml 2 ml', 10], ['Cefazoline 1 g', 10], ['Papaverine 40 mg/ml 2 ml', 10], ['Urokinase 100.000 IE', null], ['Gejodeerde olie 10 ml', null]],
        'Urologie' => [['Nefrostomiekatheter 6F', null], ['Nefrostomiekatheter 8F', null], ['Nefrostomiekatheter 10F', null], ['Nefrostomiekatheter 12F', null], ['Nefrostomiekatheter 14F', null], ['JJ-stent 6F 24 cm', null], ['JJ-stent 6F 26 cm', null], ['JJ-stent 6F 28 cm', null], ['JJ-stent 7F 26 cm', null], ['Urinezak 2 l', 10], ['Nefrostomieset 8F', null], ['Pigtail-drain 10F', null], ['Dilatatieset nefrostomie', null], ['Drainzak 600 ml', 10]],
        'Hechtmateriaal & wondsluiting' => [['Hechtdraad 2-0 monofilament', 12], ['Hechtdraad 3-0 monofilament', 12], ['Hechtdraad 4-0 monofilament', 12], ['Hechtdraad 3-0 multifilament', 12], ['Huidstapler 35 clips', null], ['Wondsluitstrips 6×75 mm', 50], ['Wondsluitstrips 12×100 mm', 50], ['Hechtdraad 0 versterkt', 12], ['Wondpleister 10×8 cm', 50], ['Wondpleister 15×8 cm', 50], ['Folieverband 6×7 cm', 100], ['Folieverband 10×12 cm', 50], ['Weefsellijm 0,5 ml', 10]],
        'Afdekmateriaal & sets' => [['Angiografieset standaard', 4], ['Angiografieset radialis', 4], ['Afdekdoek 150×250 cm', 10], ['Afdekdoek met fenestratie', 10], ['Hoes C-boog', 10], ['Hoes loodscherm', 10], ['Hoes echokop', 20], ['Biopsieset', 6], ['PICC-set', 6], ['Nefrostomieset basis', 6], ['Operatiejas steriel M', 20], ['Operatiejas steriel L', 20], ['Operatiejas steriel XL', 20]],
        'PICC & fixatie' => [['PICC-lijn 4F enkellumen', null], ['PICC-lijn 5F dubbellumen', null], ['PICC-lijn 6F triple-lumen', null], ['Power-PICC 5F dubbellumen', null], ['Midline 4F 10 cm', null], ['Fixatiepleister PICC', 25], ['Fixatiepleister groot', 25], ['Transparante afdekpleister', 50], ['Naaldloze connector', 50], ['Afsluitdop luer-lock', 100], ['Introducerset micro 4F', null], ['ECG-navigatie-elektrode', 10]],
        'Infusie & oplossingen' => [['NaCl 0,9% 100 ml', 20], ['NaCl 0,9% 250 ml', 20], ['NaCl 0,9% 500 ml', 20], ['NaCl 0,9% 1000 ml', 10], ['Glucose 5% 500 ml', 20], ['Ringerlactaat 1000 ml', 10], ['Infuussysteem standaard', 50], ['Infuussysteem lichtwerend', 50], ['Drukzak 1000 ml', 10], ['Spoelspuit NaCl 10 ml', 30], ['Spoelspuit NaCl 5 ml', 30], ['Heparineslot 100 IE/ml 5 ml', 10]],
        'Naalden' => [['Punctienaald 18G 7 cm', 10], ['Punctienaald 21G 15 cm', 10], ['Micropunctieset 21G', 5], ['Biopsienaald 16G 10 cm', null], ['Biopsienaald 18G 15 cm', null], ['Coaxiale naald 17G', null], ['Injectienaald 23G', 100], ['Opzuignaald 18G', 100], ['Dunne punctienaald 22G 20 cm', 10]],
        'Hemostase & sluitsystemen' => [['Sluitsysteem 6F', null], ['Sluitsysteem 8F', null], ['Sluitsysteem met plug 7F', null], ['Compressiebandje radialis', 10], ['Compressiepleister femoralis', 10], ['Hemostatisch kompres', 10]],
        'Handschoenen' => [['Steriele handschoenen latexvrij maat 6,5', 50], ['Steriele handschoenen latexvrij maat 7', 50], ['Steriele handschoenen latexvrij maat 7,5', 50], ['Steriele handschoenen latexvrij maat 8', 50], ['Steriele handschoenen latexvrij maat 8,5', 50]],
        'Contrast' => [['Contrastmiddel 300 mg I/ml 50 ml', 10], ['Contrastmiddel 300 mg I/ml 100 ml', 10], ['Contrastmiddel 350 mg I/ml 100 ml', 10], ['Contrastmiddel 320 mg I/ml 200 ml', 10]],
        'Overig' => [['Reinigingsdoekjes loodschort', 24], ['Stralingsbeschermingskapje', 10], ['Markeerstift steriel', 50]],
        'Desinfectie' => [['Chloorhexidine 2% in alcohol 250 ml', 12], ['Chloorhexidine-applicator 3 ml', 25], ['Alcoholswabs 70%', 100]],
    ];
    foreach ($lijst as $cat => $items) foreach ($items as [$naam, $doos]) $c[$cat][] = [$naam, [], ['doos' => $doos]];
    return $c;
}

/**
 * Genereert alle demodata en geeft die als SQL-opdrachten aan $schrijf
 * (zonder afsluitende puntkomma). Opties: dagen (60-1100, standaard 730),
 * seed, tot (Y-m-d, standaard vandaag).
 */
function genereerDemodata(callable $schrijf, array $opties = [], ?callable $log = null): array {
    $log ??= static function (string $r): void {};
    $dagen = max(60, min(1100, (int) ($opties['dagen'] ?? 730)));
    $seed = (int) ($opties['seed'] ?? 2026);
    $eind = new DateTimeImmutable(($opties['tot'] ?? date('Y-m-d')) . ' 00:00:00');
    $start = $eind->modify("-$dagen days");
    mt_srand($seed);
    $s = new DemoSink($schrijf, 250, $opties['opRij'] ?? null);

    // --- vaste opzet -------------------------------------------------------
    $LOC = ['ik' => 'Interventiekamer 1', 'hybok' => 'Hybride OK', 'kar' => 'Spoedkar', 'berging' => 'Centrale berging'];
    $KASTEN = ['ik' => ['Kast A', 'Kast B', 'Kast C', 'Kast D', 'Kast E', 'Kast F'], 'hybok' => ['Kast 1', 'Kast 2', 'Kast 3', 'Kast 4', 'Kast 5'], 'berging' => ['Stelling 1', 'Stelling 2', 'Stelling 3', 'Stelling 4', 'Stelling 5', 'Stelling 6']];
    $LABORANTEN = ['Sanne Verhoef' => 1.4, 'Joris Kampman' => 1.2, 'Lotte Brinkhorst' => 1.3, 'Daan Overbeek' => 0.9, 'Femke Hulshof' => 1.1, 'Bas Terlingen' => 0.8, 'Iris Wolterink' => 1.0, 'Thijs Mulderij' => 0.7, 'Noor Haverkamp' => 1.0, 'Ruben Elzinga' => 0.6, 'Maud Stegeman' => 0.9, 'Koen Lammerink' => 0.5];
    $ARTSEN = ['dr. E. Valkenburg', 'dr. M. Oosterhuis', 'dr. R. Tjepkema', 'dr. A. Brouwershaven', 'dr. S. Kortenhorst', 'dr. H. Dijkhuizen', 'dr. L. Westerveld', 'dr. P. Ramaker'];
    $PRODUCENTEN = [
        'Nordvasc Medical' => ['Stent', 'Ballon', 'Sheath'], 'Arteon Devices' => ['Stent', 'Ballon', 'Catheter'], 'Corvia Medical' => ['Stent', 'Embolisatie'],
        'Endolux' => ['Embolisatie', 'Catheter'], 'Vasoria' => ['Voerdraad', 'Catheter', 'Sheath'], 'Lumenix' => ['Voerdraad', 'Toebehoren'],
        'Hemocor' => ['Hemostase & sluitsystemen', 'Sheath'], 'Angiotek' => ['Catheter', 'Voerdraad', 'Embolisatie'], 'Uroflow Medical' => ['Urologie', 'Naalden'],
        'Sanicare Supplies' => ['Afdekmateriaal & sets', 'Handschoenen', 'Overig'], 'Pharmalis' => ['Geneesmiddelen'], 'Clarix Imaging' => ['Contrast'],
        'Steriline' => ['Afdekmateriaal & sets', 'Desinfectie'], 'Flexura' => ['Toebehoren', 'Infusie & oplossingen'], 'Polaris Interventional' => ['Ballon', 'Stent', 'Embolisatie'],
        'Meridia Surgical' => ['Hechtmateriaal & wondsluiting'], 'Infusia' => ['Infusie & oplossingen', 'PICC & fixatie'], 'Venaline' => ['PICC & fixatie'],
        'Glovex' => ['Handschoenen'], 'Desinfa' => ['Desinfectie', 'Overig'], 'Punctura' => ['Naalden', 'Toebehoren'],
    ];
    $AANTAL = ['Stent' => 86, 'Catheter' => 60, 'Embolisatie' => 52, 'Ballon' => 48, 'Sheath' => 41, 'Voerdraad' => 33, 'Toebehoren' => 21, 'Geneesmiddelen' => 14, 'Urologie' => 14, 'Hechtmateriaal & wondsluiting' => 13, 'Afdekmateriaal & sets' => 13, 'PICC & fixatie' => 12, 'Infusie & oplossingen' => 12, 'Naalden' => 9, 'Hemostase & sluitsystemen' => 6, 'Handschoenen' => 5, 'Contrast' => 4, 'Overig' => 3, 'Desinfectie' => 3];
    $PRIJS = ['Stent' => [350, 1400], 'Catheter' => [25, 180], 'Embolisatie' => [120, 450], 'Ballon' => [150, 450], 'Sheath' => [15, 90], 'Voerdraad' => [20, 140], 'Toebehoren' => [2, 45], 'Geneesmiddelen' => [2, 60], 'Urologie' => [25, 220], 'Hechtmateriaal & wondsluiting' => [2, 25], 'Afdekmateriaal & sets' => [6, 90], 'PICC & fixatie' => [3, 180], 'Infusie & oplossingen' => [1, 8], 'Naalden' => [4, 60], 'Hemostase & sluitsystemen' => [20, 260], 'Handschoenen' => [0.6, 1.5], 'Contrast' => [15, 70], 'Overig' => [2, 30], 'Desinfectie' => [3, 15]];
    $HOUDBAAR = ['Geneesmiddelen' => [300, 700], 'Infusie & oplossingen' => [400, 700], 'Desinfectie' => [400, 800], 'Contrast' => [500, 900], 'Ballon' => [500, 900], 'Hemostase & sluitsystemen' => [500, 900], 'PICC & fixatie' => [600, 900]];
    $PROC = [
        ['naam' => 'PTA / stenting perifeer', 'lab' => 0, 'items' => [7, 12], 'kamer' => ['ik' => 0.24, 'hybok' => 0.45], 'cats' => ['Sheath' => 1.2, 'Voerdraad' => 2, 'Catheter' => 1, 'Ballon' => 1.6, 'Stent' => 1, 'Contrast' => 1, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Hemostase & sluitsystemen' => 0.6, 'Geneesmiddelen' => 0.8, 'Toebehoren' => 1, 'Infusie & oplossingen' => 0.5]],
        ['naam' => 'Embolisatie', 'lab' => 0, 'items' => [7, 13], 'kamer' => ['ik' => 0.14, 'hybok' => 0.30], 'cats' => ['Sheath' => 1, 'Voerdraad' => 1.5, 'Catheter' => 2, 'Embolisatie' => 3, 'Contrast' => 1, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Geneesmiddelen' => 0.8, 'Toebehoren' => 1]],
        ['naam' => 'TIPS', 'lab' => 0, 'items' => [9, 14], 'kamer' => ['ik' => 0.02, 'hybok' => 0.10], 'cats' => ['Sheath' => 1, 'Voerdraad' => 1.5, 'Catheter' => 1, 'Naalden' => 1, 'Ballon' => 1, 'Stent' => 1, 'Contrast' => 1, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Geneesmiddelen' => 1, 'Toebehoren' => 1]],
        ['naam' => 'Angiografie diagnostisch', 'lab' => 0, 'items' => [5, 8], 'kamer' => ['ik' => 0.08, 'hybok' => 0.10], 'cats' => ['Sheath' => 1, 'Catheter' => 1.2, 'Voerdraad' => 1, 'Contrast' => 1, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Hemostase & sluitsystemen' => 0.7, 'Toebehoren' => 0.6]],
        ['naam' => 'Nefrostomie', 'lab' => 0, 'items' => [5, 9], 'kamer' => ['ik' => 0.12, 'hybok' => 0.03], 'cats' => ['Urologie' => 2, 'Naalden' => 1, 'Voerdraad' => 1, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Hechtmateriaal & wondsluiting' => 1, 'Geneesmiddelen' => 1, 'Desinfectie' => 0.6]],
        ['naam' => 'PICC-lijn', 'lab' => 1, 'items' => [4, 7], 'kamer' => ['ik' => 0.18, 'kar' => 0.6], 'cats' => ['PICC & fixatie' => 2, 'Naalden' => 1, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Desinfectie' => 1, 'Hechtmateriaal & wondsluiting' => 0.6, 'Infusie & oplossingen' => 0.8]],
        ['naam' => 'Drainage', 'lab' => 0, 'items' => [4, 8], 'kamer' => ['ik' => 0.12, 'kar' => 0.25], 'cats' => ['Naalden' => 1, 'Voerdraad' => 0.8, 'Urologie' => 0.6, 'Hechtmateriaal & wondsluiting' => 1, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Geneesmiddelen' => 1, 'Overig' => 0.6]],
        ['naam' => 'Biopsie', 'lab' => 0, 'items' => [3, 6], 'kamer' => ['ik' => 0.10, 'kar' => 0.15], 'cats' => ['Naalden' => 2, 'Afdekmateriaal & sets' => 1, 'Handschoenen' => 1, 'Desinfectie' => 1, 'Geneesmiddelen' => 1, 'Hechtmateriaal & wondsluiting' => 0.7]],
    ];
    $PROC_PER_DAG = ['ik' => [11.0, 1.0], 'hybok' => [4.5, 0.3], 'kar' => [0.8, 0.4]]; // [werkdag, weekend]
    $HOEVEEL = ['Handschoenen' => [2, 4], 'Contrast' => [1, 2], 'Infusie & oplossingen' => [1, 2], 'Geneesmiddelen' => [1, 2]];

    $dt = fn(DateTimeImmutable $d, int $minVan, int $minTot) => $d->modify('+' . demoTussen($minVan, $minTot) . ' minutes')->format('Y-m-d H:i:s');
    $batchNr = 0;
    $batch = function () use (&$batchNr, $seed): string { return md5('demo-' . $seed . '-' . (++$batchNr)); };

    // --- opruimen en basis -------------------------------------------------
    $log('Bestaande demo- en voorraadgegevens leegmaken (gebruikers blijven staan)...');
    $s->sql('SET FOREIGN_KEY_CHECKS = 0');
    $s->sql("INSERT INTO app_instellingen (sleutel, waarde) VALUES ('" . DEMODATA_MARKER . "', 'bezig') ON DUPLICATE KEY UPDATE waarde = 'bezig'");
    foreach (DEMODATA_TABELLEN as $t) $s->sql("DELETE FROM `$t`");
    $s->sql('DELETE FROM locaties WHERE vast_slot = 0');
    $volg = 1;
    foreach ($LOC as $slot => $naam) {
        $s->sql('UPDATE locaties SET naam = ' . demoSqlWaarde($naam) . ", actief = 1, volgorde = $volg, logistiek_automatisch = 0 WHERE sleutel = '$slot'");
        $volg++;
    }
    $v = 1;
    foreach (array_keys($AANTAL) as $cat) {
        $q = demoSqlWaarde($cat);
        $s->sql("INSERT INTO categorieen (naam, volgorde) SELECT $q, $v FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM categorieen WHERE naam = $q)");
        $s->sql("UPDATE categorieen SET actief = 1 WHERE naam = $q");
        $v++;
    }

    // Producenten
    $prodId = []; $levertijd = [];
    $i = 1;
    foreach ($PRODUCENTEN as $naam => $cats) {
        $prodId[$naam] = $i;
        $levertijd[$naam] = demoTussen(3, 12);
        $dom = strtolower(preg_replace('/[^a-z]/i', '', $naam));
        $s->rij('producenten', ['id' => $i, 'naam' => $naam, 'website' => "https://www.$dom.example", 'email' => "orders@$dom.example", 'telefoon' => null, 'opmerking' => 'Fictieve producent (demodata).', 'aangemaakt_op' => $start->format('Y-m-d 09:00:00'), 'bijgewerkt_op' => $start->format('Y-m-d 09:00:00')]);
        $i++;
    }
    $makers = [];
    foreach ($PRODUCENTEN as $naam => $cats) foreach ($cats as $cat) $makers[$cat][] = $naam;

    // Specialisten en procedures
    $i = 1;
    foreach ($ARTSEN as $naam) $s->rij('specialisten', ['id' => $i++, 'naam' => $naam, 'type' => 'arts', 'email' => null, 'actief' => 1, 'aangemaakt_op' => $start->format('Y-m-d 09:00:00')]);
    foreach (array_slice(array_keys($LABORANTEN), 0, 4) as $naam) $s->rij('specialisten', ['id' => $i++, 'naam' => $naam, 'type' => 'laborant', 'email' => null, 'actief' => 1, 'aangemaakt_op' => $start->format('Y-m-d 09:00:00')]);
    foreach ($PROC as $k => $p) $s->rij('procedure_typen', ['id' => $k + 1, 'naam' => $p['naam'], 'actief' => 1, 'aangemaakt_op' => $start->format('Y-m-d 09:00:00'), 'laborant_toegestaan' => $p['lab']]);

    // Kasten
    $kastId = []; $kastNaam = []; $k = 1;
    foreach ($KASTEN as $slot => $namen) foreach ($namen as $n) {
        $kastId[$slot][] = $k; $kastNaam[$k] = $n;
        $s->rij('kasten', ['id' => $k, 'locatie_sleutel' => $slot, 'naam' => $n, 'aangemaakt_op' => $start->format('Y-m-d 08:00:00'), 'noodvoorraad' => 0, 'als_scanlocatie' => 0, 'ouder_id' => null]);
        $k++;
    }

    // --- producten ---------------------------------------------------------
    $log('Producten verzinnen...');
    $cat = demoCatalogus();
    $A = []; $perCat = []; $seq = 1;
    foreach ($AANTAL as $c => $n) {
        $kandidaten = $cat[$c];
        // Willekeurig maar reproduceerbaar kiezen.
        for ($x = count($kandidaten) - 1; $x > 0; $x--) { $y = mt_rand(0, $x); [$kandidaten[$x], $kandidaten[$y]] = [$kandidaten[$y], $kandidaten[$x]]; }
        foreach (array_slice($kandidaten, 0, $n) as $rank => [$naam, $specs, $extra]) {
            $basis = '29' . str_pad((string) $seq, 10, '0', STR_PAD_LEFT); // 12 cijfers
            $ean = demoGtin('0' . $basis);
            $doos = $extra['doos'] ?? null;
            $prijsBereik = $extra['prijs'] ?? $PRIJS[$c];
            $prijs = round($prijsBereik[0] + demoRnd() * ($prijsBereik[1] - $prijsBereik[0]), $prijsBereik[1] < 5 ? 2 : 0);
            $producent = demoKies($makers[$c]);
            $lot = match (true) {
                in_array($c, ['Stent', 'Embolisatie'], true) => 'met_lot',
                in_array($c, ['Handschoenen', 'Desinfectie'], true) => 'zonder_lot',
                $doos !== null && in_array($c, ['Naalden', 'Hechtmateriaal & wondsluiting'], true) && demoKans(0.4) => 'via_doos',
                default => 'automatisch',
            };
            $besteltype = in_array($c, ['Geneesmiddelen', 'Infusie & oplossingen', 'Contrast'], true) || demoKans(0.28) ? 'Handmatig' : 'Automatisch';
            $A[] = [
                'id' => $seq, 'ean' => $ean, 'doos_ean' => $doos ? demoGtin('1' . $basis) : null, 'epd' => $doos,
                'naam' => $naam, 'cat' => $c, 'prijs' => (float) $prijs, 'producent' => $producent, 'merk' => $extra['merk'] ?? null,
                'specs' => $specs, 'lot' => $lot, 'besteltype' => $besteltype, 'w' => 1 / (($rank + 1) ** 0.9),
                'aantal' => $extra['aantal'] ?? ($HOEVEEL[$c] ?? [1, 1]), 'houdbaar' => $HOUDBAAR[$c] ?? [700, 1300],
                'van' => 0, 'tot' => PHP_INT_MAX, 'status' => 'Actief', 'vervangend' => null,
            ];
            $perCat[$c][] = count($A) - 1;
            $seq++;
        }
    }
    // Uitfaseren: 6 producten worden halverwege vervangen door een opvolger.
    $wissel = (int) ($dagen * 0.6);
    foreach (['Stent', 'Ballon', 'Catheter', 'Voerdraad', 'Sheath', 'Embolisatie'] as $c) {
        $oud = $perCat[$c][1]; $nieuw = $perCat[$c][count($perCat[$c]) - 1];
        $A[$oud]['tot'] = $wissel; $A[$oud]['status'] = 'Niet meer in gebruik'; $A[$oud]['vervangend'] = $A[$nieuw]['id'];
        $A[$nieuw]['van'] = $wissel; $A[$nieuw]['w'] = $A[$oud]['w'];
    }
    foreach ([$perCat['Urologie'][3], $perCat['Toebehoren'][5], $perCat['PICC & fixatie'][4]] as $x) $A[$x]['status'] = 'Niet leverbaar';
    // Patiëntgebonden (Eenmalig): niet op voorraad.
    $EENMALIG = [];
    foreach ([['Stentgraft aorta-iliacaal 24×120 mm', 'Stent'], ['Stentgraft aorta-iliacaal 28×140 mm', 'Stent'], ['Stentgraft iliacaal 12×80 mm', 'Stent'], ['Stentgraft perifeer 8×150 mm', 'Stent'], ['Gefenestreerde stentgraft op maat', 'Stent'], ['TIPS-stentgraft 10×70 mm', 'Stent'], ['Vasculaire plug XL 20 mm', 'Embolisatie'], ['Vasculaire plug XL 22 mm', 'Embolisatie'], ['Thrombectomiekatheter 8F', 'Catheter'], ['Leverembolisatieset partikels 40 µm', 'Embolisatie']] as [$naam, $c]) {
        $basis = '29' . str_pad((string) $seq, 10, '0', STR_PAD_LEFT); // 12 cijfers
        $A[] = ['id' => $seq, 'ean' => demoGtin('0' . $basis), 'doos_ean' => null, 'epd' => null, 'naam' => $naam, 'cat' => $c, 'prijs' => (float) demoTussen(1800, 9500), 'producent' => demoKies($makers[$c]), 'merk' => null, 'specs' => [], 'lot' => 'met_lot', 'besteltype' => 'Eenmalig', 'w' => 0, 'aantal' => [1, 1], 'houdbaar' => [700, 1100], 'van' => 0, 'tot' => PHP_INT_MAX, 'status' => 'Actief', 'vervangend' => null];
        $EENMALIG[] = count($A) - 1;
        $seq++;
    }
    foreach ($A as $a) {
        $foto = demoKans(0.88) ? demoFoto($a['naam'], $a['cat']) : null;
        $s->rij('artikelen', [
            'id' => $a['id'], 'ean' => $a['ean'], 'doos_ean' => $a['doos_ean'], 'eenheden_per_doos' => $a['epd'], 'productnaam' => $a['naam'],
            'categorie' => $a['cat'], 'besteltype' => $a['besteltype'], 'status' => $a['status'], 'lot_tracking' => $a['lot'],
            'vervangend_artikel_id' => $a['vervangend'], 'artikelref' => strtoupper(substr(preg_replace('/[^a-z]/i', '', $a['producent']), 0, 3)) . '-' . (10000 + $a['id'] * 7),
            'producent' => $a['producent'], 'merk' => $a['merk'], 'prijs' => $a['prijs'],
            'specs' => $a['specs'] ? json_encode($a['specs'], JSON_UNESCAPED_UNICODE) : null,
            'foto_data' => $foto, 'foto_mime' => $foto ? 'image/svg+xml' : null,
            'aangemaakt_op' => $start->modify('-' . demoTussen(1, 60) . ' days')->format('Y-m-d 10:00:00'), 'bijgewerkt_op' => $start->format('Y-m-d 10:00:00'),
        ]);
    }

    // --- verwacht verbruik -> plaatsing en min/max -------------------------
    $gemProc = [];
    foreach ($PROC_PER_DAG as $slot => [$wd, $we]) $gemProc[$slot] = (5 * $wd + 2 * $we) / 7;
    $catW = []; foreach ($perCat as $c => $idx) foreach ($idx as $x) $catW[$c] = ($catW[$c] ?? 0) + $A[$x]['w'];
    $rate = []; // [slot][i]
    foreach ($PROC_PER_DAG as $slot => $_) {
        $somF = 0; foreach ($PROC as $p) $somF += $p['kamer'][$slot] ?? 0;
        foreach ($PROC as $p) {
            $f = ($p['kamer'][$slot] ?? 0) / $somF; if ($f <= 0) continue;
            $items = ($p['items'][0] + $p['items'][1]) / 2; $somC = array_sum($p['cats']);
            foreach ($p['cats'] as $c => $cw) foreach ($perCat[$c] ?? [] as $x) {
                $q = ($A[$x]['aantal'][0] + $A[$x]['aantal'][1]) / 2;
                $rate[$slot][$x] = ($rate[$slot][$x] ?? 0) + $gemProc[$slot] * $f * $items * ($cw / $somC) * ($A[$x]['w'] / $catW[$c]) * $q;
            }
        }
    }
    $plek = []; // [slot][i] = [kast, min, max]
    $kastVoorCat = function (string $slot, string $c) use ($kastId, $AANTAL): int {
        $ids = $kastId[$slot]; $pos = array_search($c, array_keys($AANTAL), true);
        return $ids[$pos % count($ids)];
    };
    $bergingRate = [];
    foreach ($A as $x => $a) {
        if ($a['besteltype'] === 'Eenmalig') continue;
        $totaal = 0;
        foreach (['ik' => 0.008, 'hybok' => 0.012, 'kar' => 0.01] as $slot => $drempel) {
            $r = $rate[$slot][$x] ?? 0; $totaal += $r;
            if ($r < $drempel) continue;
            $min = max(1, (int) ceil($r * 4)); $max = max($min + 1, (int) ceil($r * 10));
            if ($a['epd']) { $max = max($max, $a['epd']); $min = min($min, $max - 1); }
            $plek[$slot][$x] = [$slot === 'kar' ? null : $kastVoorCat($slot, $a['cat']), $min, $max];
        }
        $bergingRate[$x] = $totaal;
        $L = $levertijd[$a['producent']];
        $min = max(1, (int) ceil($totaal * ($L + 4))); $max = max($min + 2, (int) ceil($totaal * ($L + 20)));
        if ($a['epd']) $max = (int) (ceil($max / $a['epd']) * $a['epd']);
        $plek['berging'][$x] = [$kastVoorCat('berging', $a['cat']), $min, $max];
    }

    // --- simulatie ---------------------------------------------------------
    $voorraad = []; // [slot][i] = lijst [lot, verval, aantal, kast]
    $tid = 0;
    $tl = function (string $ts, string $type, int $x, string $slot, ?string $lot, ?string $verval, ?int $kast, int $n, ?string $door, ?string $b, array $extra = []) use (&$tid, $s, $A, $LOC): int {
        $a = $A[$x]; $tid++;
        $gs1 = null;
        if (in_array($type, ['Ontvangst', 'Verbruik', 'Verplaatsing in', 'Verplaatsing uit', 'Vervallen', 'Retournering'], true)) {
            $code = ($extra['doos'] ?? false) && $a['doos_ean'] ? $a['doos_ean'] : $a['ean'];
            $gs1 = '01' . $code . ($verval ? '17' . date('ymd', strtotime($verval)) : '') . ($lot ? '10' . $lot : '');
        }
        $s->rij('transactielog', [
            'id' => $tid, 'tijdstempel' => $ts, 'batch_id' => $b, 'ean' => $a['ean'], 'lot' => $lot, 'vervaldatum' => $verval,
            'locatie' => $LOC[$slot], 'kast_id' => $kast, 'transactietype' => $type, 'hoeveelheid' => $n, 'prijs_op_moment' => $a['prijs'],
            'specialist' => $extra['specialist'] ?? null, 'procedure_type' => $extra['procedure'] ?? null, 'aangemaakt_door' => $door,
            'opmerking' => $extra['opmerking'] ?? null, 'gs1_raw' => $gs1, 'productnaam' => $a['naam'], 'aangemaakt_op' => $ts,
        ]);
        return $tid;
    };
    $sorteer = function (array &$lotten): void { usort($lotten, fn($p, $q) => strcmp($p[1] ?? '9999', $q[1] ?? '9999')); };
    $op = function (string $slot, int $x) use (&$voorraad): int { $n = 0; foreach ($voorraad[$slot][$x] ?? [] as $l) $n += $l[2]; return $n; };
    $neem = function (string $slot, int $x, int $n) use (&$voorraad): array {
        $uit = [];
        if (empty($voorraad[$slot][$x])) return [];
        // Let op: per referentie over de echte array (niet over "?? []", dat is een kopie).
        foreach ($voorraad[$slot][$x] as &$l) {
            if ($n <= 0) break;
            $m = min($n, $l[2]); if ($m <= 0) continue;
            $l[2] -= $m; $n -= $m; $uit[] = [$l[0], $l[1], $m, $l[3]];
        }
        unset($l);
        $voorraad[$slot][$x] = array_values(array_filter($voorraad[$slot][$x], fn($l) => $l[2] > 0));
        return $uit;
    };
    $neemLot = function (string $slot, int $x, ?string $lot, ?string $verval, ?int $kast, int $n) use (&$voorraad): void {
        foreach ($voorraad[$slot][$x] ?? [] as $k => $l) if ($l[0] === $lot && $l[1] === $verval && $l[3] === $kast) {
            $voorraad[$slot][$x][$k][2] -= min($n, $l[2]);
            if ($voorraad[$slot][$x][$k][2] <= 0) $voorraad[$slot][$x] = array_values(array_filter($voorraad[$slot][$x], fn($q) => $q[2] > 0));
            return;
        }
    };
    $leg = function (string $slot, int $x, ?string $lot, ?string $verval, int $n, ?int $kast) use (&$voorraad, $sorteer): void {
        foreach ($voorraad[$slot][$x] ?? [] as $k => $l) if ($l[0] === $lot && $l[1] === $verval && $l[3] === $kast) { $voorraad[$slot][$x][$k][2] += $n; return; }
        $voorraad[$slot][$x][] = [$lot, $verval, $n, $kast];
        $sorteer($voorraad[$slot][$x]);
    };
    $lotNr = 0;
    $nieuwLot = function (int $x, DateTimeImmutable $dag, bool $kort = false) use (&$lotNr, $A): array {
        $a = $A[$x]; $lotNr++;
        $lot = $a['lot'] === 'zonder_lot' ? null : match ($lotNr % 4) { 0 => 'L' . $dag->format('ym') . sprintf('%04d', $lotNr % 10000), 1 => (string) (10000000 + $lotNr * 37 % 89999999), 2 => strtoupper(substr(md5((string) $lotNr), 0, 2)) . sprintf('%05d', $lotNr % 100000), default => $dag->format('y') . 'B' . sprintf('%05d', $lotNr % 100000) };
        $d = $kort ? demoTussen(25, 140) : demoTussen($a['houdbaar'][0], $a['houdbaar'][1]);
        return [$lot, $dag->modify("+$d days")->format('Y-m-d')];
    };
    $feestdag = fn(DateTimeImmutable $d) => in_array($d->format('m-d'), ['01-01', '04-27', '12-25', '12-26'], true);
    $werkdag = fn(DateTimeImmutable $d) => (int) $d->format('N') <= 5 && !$feestdag($d);
    $seizoen = function (DateTimeImmutable $d): float {
        $m = (int) $d->format('n'); $dd = (int) $d->format('j');
        if ($m === 12 && $dd >= 20) return 0.6;
        if ($m === 7 || $m === 8) return 0.78;
        return 1.0;
    };
    $dienst = function () use ($LABORANTEN): array {
        $namen = $LABORANTEN; $op = [];
        $n = demoTussen(3, 5);
        while (count($op) < $n && $namen) { $k = demoGewogen($namen); $op[$k] = $LABORANTEN[$k]; unset($namen[$k]); }
        return $op;
    };
    $scanlog = function (string $ts, string $door, string $soort, ?string $slot, int $n) use ($s, $LOC): void {
        $s->rij('scan_log', ['tijdstempel' => $ts, 'gebruiker_naam' => $door, 'soort' => $soort, 'locatie' => $slot ? $LOC[$slot] : null, 'aantal_scans' => $n, 'bron' => demoKans(0.1) ? 'naam' : 'scan']);
    };

    $orders = []; $orderId = 0; $openPer = []; // [i] => open aantal
    $leveringen = []; // [Y-m-d] => lijst [orderId, aantal]
    $tellingDag = [];
    foreach (['ik' => 20, 'hybok' => 27, 'kar' => 34, 'berging' => 41] as $slot => $off) for ($t = $off; $t < $dagen; $t += 91) $tellingDag[$t][] = $slot;
    $kastGeteld = []; $locGeteld = [];
    $catKeys = array_keys($AANTAL);

    $log("Twee jaar afdeling naspelen ($dagen dagen)...");
    for ($d = 0; $d <= $dagen; $d++) {
        $dag = $start->modify("+$d days");
        $datum = $dag->format('Y-m-d');
        $isWerk = $werkdag($dag);
        $team = $dienst();
        $wie = fn() => demoGewogen($team);

        // Dag 0: eerste ontvangst in de berging (start registratie).
        if ($d === 0) {
            $b = $batch(); $door = $wie(); $n = 0;
            foreach ($plek['berging'] as $x => [$kast, $min, $max]) {
                if ($A[$x]['van'] > 0) continue;
                $totaal = $max;
                [$lot, $verval] = $nieuwLot($x, $dag->modify('-' . demoTussen(10, 300) . ' days'));
                $leg('berging', $x, $lot, $verval, $totaal, $kast);
                $tl($dt($dag, 420, 480), 'Ontvangst', $x, 'berging', $lot, $verval, $kast, $totaal, $door, $b, ['opmerking' => 'Beginvoorraad', 'doos' => (bool) $A[$x]['epd']]);
                $n++;
            }
            $scanlog($dt($dag, 480, 490), $door, 'inboeken', 'berging', $n);
        }

        // Leveringen (werkdag; anders doorschuiven).
        if ($isWerk) {
            foreach ($leveringen as $ld => $lijst) {
                if ($ld > $datum) continue;
                $b = $batch(); $door = $wie(); $n = 0;
                foreach ($lijst as [$oid, $aantal]) {
                    $o = &$orders[$oid]; $x = $o['x'];
                    [$lot, $verval] = $nieuwLot($x, $dag, demoKans(0.05));
                    $kast = $plek['berging'][$x][0] ?? null;
                    $ts = $dt($dag, 600, 840);
                    $id = $tl($ts, 'Ontvangst', $x, 'berging', $lot, $verval, $kast, $aantal, $door, $b, ['doos' => (bool) $A[$x]['epd']]);
                    $leg('berging', $x, $lot, $verval, $aantal, $kast);
                    $s->rij('order_ontvangsten', ['transactielog_id' => $id, 'order_id' => $oid, 'aantal' => $aantal, 'aangemaakt_op' => $ts]);
                    $o['ontvangen'] += $aantal; $o['eerst'] ??= $ts; $o['laatst'] = $ts;
                    $openPer[$x] = max(0, ($openPer[$x] ?? 0) - $aantal);
                    unset($o);
                    $n++;
                    if (demoKans(0.006)) {
                        $tl($dt($dag, 850, 900), 'Retournering', $x, 'berging', $lot, $verval, $kast, 1, $door, null, ['opmerking' => 'Verpakking beschadigd geleverd']);
                        $neemLot('berging', $x, $lot, $verval, $kast, 1);
                    }
                }
                if ($n) $scanlog($dt($dag, 840, 860), $door, 'inboeken', 'berging', $n);
                unset($leveringen[$ld]);
            }
        }

        // Bijvullen van kamers en kar vanuit de berging (begin van de dag).
        if ($isWerk) {
            foreach (['ik', 'hybok', 'kar'] as $slot) {
                $b = $batch(); $door = $wie(); $n = 0; $ts0 = $dt($dag, 440, 500);
                foreach ($plek[$slot] ?? [] as $x => [$kast, $min, $max]) {
                    if ($d < $A[$x]['van']) continue;
                    $hier = $op($slot, $x);
                    if ($hier >= $min) continue;
                    $tekort = $max - $hier; $epd = $A[$x]['epd'];
                    $wil = $epd ? max(1, intdiv($tekort, $epd)) * $epd : $tekort;
                    foreach ($neem('berging', $x, $wil) as [$lot, $verval, $m, $bk]) {
                        $tl($ts0, 'Verplaatsing uit', $x, 'berging', $lot, $verval, $bk, $m, $door, $b, ['opmerking' => 'Bijvullen ' . $LOC[$slot]]);
                        $tl($ts0, 'Verplaatsing in', $x, $slot, $lot, $verval, $kast, $m, $door, $b, ['opmerking' => 'Bijvullen']);
                        $leg($slot, $x, $lot, $verval, $m, $kast);
                        $n++;
                    }
                }
                if ($n) $scanlog($ts0, $door, 'verplaatsen', $slot, $n);
            }
        }

        // Procedures en verbruik.
        $f = $seizoen($dag) * (0.85 + demoRnd() * 0.3);
        foreach ($PROC_PER_DAG as $slot => [$wd, $we]) {
            $aantalProc = demoPoisson(($isWerk ? $wd : $we) * $f);
            for ($p = 0; $p < $aantalProc; $p++) {
                $kans = []; foreach ($PROC as $k => $pr) if (($pr['kamer'][$slot] ?? 0) > 0) $kans[$k] = $pr['kamer'][$slot];
                $pr = $PROC[demoGewogen($kans)];
                $specialist = $pr['lab'] && demoKans(0.6) ? demoKies(array_slice(array_keys($LABORANTEN), 0, 4)) : demoKies($ARTSEN);
                $door = $wie(); $b = $batch();
                $ts = $isWerk ? $dt($dag, 480 + (int) (540 * $p / max(1, $aantalProc)), 500 + (int) (540 * ($p + 1) / max(1, $aantalProc))) : $dt($dag, 0, 1380);
                $scans = 0;
                $items = demoTussen($pr['items'][0], $pr['items'][1]);
                for ($it = 0; $it < $items; $it++) {
                    $c = demoGewogen($pr['cats']);
                    $w = []; foreach ($perCat[$c] ?? [] as $x) {
                        if ($d < $A[$x]['van']) continue;
                        if ($d >= $A[$x]['tot'] && $op($slot, $x) + $op('berging', $x) === 0) continue;
                        $w[$x] = $A[$x]['w'] * ($d >= $A[$x]['tot'] ? 3 : 1);
                    }
                    if (!$w) continue;
                    $x = demoGewogen($w);
                    $n = demoTussen($A[$x]['aantal'][0], $A[$x]['aantal'][1]);
                    $bron = $op($slot, $x) > 0 ? $slot : 'berging';
                    foreach ($neem($bron, $x, $n) as [$lot, $verval, $m, $kast]) {
                        $tl($ts, 'Verbruik', $x, $bron, $lot, $verval, $kast, $m, $door, $b, ['specialist' => $specialist, 'procedure' => $pr['naam']]);
                        $scans += $m;
                    }
                }
                if ($scans) $scanlog($ts, $door, 'uitboeken', $slot, $scans);
            }
        }

        // Verlopen loten afboeken (niet in de laatste twee weken).
        if ($isWerk && $d < $dagen - 14) {
            foreach (['ik', 'hybok', 'kar', 'berging'] as $slot) {
                $b = null; $door = $wie(); $n = 0; $ts = $dt($dag, 900, 960);
                foreach ($voorraad[$slot] ?? [] as $x => $lotten) foreach ($lotten as $l) {
                    if ($l[1] === null || $l[1] >= $datum) continue;
                    $b ??= $batch();
                    $tl($ts, 'Vervallen', $x, $slot, $l[0], $l[1], $l[3], $l[2], $door, $b, ['opmerking' => 'Vervaldatum verstreken']);
                    $voorraad[$slot][$x] = array_values(array_filter($voorraad[$slot][$x], fn($q) => $q !== $l));
                    $n++;
                }
                if ($n) $scanlog($ts, $door, 'afboeken', $slot, $n);
            }
        }

        // Kwartaaltelling per locatie.
        foreach ($tellingDag[$d] ?? [] as $slot) {
            if (!$isWerk) { $tellingDag[$d + ($dag->format('N') === '6' ? 2 : 1)][] = $slot; continue; }
            $door = $wie(); $b = $batch(); $ts = $dt($dag, 780, 900); $n = 0;
            foreach ($plek[$slot] ?? [] as $x => [$kast, $min, $max]) {
                $n++;
                $s->rij('controle_log', ['ean' => $A[$x]['ean'], 'locatie' => $LOC[$slot], 'tijdstempel' => $ts, 'gebruiker_naam' => $door, 'bron' => 'telling']);
                $lotten = $voorraad[$slot][$x] ?? [];
                if ($lotten && demoKans(0.03)) {
                    $l = $lotten[0];
                    $tl($ts, 'Telling: tekort', $x, $slot, $l[0], $l[1], $l[3], 1, $door, $b, ['opmerking' => 'Kastcontrole']);
                    $neem($slot, $x, 1);
                } elseif ($lotten && demoKans(0.015)) {
                    $l = $lotten[count($lotten) - 1];
                    $tl($ts, 'Telling: overschot', $x, $slot, $l[0], $l[1], $l[3], 1, $door, $b, ['opmerking' => 'Kastcontrole']);
                    $leg($slot, $x, $l[0], $l[1], 1, $l[3]);
                }
            }
            foreach ($kastId[$slot] ?? [] as $kid) $kastGeteld[$slot][$kastNaam[$kid]] = $ts;
            $locGeteld[$slot] = $ts;
            $scanlog($ts, $door, 'controleren', $slot, $n);
        }

        // Bestellen voor de berging (einde werkdag).
        if ($isWerk) {
            foreach ($plek['berging'] as $x => [$kast, $min, $max]) {
                $a = $A[$x];
                if ($d < $a['van'] || $d >= $a['tot'] || $a['status'] === 'Niet leverbaar' && $d > $dagen - 40) continue;
                $hier = $op('berging', $x); $open = $openPer[$x] ?? 0;
                if ($hier + $open > $min) continue; // bestellen zodra het minimum bereikt is
                $n = $max - $hier - $open;
                if ($a['epd']) $n = (int) (ceil($n / $a['epd']) * $a['epd']);
                if ($n <= 0) continue;
                $orderId++;
                $ts = $dt($dag, 900, 990);
                $orders[$orderId] = ['x' => $x, 'ts' => $ts, 'besteld' => $n, 'ontvangen' => 0, 'door' => $wie(), 'kanaal' => $a['besteltype'] === 'Automatisch' ? 'Berging-bestellijst' : 'Handmatig', 'eerst' => null, 'laatst' => null];
                $openPer[$x] = $open + $n;
                $lt = max(1, $levertijd[$a['producent']] + demoTussen(-2, 4) + (demoKans(0.05) ? demoTussen(7, 18) : 0));
                $eerste = $dag->modify("+$lt days")->format('Y-m-d');
                if ($n >= 2 && demoKans(0.12)) {
                    $deel = max(1, (int) round($n * (0.5 + demoRnd() * 0.3)));
                    if ($a['epd']) $deel = max($a['epd'], (int) (floor($deel / $a['epd']) * $a['epd']));
                    if ($deel < $n) {
                        $leveringen[$eerste][] = [$orderId, $deel];
                        $leveringen[$dag->modify('+' . ($lt + demoTussen(3, 10)) . ' days')->format('Y-m-d')][] = [$orderId, $n - $deel];
                        continue;
                    }
                }
                $leveringen[$eerste][] = [$orderId, $n];
            }
            ksort($leveringen);
        }
    }

    // --- afronden ----------------------------------------------------------
    $log('Bestellingen, plekken en overige gegevens wegschrijven...');
    foreach ($orders as $oid => $o) {
        $s->rij('orders', ['id' => $oid, 'tijdstempel' => $o['ts'], 'ean' => $A[$o['x']]['ean'], 'productnaam' => $A[$o['x']]['naam'], 'hoeveelheid_besteld' => $o['besteld'], 'hoeveelheid_ontvangen' => $o['ontvangen'], 'besteller' => $o['door'], 'kanaal' => $o['kanaal'], 'opmerking' => null, 'aangemaakt_op' => $o['ts'], 'bijgewerkt_op' => $o['laatst'] ?? $o['ts'], 'laatst_ontvangen_op' => $o['laatst'], 'eerst_ontvangen_op' => $o['eerst']]);
    }
    foreach ($plek as $slot => $rijen) foreach ($rijen as $x => [$kast, $min, $max]) {
        if ($A[$x]['tot'] < PHP_INT_MAX && $op($slot, $x) === 0) continue; // uitgefaseerd en op
        $s->rij('product_plek', ['ean' => $A[$x]['ean'], 'locatie_sleutel' => $slot, 'kast_id' => $kast, 'is_vast' => 1, 'min_aantal' => $min, 'max_aantal' => $max]);
    }
    foreach ($kastGeteld as $slot => $kasten) foreach ($kasten as $naam => $ts) $s->rij('kast_tellingen', ['locatie_sleutel' => $slot, 'kastlocatie' => $naam, 'laatst_geteld_op' => $ts]);

    // Patiëntgebonden bestellingen (alleen een ordernummer, geen patiëntgegevens).
    $volgnr = [];
    for ($d = 7; $d <= $dagen; $d++) {
        $dag = $start->modify("+$d days");
        if (!$werkdag($dag) || !demoKans(0.3)) continue;
        $x = demoKies($EENMALIG); $a = $A[$x];
        // v1.1.30: ordernummer zoals Stocuro het zelf maakt (PO-jaar-volgnummer), geen patiëntnummer.
        $jr = $dag->format('Y'); $volgnr[$jr] = ($volgnr[$jr] ?? 0) + 1;
        $ordernr = 'PO-' . $jr . '-' . sprintf('%04d', $volgnr[$jr]);
        $leeftijd = $dagen - $d; $ts = $dt($dag, 540, 960);
        $status = match (true) { $leeftijd < 4 => 'Aangevraagd', $leeftijd < 10 => 'Besteld', $leeftijd < 20 => demoKans(0.5) ? 'Ontvangen' : 'Gebruikt', default => demoKans(0.93) ? 'Gebruikt' : 'Retourneren' };
        $pr = demoKies([$PROC[0], $PROC[1], $PROC[2]]);
        $behandel = $dag->modify('+' . demoTussen(5, 20) . ' days')->format('d-m-Y');
        $s->rij('eenmalige_bestellingen', ['aanvraag_id' => md5($ordernr), 'ordernummer' => $ordernr, 'tijdstempel' => $ts, 'artikelomschrijving' => $a['naam'], 'ean' => $a['ean'], 'lot' => null, 'vervaldatum' => null, 'hoeveelheid' => 1, 'aantal_aangevraagd' => 1, 'procedure_type' => $pr['naam'], 'specialist' => demoKies($ARTSEN), 'besteller' => demoGewogen($LABORANTEN), 'opmerking' => "Behandeling gepland op $behandel", 'status' => $status, 'aangemaakt_op' => $ts, 'bijgewerkt_op' => $ts]);
        $s->leeg('eenmalige_bestellingen');
        if (in_array($status, ['Ontvangen', 'Gebruikt', 'Retourneren'], true)) {
            $ont = $dag->modify('+' . demoTussen(3, 9) . ' days');
            [$lot, $verval] = $nieuwLot($x, $ont);
            $klaar = $status === 'Ontvangen' ? null : $ont->modify('+' . demoTussen(2, 10) . ' days')->format('Y-m-d 15:00:00');
            $s->sql('INSERT INTO eenmalige_bestelling_items (eenmalige_bestelling_id, ean, productnaam, lot, vervaldatum, onbekend, status, transactielog_id, ontvangst_verwerkt, afgehandeld_op, afgehandeld_door, gs1_raw, aangemaakt_op, aangemaakt_door) SELECT id, '
                . demoSqlWaarde($a['ean']) . ', ' . demoSqlWaarde($a['naam']) . ', ' . demoSqlWaarde($lot) . ', ' . demoSqlWaarde($verval) . ', 0, '
                . demoSqlWaarde(['Ontvangen' => 'ontvangen', 'Gebruikt' => 'verbruikt', 'Retourneren' => 'retour'][$status]) . ', NULL, 1, ' . demoSqlWaarde($klaar) . ', '
                . demoSqlWaarde($klaar ? demoGewogen($LABORANTEN) : null) . ', ' . demoSqlWaarde('01' . $a['ean'] . '17' . date('ymd', strtotime($verval)) . '10' . $lot) . ', '
                . demoSqlWaarde($ont->format('Y-m-d 11:00:00')) . ', ' . demoSqlWaarde(demoGewogen($LABORANTEN)) . ' FROM eenmalige_bestellingen WHERE aanvraag_id = ' . demoSqlWaarde(md5($ordernr)));
        }
    }

    foreach ($volgnr as $jr => $n) $s->rij('ordernummer_teller', ['jaar' => (int) $jr, 'laatste' => $n]);
    $s->leeg('ordernummer_teller');

    // Opmerkingen bij producten (een paar open: zichtbaar bij Taken).
    $teksten = [
        'minmax' => ['Min/max in de kamer is te laag, we komen elke week tekort.', 'Max kan omlaag, ligt al maanden onaangeroerd.', 'Graag per hele doos bijvullen, min/max past daar niet bij.'],
        'naam' => ['Naam klopt niet met de verpakking (lengte).', 'Maat ontbreekt in de productnaam.'],
        'kast' => ['Ligt tegenwoordig in een andere kast.', 'Staat in twee kasten, kan één plek worden.'],
        'overig' => ['Leverancier levert voortaan in dozen van 10.', 'Verpakking wordt vaak beschadigd geleverd.', 'Vervangend product nog niet ingericht.'],
    ];
    for ($o = 0; $o < 16; $o++) {
        $soort = demoKies(array_keys($teksten)); $x = demoKies(array_keys($plek['berging']));
        $ago = demoTussen(1, 150); $ts = $eind->modify("-$ago days")->format('Y-m-d') . ' ' . sprintf('%02d:%02d:00', demoTussen(8, 16), demoTussen(0, 59));
        $open = $ago < 25 || demoKans(0.15);
        $s->rij('product_opmerkingen', ['ean' => $A[$x]['ean'], 'soort' => $soort, 'tekst' => demoKies($teksten[$soort]), 'aangemaakt_op' => $ts, 'aangemaakt_door' => demoGewogen($LABORANTEN), 'status' => $open ? 'open' : 'afgehandeld', 'reactie' => $open ? null : 'Aangepast.', 'afgehandeld_op' => $open ? null : $eind->modify('-' . max(0, $ago - demoTussen(1, 10)) . ' days')->format('Y-m-d 16:00:00'), 'afgehandeld_door' => $open ? null : demoGewogen($LABORANTEN)]);
    }
    // Een paar onbekende scans om af te handelen.
    for ($o = 0; $o < 5; $o++) {
        $ean = demoGtin('028' . str_pad((string) (900 + $o), 10, '0', STR_PAD_LEFT));
        $ts = $eind->modify('-' . demoTussen(1, 20) . ' days')->format('Y-m-d 10:15:00');
        $s->rij('onbekende_scans', ['ean' => $ean, 'gs1_raw' => '01' . $ean, 'omschrijving' => 'Onbekend product (gescand bij verbruik)', 'locatie' => $LOC[demoKies(['ik', 'hybok'])], 'transactietype' => 'Verbruik', 'gebruiker_naam' => demoGewogen($LABORANTEN), 'status' => 'open', 'aangemaakt_op' => $ts, 'verwerkt_op' => null]);
    }

    $s->leeg();
    foreach ($locGeteld as $slot => $ts) $s->sql('UPDATE locaties SET laatst_geteld_op = ' . demoSqlWaarde($ts) . " WHERE sleutel = '$slot'");
    $s->sql("UPDATE app_instellingen SET waarde = " . demoSqlWaarde('geladen op ' . date('Y-m-d H:i') . ", seed $seed, $dagen dagen") . " WHERE sleutel = '" . DEMODATA_MARKER . "'");
    $s->sql("INSERT INTO audit_log (gebruiker_naam, actie, entiteit_type, details) VALUES ('systeem', 'demodata_geladen', 'demodata', " . demoSqlWaarde("Fictieve demodata geladen: $dagen dagen, seed $seed, " . ($s->aantal['transactielog'] ?? 0) . ' boekingen.') . ')');
    $s->sql('SET FOREIGN_KEY_CHECKS = 1');
    $log('Gereed: ' . count($A) . ' producten, ' . ($s->aantal['transactielog'] ?? 0) . ' boekingen, ' . count($orders) . ' bestellingen.');
    return ['aantallen' => $s->aantal, 'periode' => [$start->format('Y-m-d'), $eind->format('Y-m-d')]];
}
