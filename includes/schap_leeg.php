<?php
/**
 * "Schap leeg" bij Bijvullen (v1.1.10). Is een product dat bijgevuld moet
 * worden niet beschikbaar in het magazijn (de bronlocatie), dan meldt de
 * laborant dat in de paklijst. Het product verdwijnt dan voor die dag uit de
 * paklijst en komt de volgende dag terug, met hoe lang het al niet
 * beschikbaar is.
 *
 * Opslag: tabel schap_leeg (migratie 063), één rij per periode:
 *   - eerste melding opent een periode (begin_op);
 *   - volgende meldingen verlengen hem (laatst_gemeld_op, aantal_meldingen);
 *   - de periode sluit vanzelf (beschikbaar_op) zodra het product weer uit
 *     die locatie wordt bijgevuld of er wordt ontvangen, zie
 *     sluitSchapLeeg(), aangeroepen vanuit insertTransactieRegel().
 * "Dagen niet beschikbaar" telt de begindag mee: gemeld vandaag = dag 1.
 *
 * Elke melding staat ook apart in schap_leeg_meldingen (migratie 064), met
 * naam en tijd: de productpagina toont wie het wanneer meldde. Op het gedeelde
 * scanaccount is melden zonder pas mogelijk; de melding staat dan eerst op
 * het account en krijgt bij het opslaan van de bijvullijst de naam van de
 * pashouder (schapLeegNaamToekennen(), aangeroepen vanuit api/verplaatsing.php).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/audit.php';

function schapLeegDagen(string $beginOp, ?string $eindOp = null): int {
    $begin = new DateTime(substr($beginOp, 0, 10));
    $eind = new DateTime(substr($eindOp ?? date('Y-m-d'), 0, 10));
    return max(1, (int) $begin->diff($eind)->format('%a') + 1);
}

function schapLeegOpen(string $ean, string $vanLocatie): ?array {
    $st = db()->prepare('SELECT * FROM schap_leeg WHERE ean = :e AND van_locatie = :l AND beschikbaar_op IS NULL ORDER BY id DESC LIMIT 1');
    $st->execute([':e' => $ean, ':l' => $vanLocatie]);
    return $st->fetch() ?: null;
}

function meldSchapLeeg(string $ean, string $vanLocatie, string $door): array {
    $ean = normalizeEAN($ean);
    $vanLocatie = trim($vanLocatie);
    if ($vanLocatie === '') return ['success' => false, 'error' => 'Geen locatie opgegeven'];
    $st = db()->prepare('SELECT productnaam FROM artikelen WHERE ean = :e');
    $st->execute([':e' => $ean]);
    $naam = $st->fetchColumn();
    if ($naam === false) return ['success' => false, 'error' => 'Product niet gevonden'];
    $open = schapLeegOpen($ean, $vanLocatie);
    if ($open) {
        if (substr($open['laatst_gemeld_op'], 0, 10) === date('Y-m-d')) return ['success' => true, 'al' => true]; // vandaag al gemeld
        db()->prepare('UPDATE schap_leeg SET vorige_gemeld_op = laatst_gemeld_op, laatst_gemeld_op = NOW(), aantal_meldingen = aantal_meldingen + 1, laatst_gemeld_door = :d WHERE id = :id')
            ->execute([':d' => $door, ':id' => $open['id']]);
        $periodeId = (int) $open['id'];
    } else {
        db()->prepare('INSERT INTO schap_leeg (ean, van_locatie, begin_op, laatst_gemeld_op, gemeld_door, laatst_gemeld_door) VALUES (:e, :l, NOW(), NOW(), :d, :d2)')
            ->execute([':e' => $ean, ':l' => $vanLocatie, ':d' => $door, ':d2' => $door]);
        $periodeId = (int) db()->lastInsertId();
    }
    db()->prepare('INSERT INTO schap_leeg_meldingen (schap_leeg_id, gemeld_op, gemeld_door) VALUES (:p, NOW(), :d)')
        ->execute([':p' => $periodeId, ':d' => $door]);
    $nu = schapLeegOpen($ean, $vanLocatie);
    $dagen = schapLeegDagen($nu['begin_op']);
    logAudit($door, 'schap_leeg_gemeld', 'artikel', $ean, "$naam niet beschikbaar in $vanLocatie (dag $dagen)");
    return ['success' => true, 'dagen' => $dagen];
}

/** Melding van vandaag terugdraaien (vergissing). */
function schapLeegOngedaan(string $ean, string $vanLocatie, string $door): array {
    $ean = normalizeEAN($ean);
    $open = schapLeegOpen($ean, trim($vanLocatie));
    if (!$open || substr($open['laatst_gemeld_op'], 0, 10) !== date('Y-m-d')) return ['success' => false, 'error' => 'Er is vandaag geen melding om terug te draaien.'];
    // De melding van vandaag zelf weg (de laatste van deze periode).
    db()->prepare('DELETE FROM schap_leeg_meldingen WHERE schap_leeg_id = :p AND DATE(gemeld_op) = CURDATE() ORDER BY id DESC LIMIT 1')
        ->execute([':p' => $open['id']]);
    if ((int) $open['aantal_meldingen'] <= 1) {
        db()->prepare('DELETE FROM schap_leeg WHERE id = :id')->execute([':id' => $open['id']]);
    } else {
        db()->prepare('UPDATE schap_leeg SET laatst_gemeld_op = COALESCE(vorige_gemeld_op, begin_op), vorige_gemeld_op = NULL, aantal_meldingen = aantal_meldingen - 1 WHERE id = :id')
            ->execute([':id' => $open['id']]);
    }
    logAudit($door, 'schap_leeg_ongedaan', 'artikel', $ean, "melding van vandaag teruggedraaid ($vanLocatie)");
    return ['success' => true];
}

/**
 * Scanaccount: de "Schap leeg"-meldingen die in deze bijvulronde op het account
 * zijn gedaan, op naam zetten van wie de lijst opslaat (pas of naam).
 * Alleen meldingen van het afgelopen uur die nog op het account staan (zo krijgt
 * een collega die later een andere ronde opslaat er niet jouw melding bij).
 */
function schapLeegNaamToekennen(array $eans, string $vanLocatie, string $naam, string $accountNaam): int {
    if ($naam === '' || $naam === $accountNaam || !$eans) return 0;
    $n = 0;
    foreach (array_unique($eans) as $ruw) {
        try { $ean = normalizeEAN((string) $ruw); } catch (Throwable $e) { continue; }
        $st = db()->prepare("UPDATE schap_leeg_meldingen m JOIN schap_leeg s ON s.id = m.schap_leeg_id
                             SET m.gemeld_door = :n
                             WHERE s.ean = :e AND s.van_locatie = :l AND m.gemeld_door = :a AND m.gemeld_op >= NOW() - INTERVAL 1 HOUR");
        $st->execute([':n' => $naam, ':e' => $ean, ':l' => $vanLocatie, ':a' => $accountNaam]);
        $n += $st->rowCount();
        db()->prepare("UPDATE schap_leeg SET laatst_gemeld_door = IF(laatst_gemeld_door = :a1 AND DATE(laatst_gemeld_op) = CURDATE(), :n1, laatst_gemeld_door),
                                             gemeld_door = IF(gemeld_door = :a2 AND DATE(begin_op) = CURDATE(), :n2, gemeld_door)
                       WHERE ean = :e AND van_locatie = :l")
            ->execute([':a1' => $accountNaam, ':n1' => $naam, ':a2' => $accountNaam, ':n2' => $naam, ':e' => $ean, ':l' => $vanLocatie]);
    }
    if ($n) logAudit($naam, 'schap_leeg_op_naam', 'bijvullen', $vanLocatie, "$n melding(en) 'schap leeg' van het scanaccount op naam gezet");
    return $n;
}

/** Periode sluiten: het product is weer uit deze locatie gehaald of daar ontvangen. */
function sluitSchapLeeg(string $ean, string $locatie): void {
    db()->prepare('UPDATE schap_leeg SET beschikbaar_op = NOW() WHERE ean = :e AND van_locatie = :l AND beschikbaar_op IS NULL')
        ->execute([':e' => $ean, ':l' => $locatie]);
}

/** Open meldingen voor Bijvullen: ean => {vanLocatie, begin, dagen, vandaag, meldingen}. */
function schapLeegOverzicht(): array {
    $uit = [];
    foreach (db()->query('SELECT * FROM schap_leeg WHERE beschikbaar_op IS NULL ORDER BY id') as $r) {
        $uit[$r['ean'] . '|' . $r['van_locatie']] = [
            'ean' => $r['ean'], 'vanLocatie' => $r['van_locatie'], 'begin' => $r['begin_op'],
            'dagen' => schapLeegDagen($r['begin_op']), 'vandaag' => substr($r['laatst_gemeld_op'], 0, 10) === date('Y-m-d'),
            'meldingen' => (int) $r['aantal_meldingen'],
        ];
    }
    return $uit;
}

/** Voor de productpagina: huidige status, geschiedenis en totalen over 12 maanden. */
function schapLeegVoorProduct(string $ean): array {
    $st = db()->prepare('SELECT * FROM schap_leeg WHERE ean = :e ORDER BY begin_op DESC LIMIT 50');
    $st->execute([':e' => $ean]);
    $rijen = $st->fetchAll();
    // Wie meldde het wanneer (per periode). Meldingen die nog op het
    // scanaccount staan, krijgen een vlag (geen persoon bekend).
    $meldingen = [];
    if ($rijen) {
        $ids = implode(',', array_map(fn($r) => (int) $r['id'], $rijen));
        foreach (db()->query("SELECT m.schap_leeg_id, m.gemeld_op, m.gemeld_door, COALESCE(u.is_scanaccount, 0) AS account
                              FROM schap_leeg_meldingen m LEFT JOIN users u ON u.naam = m.gemeld_door
                              WHERE m.schap_leeg_id IN ($ids) ORDER BY m.gemeld_op") as $m) {
            $meldingen[(int) $m['schap_leeg_id']][] = ['op' => $m['gemeld_op'], 'door' => $m['gemeld_door'], 'account' => (bool) $m['account']];
        }
    }
    $perioden = [];
    $grens = date('Y-m-d', strtotime('-12 months'));
    $keer12 = 0; $dagen12 = 0;
    foreach ($rijen as $r) {
        $dagen = schapLeegDagen($r['begin_op'], $r['beschikbaar_op']);
        $perioden[] = ['vanLocatie' => $r['van_locatie'], 'begin' => $r['begin_op'], 'eind' => $r['beschikbaar_op'],
            'dagen' => $dagen, 'meldingen' => (int) $r['aantal_meldingen'], 'open' => $r['beschikbaar_op'] === null,
            'gemeldDoor' => $r['gemeld_door'], 'laatstGemeldDoor' => $r['laatst_gemeld_door'],
            'wie' => $meldingen[(int) $r['id']] ?? []];
        if (substr($r['begin_op'], 0, 10) >= $grens) { $keer12++; $dagen12 += $dagen; }
    }
    return ['perioden' => $perioden, 'keer12m' => $keer12, 'dagen12m' => $dagen12,
        'open' => array_values(array_filter($perioden, fn($p) => $p['open']))];
}
