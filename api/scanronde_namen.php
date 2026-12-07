<?php
/**
 * Namen die op het gedeelde scanaccount gekozen kunnen worden als de
 * personeelspas niet bij de hand is (v1.1.9): actieve collega's met een
 * geldige licentie. Alleen lezen; zie scanrondeNamen() in
 * includes/scanaccount.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/../includes/scanaccount.php';
require_once __DIR__ . '/../includes/license.php';

$user = apiRequireLogin();
apiTry(fn() => isScanaccount(isset($user['id']) ? (int) $user['id'] : null) ? scanrondeNamen() : []);
