<?php
/**
 * Bestaande merken/productlijnen (artikelen.merk, migratie 049) als
 * suggestielijst voor het merkveld op Artikel toevoegen en het
 * bewerkscherm -- zodat hetzelfde merk overal hetzelfde gespeld wordt.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';

apiRequireLogin();
apiTry(fn() => db()->query("SELECT DISTINCT merk FROM artikelen WHERE merk IS NOT NULL AND merk <> '' ORDER BY merk")->fetchAll(PDO::FETCH_COLUMN));
