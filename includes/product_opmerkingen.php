<?php
/**
 * Opmerkingen bij een product (v1.1.11). Een laborant ziet iets dat anders
 * moet ("min/max mag naar 4", "naam klopt niet", "ligt in een andere kast")
 * en plaatst een opmerking op de productpagina. Open opmerkingen komen als
 * taak op het tabblad Taken (Coördinatie) (scherm 'taken-al', via een groep toe te
 * kennen, bijv. aan de coördinatie). Afhandelen = met een korte
 * reactie op afgehandeld zetten; de opmerking blijft met reactie zichtbaar
 * op de productpagina. Tabel: product_opmerkingen (migratie 067).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ean.php';
require_once __DIR__ . '/audit.php';

const PRODUCT_OPMERKING_SOORTEN = ['minmax', 'naam', 'kast', 'overig'];

function productOpmerkingNaarArray(array $r): array {
    return [
        'id' => (int) $r['id'], 'ean' => $r['ean'], 'soort' => $r['soort'], 'tekst' => $r['tekst'],
        'op' => $r['aangemaakt_op'], 'door' => $r['aangemaakt_door'], 'status' => $r['status'],
        'reactie' => $r['reactie'], 'afgehandeldOp' => $r['afgehandeld_op'], 'afgehandeldDoor' => $r['afgehandeld_door'],
        'productnaam' => $r['productnaam'] ?? null,
    ];
}

function plaatsProductOpmerking(string $ean, string $soort, string $tekst, string $door): array {
    $ean = normalizeEAN($ean);
    $tekst = trim($tekst);
    if ($tekst === '') return ['success' => false, 'error' => 'Schrijf eerst je opmerking.'];
    if (mb_strlen($tekst) > 2000) return ['success' => false, 'error' => 'De opmerking is te lang (maximaal 2000 tekens).'];
    if (!in_array($soort, PRODUCT_OPMERKING_SOORTEN, true)) $soort = 'overig';
    $st = db()->prepare('SELECT productnaam FROM artikelen WHERE ean = ?');
    $st->execute([$ean]);
    if ($st->fetchColumn() === false) return ['success' => false, 'error' => 'Product niet gevonden'];
    db()->prepare('INSERT INTO product_opmerkingen (ean, soort, tekst, aangemaakt_op, aangemaakt_door) VALUES (?, ?, ?, NOW(), ?)')
        ->execute([$ean, $soort, $tekst, $door]);
    $id = (int) db()->lastInsertId();
    logAudit($door, 'product_opmerking', 'artikel', $ean, "#$id ($soort)");
    return ['success' => true, 'id' => $id];
}

/** Alle opmerkingen van een product: open eerst, dan afgehandeld (nieuwste eerst). */
function productOpmerkingenVoorProduct(string $ean): array {
    $st = db()->prepare("SELECT * FROM product_opmerkingen WHERE ean = ? ORDER BY status = 'afgehandeld', aangemaakt_op DESC LIMIT 50");
    $st->execute([normalizeEAN($ean)]);
    return array_map('productOpmerkingNaarArray', $st->fetchAll());
}

/** Voor Taken (Coördinatie): open opmerkingen (oudste eerst) en de laatst afgehandelde. */
function productOpmerkingenTaken(): array {
    $sql = 'SELECT o.*, a.productnaam FROM product_opmerkingen o LEFT JOIN artikelen a ON a.ean = o.ean WHERE o.status = ?';
    $open = db()->prepare($sql . ' ORDER BY o.aangemaakt_op ASC');
    $open->execute(['open']);
    $klaar = db()->prepare($sql . ' ORDER BY o.afgehandeld_op DESC LIMIT 20');
    $klaar->execute(['afgehandeld']);
    $open = array_map('productOpmerkingNaarArray', $open->fetchAll());
    return ['open' => $open, 'afgehandeld' => array_map('productOpmerkingNaarArray', $klaar->fetchAll()), 'totaal' => count($open)];
}

function handelProductOpmerkingAf(int $id, string $reactie, string $door): array {
    $reactie = trim($reactie);
    if (mb_strlen($reactie) > 2000) return ['success' => false, 'error' => 'De reactie is te lang (maximaal 2000 tekens).'];
    $st = db()->prepare("UPDATE product_opmerkingen SET status = 'afgehandeld', reactie = ?, afgehandeld_op = NOW(), afgehandeld_door = ? WHERE id = ? AND status = 'open'");
    $st->execute([$reactie !== '' ? $reactie : null, $door, $id]);
    if (!$st->rowCount()) return ['success' => false, 'error' => 'Deze opmerking is al afgehandeld of bestaat niet meer.'];
    logAudit($door, 'product_opmerking_afgehandeld', 'product_opmerking', (string) $id, $reactie !== '' ? mb_substr($reactie, 0, 200) : null);
    return ['success' => true];
}

/** Eigen opmerking weghalen, zolang hij nog open is (verkeerd product, dubbel geplaatst). */
function verwijderProductOpmerking(int $id, string $door): array {
    $st = db()->prepare("DELETE FROM product_opmerkingen WHERE id = ? AND status = 'open' AND aangemaakt_door = ?");
    $st->execute([$id, $door]);
    if (!$st->rowCount()) return ['success' => false, 'error' => 'Alleen je eigen, nog open opmerking kun je weghalen.'];
    logAudit($door, 'product_opmerking_verwijderd', 'product_opmerking', (string) $id, null);
    return ['success' => true];
}
