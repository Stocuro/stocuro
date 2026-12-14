<?php
/**
 * Test (v1.1.30): het gedeelde scanaccount uitschakelen. Uitgeschakeld kan
 * er niemand mee inloggen (met een duidelijke melding als het wachtwoord
 * klopt), en een open sessie is meteen uitgelogd. Werkt met een eigen
 * testaccount dat na afloop altijd wordt verwijderd (geen transactie: het
 * inloggen maakt zo nodig de tabel login_pogingen aan, en die CREATE TABLE
 * zou een transactie stil afsluiten). Het echte scanaccount blijft onaangeroerd.
 * Draaien: php tests/scanaccount_uit_test.php
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$fout = 0;
function check(string $wat, bool $ok) { global $fout; echo ($ok ? '  ok   ' : '  FOUT ') . $wat . "\n"; if (!$ok) $fout++; }
$pdo = db();
$email = 'scanaccount-test-' . bin2hex(random_bytes(4));
$wachtwoord = bin2hex(random_bytes(12));
session_start(); // vóór we $_SESSION vullen, anders maakt session_start() hem later leeg
$_SESSION = [];
$id = 0;
try {
    $pdo->prepare("INSERT INTO users (naam, email, wachtwoord_hash, rol, is_beheerder, is_scanaccount, actief) VALUES ('TEST scanplek', ?, ?, 'laborant', 0, 1, 0)")
        ->execute([$email, password_hash($wachtwoord, PASSWORD_DEFAULT)]);
    $id = (int) $pdo->lastInsertId();

    $r = attemptLogin($email, $wachtwoord);
    check('uitgeschakeld scanaccount: inloggen geweigerd met duidelijke melding', empty($r['success']) && str_contains((string) $r['error'], 'uitgeschakeld'));
    $r = attemptLogin($email, 'fout-wachtwoord');
    check('fout wachtwoord: gewone melding, verraadt niets', empty($r['success']) && $r['error'] === 'Onjuiste inloggegevens');
    check('niet ingelogd', empty($_SESSION['user']));

    // Een sessie die nog openstaat terwijl het account wordt uitgeschakeld.
    $_SESSION['user'] = ['id' => $id, 'naam' => 'TEST scanplek', 'rol' => 'laborant', 'is_beheerder' => false, 'is_scanaccount' => true];
    $_SESSION['licentie_check_op'] = time();
    check('open sessie van een uitgeschakeld account: meteen uitgelogd', currentUser() === null && !isset($_SESSION['user']));
} finally {
    $pdo->prepare('DELETE FROM users WHERE email = ? AND naam = ?')->execute([$email, 'TEST scanplek']);
    $pdo->prepare('DELETE FROM login_pogingen WHERE account = ?')->execute([$email]);
}
check('opgeruimd: testaccount weg', (int) $pdo->query('SELECT COUNT(*) FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn() === 0);

echo $fout ? "\n$fout FOUT(EN)\n" : "\nAlles goed\n";
exit($fout ? 1 : 0);
