<?php
/**
 * Producten samenvoegen (v1.1.10). Een onbekende barcode krijgt bij het
 * scannen meteen een eigen, tijdelijk product (maakArtikelenVoorOnbekendeRegels()
 * in includes/transacties.php). Blijkt dat hetzelfde product als een bestaand
 * product, dan voeg je het tijdelijke product ("bron") samen met het bestaande
 * ("doel"):
 *   - alle boekingen, bestellingen, controles, GS1-correcties en alternatieve
 *     codes van de bron gaan naar het doel (voorraad, loten en historie blijven
 *     dus bestaan, nu onder het doel);
 *   - de EAN van de bron wordt een alternatieve barcode van het doel, zodat een
 *     volgende scan meteen op het doel boekt;
 *   - plekken (min/max/kast) van de bron gaan mee waar het doel er nog geen
 *     heeft; waar het doel al een plek heeft, blijft die van het doel;
 *   - doos-EAN, logistieke code, artikelnummer, foto, merk en producent gaan
 *     alleen mee als het doel ze nog niet heeft;
 *   - het bronproduct wordt verwijderd en open meldingen in Onbekende
 *     producten voor die EAN worden afgerond.
 * Vooraf wordt automatisch een back-up gemaakt; alles gebeurt in één
 * transactie (alles of niets). Zie api/samenvoegen.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/artikelen.php';
require_once __DIR__ . '/transacties.php'; // isTijdelijkeEan() (v1.1.21)
require_once __DIR__ . '/voorraad.php';
require_once __DIR__ . '/plekken.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/logging.php';
require_once __DIR__ . '/backup.php';

/** Tabellen met een platte EAN die bij samenvoegen naar het doel gaan (product_plek apart). */
const SAMENVOEG_TABELLEN = [
    'transactielog' => 'boekingen',
    'orders' => 'bestellingen',
    'eenmalige_bestellingen' => 'patiëntgebonden bestellingen',
    'eenmalige_bestelling_items' => 'regels van patiëntgebonden bestellingen',
    'controle_log' => 'controles',
    'gs1_correcties' => 'GS1-correcties',
    'artikel_alternatieve_codes' => 'alternatieve barcodes',
    'product_opmerkingen' => 'opmerkingen',
];
/** Velden die alleen meegaan als het doel ze nog niet heeft. */
const SAMENVOEG_VELDEN = ['doos_ean', 'logistiek_code', 'artikelref', 'merk', 'producent', 'foto_link'];

function samenvoegArtikel(string $ean): ?array {
    $st = db()->prepare('SELECT * FROM artikelen WHERE ean = :e');
    $st->execute([':e' => normalizeEAN($ean)]);
    return $st->fetch() ?: null;
}

/** Wat er bij samenvoegen gebeurt, zonder iets te wijzigen. */
function samenvoegVoorbeeld(string $bronEan, string $doelEan): array {
    $bron = samenvoegArtikel($bronEan);
    $doel = samenvoegArtikel($doelEan);
    if (!$bron) return ['error' => 'Product niet gevonden: ' . $bronEan];
    if (!$doel) return ['error' => 'Product niet gevonden: ' . $doelEan];
    if ($bron['id'] === $doel['id']) return ['error' => 'Kies een ánder product om mee samen te voegen.'];
    $pdo = db();

    $tellingen = [];
    foreach (SAMENVOEG_TABELLEN as $tabel => $label) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM $tabel WHERE ean = :e");
        $st->execute([':e' => $bron['ean']]);
        $n = (int) $st->fetchColumn();
        if ($n) $tellingen[] = ['tabel' => $tabel, 'label' => $label, 'aantal' => $n];
    }

    // Voorraad van de bron per locatie (gaat naar het doel).
    $voorraad = [];
    foreach (voorraadStatus() as $r) {
        if ((string) $r['ean'] === (string) $bron['ean'] && (int) $r['huidig'] !== 0) {
            $voorraad[] = ['locatie' => $r['locatie'], 'huidig' => (int) $r['huidig']];
        }
    }

    // Plekken: mee of vervallen.
    $plekken = ['mee' => [], 'vervalt' => []];
    foreach (samenvoegPlekPlan($bron['ean'], $doel['ean']) as $p) {
        $plekken[$p['actie']][] = $p['omschrijving'];
    }

    // Velden.
    $velden = [];
    foreach (SAMENVOEG_VELDEN as $v) {
        $b = trim((string) ($bron[$v] ?? ''));
        if ($b === '') continue;
        $d = trim((string) ($doel[$v] ?? ''));
        $velden[] = ['veld' => $v, 'waarde' => $b, 'actie' => $d === '' ? 'mee' : ($d === $b ? 'gelijk' : 'vervalt'), 'doelWaarde' => $d];
    }
    if (!empty($bron['foto_data'])) {
        $velden[] = ['veld' => 'foto', 'waarde' => 'foto', 'actie' => empty($doel['foto_data']) ? 'mee' : 'vervalt', 'doelWaarde' => ''];
    }

    $waarschuwingen = [];
    if ((string) ($bron['categorie'] ?? '') !== '' && (string) ($doel['categorie'] ?? '') !== '' && $bron['categorie'] !== $doel['categorie']) {
        $waarschuwingen[] = "Andere categorie: '{$bron['categorie']}' tegenover '{$doel['categorie']}'. Weet je zeker dat het hetzelfde product is?";
    }
    if ((int) ($bron['eenheden_per_doos'] ?? 1) > 1 && trim((string) $bron['doos_ean']) === '') {
        $waarschuwingen[] = 'Het product dat verdwijnt heeft meer stuks per verpakking ingesteld; een alternatieve barcode telt altijd als 1 stuk.';
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM artikelen WHERE vervangend_artikel_id = :id');
    $st->execute([':id' => $bron['id']]);
    $vervangt = (int) $st->fetchColumn();

    return [
        'bron' => ['ean' => $bron['ean'], 'naam' => $bron['productnaam'], 'categorie' => $bron['categorie'], 'status' => $bron['status'] ?? ''],
        'doel' => ['ean' => $doel['ean'], 'naam' => $doel['productnaam'], 'categorie' => $doel['categorie'], 'status' => $doel['status'] ?? ''],
        'tellingen' => $tellingen, 'voorraad' => $voorraad, 'plekken' => $plekken, 'velden' => $velden,
        'vervangtVerwijzingen' => $vervangt, 'waarschuwingen' => $waarschuwingen,
        // v1.1.21: doel heeft nog een tijdelijke EAN (product op catalogusnummer):
        // dan neemt het de echte barcode van de bron over i.p.v. een alternatieve.
        'neemtBarcodeOver' => samenvoegNeemtBarcodeOver($bron, $doel),
    ];
}

function samenvoegNeemtBarcodeOver(array $bron, array $doel): bool {
    return isTijdelijkeEan((string) $doel['ean']) && !isTijdelijkeEan((string) $bron['ean']);
}

/**
 * Plan voor de plekken van de bron: 'mee' als het doel op die locatie/kast nog
 * geen plek heeft, anders 'vervalt' (de plek van het doel blijft).
 * @return list<array{id:int, actie:string, omschrijving:string, maakNietVast:bool}>
 */
function samenvoegPlekPlan(string $bronEan, string $doelEan): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT p.*, k.naam AS kast, l.naam AS locatie FROM product_plek p
                         LEFT JOIN kasten k ON k.id = p.kast_id LEFT JOIN locaties l ON l.sleutel = p.locatie_sleutel WHERE p.ean = :e');
    $st->execute([':e' => $bronEan]);
    $bronPlekken = $st->fetchAll();
    $st->execute([':e' => $doelEan]);
    $doelPlekken = $st->fetchAll();
    $plan = [];
    foreach ($bronPlekken as $p) {
        $bestaat = false;
        $doelVast = false;
        foreach ($doelPlekken as $d) {
            if ($d['locatie_sleutel'] === $p['locatie_sleutel']) {
                if ((string) $d['kast_id'] === (string) $p['kast_id']) $bestaat = true;
                if ((int) $d['is_vast'] === 1) $doelVast = true;
            }
        }
        $oms = ($p['locatie'] ?: $p['locatie_sleutel']) . ($p['kast'] ? ' › ' . $p['kast'] : '') . " (min {$p['min_aantal']}, max {$p['max_aantal']})";
        $plan[] = ['id' => (int) $p['id'], 'actie' => $bestaat ? 'vervalt' : 'mee', 'omschrijving' => $oms,
            // Het doel heeft op die locatie al een vaste plek: de meegekomen plek wordt een extra plek.
            'maakNietVast' => !$bestaat && $doelVast && (int) $p['is_vast'] === 1];
    }
    return $plan;
}

/** Voert het samenvoegen uit (met back-up vooraf, in één transactie). */
function voegArtikelSamen(string $bronEan, string $doelEan, string $gebruikerNaam): array {
    $voorbeeld = samenvoegVoorbeeld($bronEan, $doelEan);
    if (isset($voorbeeld['error'])) return ['success' => false, 'error' => $voorbeeld['error']];
    $bron = samenvoegArtikel($bronEan);
    $doel = samenvoegArtikel($doelEan);

    // Code mag nog nergens anders als code in gebruik zijn (behalve als EAN van de bron zelf).
    $pdo = db();
    $st = $pdo->prepare('SELECT ar.productnaam FROM artikel_alternatieve_codes a JOIN artikelen ar ON ar.ean = a.ean WHERE a.code = :c AND a.ean <> :b');
    $st->execute([':c' => $bron['ean'], ':b' => $bron['ean']]);
    if ($naam = $st->fetchColumn()) return ['success' => false, 'error' => "De EAN {$bron['ean']} is al een alternatieve barcode van '$naam'."];

    try {
        $backup = maakBackup('handmatig', $gebruikerNaam);
    } catch (Throwable $e) {
        return ['success' => false, 'error' => 'Back-up vooraf mislukt, er is niets veranderd: ' . $e->getMessage()];
    }

    $pdo->beginTransaction();
    try {
        // 1. Plekken.
        foreach (samenvoegPlekPlan($bron['ean'], $doel['ean']) as $p) {
            if ($p['actie'] === 'mee') {
                $pdo->prepare('UPDATE product_plek SET ean = :d' . ($p['maakNietVast'] ? ', is_vast = 0' : '') . ' WHERE id = :id')
                    ->execute([':d' => $doel['ean'], ':id' => $p['id']]);
            } else {
                $pdo->prepare('DELETE FROM product_plek WHERE id = :id')->execute([':id' => $p['id']]);
            }
        }
        // 2. Alle andere verwijzingen.
        foreach (array_keys(SAMENVOEG_TABELLEN) as $tabel) {
            $pdo->prepare("UPDATE $tabel SET ean = :d WHERE ean = :b")->execute([':d' => $doel['ean'], ':b' => $bron['ean']]);
        }
        $pdo->prepare('DELETE FROM minmax_advies_genegeerd WHERE ean = :b')->execute([':b' => $bron['ean']]);
        $pdo->prepare('UPDATE artikelen SET vervangend_artikel_id = :d WHERE vervangend_artikel_id = :b')->execute([':d' => $doel['id'], ':b' => $bron['id']]);

        // 3. Velden die het doel nog niet heeft (eerst de bron leegmaken: doos_ean is UNIQUE).
        $over = [];
        foreach (SAMENVOEG_VELDEN as $v) {
            if (trim((string) ($bron[$v] ?? '')) !== '' && trim((string) ($doel[$v] ?? '')) === '') $over[$v] = $bron[$v];
        }
        if (isset($over['doos_ean'])) $over['eenheden_per_doos'] = $bron['eenheden_per_doos'];
        if (isset($over['logistiek_code'])) $over['logistiek_eenheden'] = $bron['logistiek_eenheden'];
        if (!empty($bron['foto_data']) && empty($doel['foto_data'])) { $over['foto_data'] = $bron['foto_data']; $over['foto_mime'] = $bron['foto_mime']; }
        $pdo->prepare('UPDATE artikelen SET doos_ean = NULL, logistiek_code = NULL WHERE id = :id')->execute([':id' => $bron['id']]);
        if ($over) {
            $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($over)));
            $pdo->prepare("UPDATE artikelen SET $sets WHERE id = :id")->execute(array_merge(array_combine(array_map(fn($k) => ":$k", array_keys($over)), array_values($over)), [':id' => $doel['id']]));
        }

        // 4. Bronproduct weg, zijn EAN wordt alternatieve barcode van het doel.
        //    v1.1.21: heeft het doel nog een tijdelijke EAN, dan wordt de EAN
        //    van de bron de echte barcode van het doel (met alle verwijzingen),
        //    net als bij de eerste scan met het catalogusnummer.
        $pdo->prepare('DELETE FROM artikelen WHERE id = :id')->execute([':id' => $bron['id']]);
        if ($neemtOver = samenvoegNeemtBarcodeOver($bron, $doel)) {
            $pdo->prepare('UPDATE artikelen SET ean = :n WHERE id = :id')->execute([':n' => $bron['ean'], ':id' => $doel['id']]);
            foreach (ARTIKEL_EAN_CASCADE_TABELLEN as $tabel) {
                $pdo->prepare("UPDATE $tabel SET ean = :n WHERE ean = :o")->execute([':n' => $bron['ean'], ':o' => $doel['ean']]);
            }
            $oudeEan = $doel['ean'];
            $doel['ean'] = $bron['ean'];
        } else {
            $pdo->prepare('INSERT INTO artikel_alternatieve_codes (ean, code, toegevoegd_door) VALUES (:d, :c, :door)')
                ->execute([':d' => $doel['ean'], ':c' => $bron['ean'], ':door' => $gebruikerNaam]);
        }
        $pdo->prepare("UPDATE onbekende_scans SET status = 'verwerkt', verwerkt_op = NOW() WHERE ean = :b AND status = 'open'")->execute([':b' => $bron['ean']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        logError('SAMENVOEGEN_FOUT', $bron['ean'], $e->getMessage());
        return ['success' => false, 'error' => 'Samenvoegen mislukt, er is niets veranderd: ' . $e->getMessage()];
    }
    plekCacheLegen();

    $samenvatting = implode(', ', array_map(fn($t) => $t['aantal'] . ' ' . $t['label'], $voorbeeld['tellingen']));
    logAudit($gebruikerNaam, 'artikel_samengevoegd', 'artikel', $doel['ean'],
        "'{$bron['productnaam']}' ({$bron['ean']}) samengevoegd met '{$doel['productnaam']}': " . ($samenvatting ?: 'geen boekingen')
        . ($neemtOver ? "; tijdelijke EAN $oudeEan vervangen door de echte barcode {$bron['ean']}" : "; EAN {$bron['ean']} is nu alternatieve barcode") . "; back-up vooraf: {$backup['naam']}");

    return ['success' => true, 'doelEan' => $doel['ean'], 'doelNaam' => $doel['productnaam'], 'backup' => $backup['naam']];
}
