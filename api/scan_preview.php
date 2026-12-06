<?php
/**
 * Live scanlijst (v1.0.80): herkent de regels van een scanblok zonder iets
 * te boeken, voor de scanformulieren (Verbruik, Ontvangst, Verplaatsing/
 * Retour, Vervallen afboeken). Per regel, in volgorde: product (naam,
 * aantal per scan bij een doosbarcode, lot, vervaldatum, dagen tot verval,
 * voorraad op de gekozen locatie), onbekende barcode of personeelspas.
 * Zelfde herkenning als bij het echte boeken (splitsBekendOnbekend()).
 *
 * POST { regels: "...", locatie?: "Container" }
 * (bewust niet 'gs1_raw', zodat apiPost() geen personeelspas meestuurt en
 * dit niet als scanronde telt.)
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/transacties.php';
require_once __DIR__ . '/../includes/voorraad.php';
require_once __DIR__ . '/../includes/scan_preview.php';

apiRequireLogin();
$body = readJsonBody();
$regels = array_slice(preg_split('/\r?\n/', (string) ($body['regels'] ?? '')), 0, 500);
$locatie = (string) ($body['locatie'] ?? '');

apiTry(fn() => scanPreview($regels, $locatie));
