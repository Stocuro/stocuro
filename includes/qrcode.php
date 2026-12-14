<?php
/**
 * QR-code als SVG (v1.1.31), zonder externe bibliotheek: Stocuro laadt
 * bewust niets van internet (zelfde reden als de eigen barcode-generator in
 * assets/js/app.js). Gebruikt voor het instellen van tweestapsverificatie
 * (otpauth://-link voor Microsoft Authenticator e.d.), zie includes/tweestap.php.
 *
 * Byte-modus, foutcorrectie M, versie 1 t/m 10 (tot 213 bytes). Volgt de
 * QR-standaard (ISO/IEC 18004); de opzet is die van Project Nayuki's
 * QR Code generator. Gecontroleerd met de testwaarden uit de standaard in
 * tests/tweestap_test.php.
 */
declare(strict_types=1);

/** Per versie (M): [codewoorden totaal, ec per blok, [[aantal blokken, data per blok], ...]]. */
const QR_VERSIES_M = [
    1 => [26, 10, [[1, 16]]],
    2 => [44, 16, [[1, 28]]],
    3 => [70, 26, [[1, 44]]],
    4 => [100, 18, [[2, 32]]],
    5 => [134, 24, [[2, 43]]],
    6 => [172, 16, [[4, 27]]],
    7 => [196, 18, [[4, 31]]],
    8 => [242, 22, [[2, 38], [2, 39]]],
    9 => [292, 22, [[3, 36], [2, 37]]],
    10 => [346, 26, [[4, 43], [1, 44]]],
];
const QR_UITLIJNING = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
    7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

/** Vermenigvuldigen in GF(256) met het QR-polynoom 0x11D. */
function qrGfMul(int $x, int $y): int {
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0x1FF;
        $z ^= (($y >> $i) & 1) * $x;
    }
    return $z & 0xFF;
}

/** Reed-Solomon-foutcorrectie: $graad codewoorden voor $data. */
function qrReedSolomon(array $data, int $graad): array {
    $deler = array_fill(0, $graad, 0);
    $deler[$graad - 1] = 1;
    $wortel = 1;
    for ($i = 0; $i < $graad; $i++) {
        for ($j = 0; $j < $graad; $j++) {
            $deler[$j] = qrGfMul($deler[$j], $wortel);
            if ($j + 1 < $graad) $deler[$j] ^= $deler[$j + 1];
        }
        $wortel = qrGfMul($wortel, 0x02);
    }
    $rest = array_fill(0, $graad, 0);
    foreach ($data as $b) {
        $factor = $b ^ array_shift($rest);
        $rest[] = 0;
        for ($i = 0; $i < $graad; $i++) $rest[$i] ^= qrGfMul($deler[$i], $factor);
    }
    return $rest;
}

/** Formaatinformatie (15 bits) voor foutcorrectie M en masker $masker. */
function qrFormaatBits(int $masker): int {
    $data = (0 << 3) | $masker; // M = 00
    $rest = $data;
    for ($i = 0; $i < 10; $i++) $rest = ($rest << 1) ^ (($rest >> 9) * 0x537);
    return (($data << 10) | $rest) ^ 0x5412;
}

/** Versie-informatie (18 bits), alleen voor versie 7 en hoger. */
function qrVersieBits(int $versie): int {
    $rest = $versie;
    for ($i = 0; $i < 12; $i++) $rest = ($rest << 1) ^ (($rest >> 11) * 0x1F25);
    return ($versie << 12) | $rest;
}

/** Codewoorden (data + foutcorrectie, verweven) voor $tekst; [versie, codewoorden]. */
function qrCodewoorden(string $tekst): array {
    $n = strlen($tekst);
    foreach (QR_VERSIES_M as $versie => [$totaal, $ec, $groepen]) {
        $dataCap = 0;
        foreach ($groepen as [$blokken, $per]) $dataCap += $blokken * $per;
        $tellerBits = $versie <= 9 ? 8 : 16;
        if (4 + $tellerBits + 8 * $n <= $dataCap * 8) break;
        if ($versie === 10) throw new InvalidArgumentException('Tekst te lang voor een QR-code (max. versie 10).');
    }
    // Bitstroom: modus 0100 (byte), lengte, de bytes, afsluiter, opvulling.
    $bits = '0100' . str_pad(decbin($n), $tellerBits, '0', STR_PAD_LEFT);
    for ($i = 0; $i < $n; $i++) $bits .= str_pad(decbin(ord($tekst[$i])), 8, '0', STR_PAD_LEFT);
    $bits .= str_repeat('0', min(4, $dataCap * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $data = array_map('bindec', str_split($bits, 8));
    for ($pad = 0xEC; count($data) < $dataCap; $pad ^= 0xEC ^ 0x11) $data[] = $pad;

    $blokken = [];
    $pos = 0;
    foreach ($groepen as [$aantal, $per]) {
        for ($b = 0; $b < $aantal; $b++) {
            $d = array_slice($data, $pos, $per);
            $pos += $per;
            $blokken[] = [$d, qrReedSolomon($d, $ec)];
        }
    }
    $uit = [];
    $maxData = max(array_map(fn($b) => count($b[0]), $blokken));
    for ($i = 0; $i < $maxData; $i++) foreach ($blokken as [$d]) if (isset($d[$i])) $uit[] = $d[$i];
    for ($i = 0; $i < $ec; $i++) foreach ($blokken as [, $e]) $uit[] = $e[$i];
    return [$versie, $uit];
}

/** De QR-matrix (true = zwart) voor $tekst, met het beste masker. */
function qrMatrix(string $tekst, ?int $vastMasker = null): array {
    [$versie, $codewoorden] = qrCodewoorden($tekst);
    $grootte = $versie * 4 + 17;
    $m = array_fill(0, $grootte, array_fill(0, $grootte, false));
    $functie = $m;
    $zet = function (int $x, int $y, bool $zwart) use (&$m, &$functie): void { $m[$y][$x] = $zwart; $functie[$y][$x] = true; };

    // Tijdlijnen, zoekpatronen, uitlijnpatronen, (tijdelijk) formaat, versie.
    for ($i = 0; $i < $grootte; $i++) { $zet(6, $i, $i % 2 === 0); $zet($i, 6, $i % 2 === 0); }
    foreach ([[3, 3], [$grootte - 4, 3], [3, $grootte - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $x = $cx + $dx; $y = $cy + $dy;
            if ($x < 0 || $y < 0 || $x >= $grootte || $y >= $grootte) continue;
            $afstand = max(abs($dx), abs($dy));
            $zet($x, $y, $afstand !== 2 && $afstand !== 4);
        }
    }
    $pos = QR_UITLIJNING[$versie];
    $laatste = count($pos) - 1;
    foreach ($pos as $i => $px) foreach ($pos as $j => $py) {
        if (($i === 0 && $j === 0) || ($i === 0 && $j === $laatste) || ($i === $laatste && $j === 0)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $zet($px + $dx, $py + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    $tekenFormaat = function (int $masker) use ($zet, $grootte): void {
        $b = qrFormaatBits($masker);
        $bit = fn(int $i) => (($b >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $zet(8, $i, $bit($i));
        $zet(8, 7, $bit(6)); $zet(8, 8, $bit(7)); $zet(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $zet(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $zet($grootte - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $zet(8, $grootte - 15 + $i, $bit($i));
        $zet(8, $grootte - 8, true); // altijd zwart
    };
    $tekenFormaat(0);
    if ($versie >= 7) {
        $vb = qrVersieBits($versie);
        for ($i = 0; $i < 18; $i++) {
            $zwart = (($vb >> $i) & 1) === 1;
            $a = $grootte - 11 + $i % 3; $b = intdiv($i, 3);
            $zet($a, $b, $zwart); $zet($b, $a, $zwart);
        }
    }

    // Data in de zigzag, van rechtsonder naar boven.
    $i = 0; $totaalBits = count($codewoorden) * 8;
    for ($rechts = $grootte - 1; $rechts >= 1; $rechts -= 2) {
        if ($rechts === 6) $rechts = 5;
        for ($v = 0; $v < $grootte; $v++) for ($j = 0; $j < 2; $j++) {
            $x = $rechts - $j;
            $omhoog = (($rechts + 1) & 2) === 0;
            $y = $omhoog ? $grootte - 1 - $v : $v;
            if (!$functie[$y][$x] && $i < $totaalBits) {
                $m[$y][$x] = (($codewoorden[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                $i++;
            }
        }
    }

    $maskeer = function (array $basis, int $masker) use ($functie, $grootte): array {
        for ($y = 0; $y < $grootte; $y++) for ($x = 0; $x < $grootte; $x++) {
            if ($functie[$y][$x]) continue;
            $omkeren = match ($masker) {
                0 => ($x + $y) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, 5 => $x * $y % 2 + $x * $y % 3 === 0,
                6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0, 7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
            };
            if ($omkeren) $basis[$y][$x] = !$basis[$y][$x];
        }
        return $basis;
    };
    $beste = null; $besteStraf = PHP_INT_MAX; $besteMasker = 0;
    foreach ($vastMasker === null ? range(0, 7) : [$vastMasker] as $masker) {
        $tekenFormaat($masker);
        $kandidaat = $maskeer($m, $masker);
        // De formaatbits van dit masker staan al in $m (functiemodules, niet gemaskeerd).
        $straf = qrStraf($kandidaat);
        if ($straf < $besteStraf) { $besteStraf = $straf; $beste = $kandidaat; $besteMasker = $masker; }
    }
    return $beste;
}

/** Strafpunten (regels 1, 2 en 4 van de standaard) om het masker te kiezen. */
function qrStraf(array $m): int {
    $n = count($m); $straf = 0; $zwart = 0;
    for ($y = 0; $y < $n; $y++) {
        foreach ([fn($i) => $m[$y][$i], fn($i) => $m[$i][$y]] as $lees) {
            $loop = 1;
            for ($i = 1; $i < $n; $i++) {
                if ($lees($i) === $lees($i - 1)) { $loop++; if ($loop === 5) $straf += 3; elseif ($loop > 5) $straf++; }
                else $loop = 1;
            }
        }
        for ($x = 0; $x < $n; $x++) {
            if ($m[$y][$x]) $zwart++;
            if ($x < $n - 1 && $y < $n - 1 && $m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) $straf += 3;
        }
    }
    $straf += intdiv(abs($zwart * 20 - $n * $n * 10), $n * $n) * 10;
    return $straf;
}

/** SVG van de QR-code, met een witte rand van 4 modules. */
function qrSvg(string $tekst, int $pixelsPerModule = 5): string {
    $m = qrMatrix($tekst);
    $n = count($m); $rand = 4; $totaal = $n + 2 * $rand;
    $pad = '';
    for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) if ($m[$y][$x]) $pad .= 'M' . ($x + $rand) . ' ' . ($y + $rand) . 'h1v1h-1z';
    $px = $totaal * $pixelsPerModule;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totaal . ' ' . $totaal . '" width="' . $px . '" height="' . $px
        . '" shape-rendering="crispEdges" role="img" aria-label="QR-code"><rect width="100%" height="100%" fill="#fff"/><path d="' . $pad . '" fill="#000"/></svg>';
}
