<?php
/**
 * Start de dagelijkse automatische back-up als die er vandaag nog niet is
 * (includes/backup.php::dagelijkseBackupIndienNodig()). Wordt door de app
 * op de achtergrond aangeroepen na het laden (zie startDagelijkseBackup()
 * in assets/js/app.js) -- zo is er geen cron nodig en wacht niemand.
 * Elke ingelogde gebruiker mag dit aanroepen: het maakt alleen de
 * ontbrekende back-up van vandaag en geeft niets terug.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/backup.php';

$user = apiRequireLogin();
if (($user['rol'] ?? '') === ROL_GAST) jsonResponse(['ok' => false]);
// Verbinding met de browser niet laten wachten waar dat kan.
ignore_user_abort(true);
dagelijkseBackupIndienNodig();
jsonResponse(['ok' => true]);
