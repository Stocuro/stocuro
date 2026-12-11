<?php
/**
 * Test (v1.1.15): bijvullen in hele dozen -- naar beneden afronden zodat de
 * kast niet boven de max komt, maar altijd minstens 1 doos. Bestellen blijft
 * naar boven afronden (rondAfOpDoos()). Raakt de database niet.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/bijvullen_doos_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/voorraad.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }

// Katheters: min 5, max 10, doos van 5.
check('4 liggen (tekort 6) -> 1 doos = 5', rondBijvullenAfOpDoos(6, 5) === ['stuks' => 5, 'dozen' => 1]);
check('2 liggen (tekort 8) -> 1 doos = 5', rondBijvullenAfOpDoos(8, 5) === ['stuks' => 5, 'dozen' => 1]);
check('0 liggen (tekort 10) -> 2 dozen = 10', rondBijvullenAfOpDoos(10, 5) === ['stuks' => 10, 'dozen' => 2]);
check('tekort kleiner dan doos -> toch 1 doos', rondBijvullenAfOpDoos(3, 5) === ['stuks' => 5, 'dozen' => 1]);
check('zonder doosgrootte: stuks ongewijzigd', rondBijvullenAfOpDoos(6, null) === ['stuks' => 6, 'dozen' => null]);
check('doosgrootte 1 telt als geen doos', rondBijvullenAfOpDoos(6, 1) === ['stuks' => 6, 'dozen' => null]);
check('geen tekort: niets', rondBijvullenAfOpDoos(0, 5) === ['stuks' => 0, 'dozen' => null]);
check('bestellen rondt nog steeds naar boven af (6 -> 2 dozen)', rondAfOpDoos(6, 5) === ['stuks' => 10, 'dozen' => 2]);

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
