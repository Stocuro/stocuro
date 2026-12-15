<?php
/**
 * Test (v1.1.22): GS1-scheidingstekens ("|", ASCII 29, "\F") en het afkappen
 * van het lot zonder scheidingsteken. Voorbeelden uit echte scans. Raakt de
 * database niet.
 * Draaien: docker exec -u www-data stocuro-app-1 php tests/gs1_scheidingsteken_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/gs1_parser.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
function lees(string $raw): array { $p = parseGS1Raw($raw); return [$p['lot'] ?? null, gs1ExpiryToSqlDate($p['expiry'] ?? null), $p['serienummer'] ?? null]; }

$G = '09999990000446';
// Met scheidingsteken (scanner ingesteld): geen gegok.
check('"|": lot TEST123, vervaldatum, serienummer', lees("01{$G}10TEST123|1731122821SN987") === ['TEST123', '2031-12-28', 'SN987']);
check('ASCII 29: zelfde uitkomst', lees("01{$G}10TEST123\x1D1731122821SN987") === ['TEST123', '2031-12-28', 'SN987']);
check('"|" na numeriek lot, onbekend veld 91 erna wordt overgeslagen', lees("01{$G}17280430106051861|913101") === ['6051861', '2028-04-30', null]);
check('"\\F" (Amplatzer): lot 10299326', lees('0100811806010403172903311010299326\F191600148188\F13001') === ['10299326', '2029-03-31', null]);
check('scheidingsteken voorin/achteraan stoort niet', lees("|01{$G}10TEST123|17311228|") === ['TEST123', '2031-12-28', null]);
check('met scheidingstekens: laatste veld niet afgekapt, ook al lijkt het erop', lees("01{$G}17311228|1024205411250408") === ['24205411250408', '2031-12-28', null]);
check('lot achteraan zonder scheidingsteken: ongewijzigd', lees("01{$G}1731122810TEST456") === ['TEST456', '2031-12-28', null]);

// Zonder scheidingsteken: afkappen alleen bij een geldige reeks vaste velden erachter.
check('Lidocaïne: lot 18B2282 + vervaldatum + serienummer', lees('01087173713585631018B2282172805312111675778291242') === ['18B2282', '2028-05-31', '11675778291242']);
check('BeGraft: productiedatum achter het lot', lees('0104260279096708172804071024205411250408') === ['242054', '2028-04-07', null]);
check('dialysekatheter: vervaldatum achter het lot', lees('01062211391405261052151917280131301') === ['521519', '2028-01-31', null]);
check('geneesmiddel (FMD): serienummer eerst, dan lot', lees('0108714632207912211G5NG021FV17270331102415114') === ['2415114', '2027-03-31', '1G5NG021FV']);
check('Earloop: 240 blijft het afkappunt (niet de datums)', lees('0114062183029882105045837121092225QO01240CYB-90027331125092217280920') === ['5045837121092225QO01', '2028-09-20', null]);
check('Nexiva: productiedatum (11) achter het lot', lees('01003829038364201727013110402305011240201') === ['4023050', '2027-01-31', null]);

// Niet afkappen waar het een echt lot kan zijn.
check('lot met "21" erin blijft heel (39017219)', lees("01{$G}172812311039017219") === ['39017219', '2028-12-31', null]);
check('lot dat op een datum lijkt maar geen geldige staart heeft (17260908)', lees("01{$G}172812311017260908") === ['17260908', '2028-12-31', null]);
check('Abbott: numeriek lot + 91 zonder scheidingsteken blijft heel (bewijs nodig, zie lot_correcties)', lees('010871764822487417280430106051861913101') === ['6051861913101', '2028-04-30', null]);
check('ongeldige datum erachter: niet afkappen', lees("01{$G}10AB12341799999") === ['AB12341799999', null, null]);
check('productiedatum in de toekomst: niet afkappen', lees("01{$G}1724123110LOT9911" . sprintf('%02d', (int) date('y') + 2) . '0101') === ['LOT9911' . sprintf('%02d', (int) date('y') + 2) . '0101', '2024-12-31', null]);

// v1.1.23: (241) = REF-nummer van de fabrikant; Micro Stent XL: lot = eerste 8 cijfers (etiket).
$p = parseGS1Raw('0100850009797377172804021022500065002990I0029241MS30-025-120');
check('Micro Stent XL: lot 22500065 (zoals op het etiket) + REF MS30-025-120', ($p['lot'] ?? null) === '22500065' && $p['interneRef'] === 'MS30-025-120' && gs1ExpiryToSqlDate($p['expiry']) === '2028-04-02');
$p = parseGS1Raw('010085000979737717280402102250006590I241MS30-025-120');
check('Micro Stent XL, ouder etiket (zonder 0029): zelfde lot 22500065', ($p['lot'] ?? null) === '22500065' && $p['interneRef'] === 'MS30-025-120');
$p = parseGS1Raw('0100850009797377172804021022500065|90I0029|241MS30-025-120');
check('Micro Stent XL met scheidingstekens: lot 22500065', ($p['lot'] ?? null) === '22500065' && $p['interneRef'] === 'MS30-025-120');
$p = parseGS1Raw('(01)00850009797377(17)280402(10)ABC(241)MS30-025-120');
check('haakjes: (241) -> interneRef MS30-025-120, lot ABC ongemoeid', $p['interneRef'] === 'MS30-025-120' && ($p['lot'] ?? null) === 'ABC');
check('numeriek lot met "241" erin blijft heel', lees("01{$G}172812311012412345") === ['12412345', '2028-12-31', null]);
check('fabrikantregel alleen voor die fabrikant', lees("01{$G}17280402102250006500299" . '0I0029241MS30-025-120')[0] === '22500065002990I0029');
check('(240) wint van (241) als ze er allebei zijn', parseGS1Raw("01{$G}10LOT1|240REF-A|241REF-B")['interneRef'] === 'REF-A');

// Tweede product zonder Enter: niets van dat product in dit lot.
$p = parseGS1Raw('010406403514274201003829030060071731043010260507');
check('tweede product: geen vreemd lot, wel gemeld', ($p['lot'] ?? null) === null && ($p['tweedeProduct'] ?? false) === true);
$p = parseGS1Raw('011070503201199017290731101861977401008844504157571729022310H3449860');
check('tweede product na het lot: lot 18619774', ($p['lot'] ?? null) === '18619774' && $p['tweedeProduct'] === true);
check('hetzelfde GTIN twee keer is geen tweede product', (parseGS1Raw('010088445032400401008844503240041729032910H3554035')['tweedeProduct'] ?? true) === false);

// Hulpfuncties.
check('GTIN-controlecijfer', gs1GtinControleOk($G) && !gs1GtinControleOk('09999990000447'));
// v1.1.36: Duitse geneesmiddelen, serienummer -> lot -> vervaldatum -> PZN (710).
check('Midazolam: lot uit het serienummer, PZN (710) overgeslagen', lees('0104260016655984211KNKH7DKNC4528104145011727043071005918524') === ['414501', '2027-04-30', '1KNKH7DKNC4528']);
check('Ciprofloxacine: serienummer -> lot -> vervaldatum', lees('010871604902414421N106K8HC20KH2T310AAVC25005B17290930') === ['AAVC25005B', '2029-09-30', 'N106K8HC20KH2T3']);
check('PZN met scheidingsteken', lees("01{$G}21SER123456|10LOT77|17270430|71005918524") === ['LOT77', '2027-04-30', 'SER123456']);
check('serienummer met "10" zonder geldige staart blijft heel', lees("01{$G}21AB10CD10EF") === ['AB10CD10EF', null, 'AB10CD10EF']);
check('staart: datum + PZN', gs1IsGeldigeStaart('1727043071005918524'));
check('staart: datum + variabel veld', gs1IsGeldigeStaart('172805312111675778291242'));
check('staart: alleen variabel veld telt niet', !gs1IsGeldigeStaart('913101') && !gs1IsGeldigeStaart('219'));

echo $fout === 0 ? "Alles ok\n" : "$fout fout(en)\n";
exit($fout === 0 ? 0 : 1);
