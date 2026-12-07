<?php
/**
 * Voerdradengids (v1.1.9): GET. Zie includes/voerdraden.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/voerdraden.php';

apiRequireLogin();
apiRequireScherm('product-search');
apiTry(fn() => getVoerdradenGids());
