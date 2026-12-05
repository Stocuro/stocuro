<?php
/**
 * Rapportage (v1.0.77): alle onderdelen in één aanroep, zie
 * includes/rapportage.php. Zelfde scherm-recht als de oude Rapportage
 * (management-cockpit).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/rapportage.php';

apiRequireLogin();
apiRequireScherm('management-cockpit');
apiTry(fn() => getRapportage());
