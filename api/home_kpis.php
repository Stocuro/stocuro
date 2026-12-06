<?php
/** Startscherm-kerncijfers (v1.0.81), zie includes/home.php. */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/home.php';
apiRequireLogin();
apiTry(fn() => getHomeKpis());
