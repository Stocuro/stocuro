<?php
/**
 * Verzamelpagina per merk/productlijn (v1.1.9): GET ?merk=<naam>.
 * Zie includes/productlijn.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/productlijn.php';

$user = apiRequireLogin();
apiRequireScherm('product-search');
// Patiëntnummer alleen verbergen voor gasten (v1.1.10).
apiTry(fn() => getProductlijnDetail((string) ($_GET['merk'] ?? ''), ($user['rol'] ?? '') === ROL_GAST));
