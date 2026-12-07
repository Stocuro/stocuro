<?php
/**
 * Verzamelpagina per merk/productlijn (v1.1.9): GET ?merk=<naam>.
 * Zie includes/productlijn.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/productlijn.php';

apiRequireLogin();
apiRequireScherm('product-search');
apiTry(fn() => getProductlijnDetail((string) ($_GET['merk'] ?? '')));
