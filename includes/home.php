<?php
/**
 * Startscherm (v1.0.81): de vier kerncijfers voor vandaag in één lichte
 * aanroep (api/home_kpis.php), zonder de zware voorraadtabel (met foto's)
 * te laden. Zelfde definities als de schermen waar de tegels naartoe
 * linken:
 *   bijvullen  kamerposities onder hun niveau die uit het magazijn
 *              bijgevuld kunnen worden (zelfde regel als Bijvullen:
 *              Handmatig/Eenmalig alleen als het magazijn het heeft);
 *   bestellen  aantal producten op "Te bestellen" (getBestellersData());
 *   vervalt    loten op voorraad die over de datum zijn of binnen 30 dagen
 *              vervallen (voorraadLot()).
 */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/locaties.php';
require_once __DIR__ . '/voorraad.php';

function getHomeKpis(): array {
    $artikelen = artikelenMap();
    $status = voorraadStatus();
    $bergingHuidig = [];
    foreach ($status as $r) {
        if (locatieSlotVoorNaam((string) $r['locatie']) === 'berging') $bergingHuidig[(string) $r['ean']] = (int) $r['huidig'];
    }
    $bijvullen = 0;
    foreach ($status as $r) {
        $ean = (string) $r['ean'];
        $a = $artikelen[$ean] ?? null;
        if ($a === null || ($a['status'] ?? 'Actief') !== 'Actief') continue;
        $isBerging = locatieSlotVoorNaam((string) $r['locatie']) === 'berging';
        if ($isBerging || !locatieHeeftGat((int) $r['huidig'], (int) $r['min'], (int) $r['max'], false)) continue;
        $auto = str_contains((string) $a['besteltype'], 'Automatisch');
        if ($auto || ($bergingHuidig[$ean] ?? 0) > 0) $bijvullen++;
    }
    $vervaltLoten = 0; $verlopenLoten = 0;
    foreach (voorraadLot() as $l) {
        if ((int) $l['huidig'] <= 0 || $l['daysLeft'] === null || $l['daysLeft'] === '') continue;
        if ((int) $l['daysLeft'] <= 30) $vervaltLoten++;
        if ((int) $l['daysLeft'] < 0) $verlopenLoten++;
    }
    return [
        'bijvullen' => $bijvullen,
        'bestellen' => count(getBestellersData()),
        'vervalt' => $vervaltLoten,
        'verlopen' => $verlopenLoten,
    ];
}
