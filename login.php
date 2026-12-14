<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if (currentUser()) {
    header('Location: app.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in — Stocuro</title>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: time() ?>">
</head>
<body>
  <div class="login-wrap">
    <div style="text-align:right;"><button type="button" id="langToggle" class="lang-toggle">NL</button></div>
    <h1>Stocuro</h1>
    <div id="loginError" class="login-error" style="display:none;"></div>
    <form id="loginForm">
      <div class="form-group">
        <label id="lblEmail">Email</label>
        <input type="text" id="email" autocomplete="username" autocapitalize="none" required>
      </div>
      <div class="form-group">
        <label id="lblPassword">Password</label>
        <input type="password" id="wachtwoord" autocomplete="current-password" required>
      </div>
      <button type="submit" id="btnSubmit" class="btn-save" style="width:100%;">Sign in</button>
    </form>
    <!-- v1.1.31: tweede stap, tweestapsverificatie (zie includes/tweestap.php) -->
    <form id="tweestapForm" style="display:none;">
      <div id="tsInstellen" style="display:none;">
        <p id="tsInstelUitleg"></p>
        <div id="tsQr" style="text-align:center;margin:12px 0;"></div>
        <p style="font-size:13px;"><span id="tsSleutelLabel"></span><br><code id="tsSleutel" style="font-size:15px;letter-spacing:1px;user-select:all;"></code></p>
      </div>
      <p id="tsCodeUitleg"></p>
      <div class="form-group">
        <label id="lblCode" for="tsCode"></label>
        <input type="text" id="tsCode" inputmode="numeric" autocomplete="one-time-code" maxlength="9" style="font-size:22px;letter-spacing:4px;text-align:center;" required>
      </div>
      <label style="display:flex;gap:8px;align-items:center;margin:8px 0 14px;font-size:14px;"><input type="checkbox" id="tsOnthoud"> <span id="lblOnthoud"></span></label>
      <button type="submit" id="btnCode" class="btn-save" style="width:100%;"></button>
      <p style="text-align:center;margin-top:10px;"><a href="#" id="tsTerug" style="font-size:13px;"></a></p>
    </form>
    <div id="tsHerstel" style="display:none;">
      <p id="tsHerstelUitleg"></p>
      <pre id="tsHerstelCodes" style="font-size:16px;line-height:1.7;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px;user-select:all;"></pre>
      <button type="button" id="btnHerstelKlaar" class="btn-save" style="width:100%;"></button>
    </div>
  </div>
  <script>
    // Kleine, op zichzelf staande vertaling voor dit losstaande inlogscherm
    // (draait vóór de SPA/app.js geladen wordt, dus geen gedeelde t()-functie
    // hier -- zie assets/js/app.js voor de vertaalinfrastructuur van
    // de rest van de applicatie).
    var LOGIN_STRINGS = {
      en: { email: 'Email or username', password: 'Password', submit: 'Sign in', failed: 'Sign in failed', noConnection: 'Could not connect to the server',
        code: 'Code from your authenticator app', codeUitleg: 'Open Microsoft Authenticator (or another authenticator app) and type the 6-digit code for Stocuro. A recovery code also works.',
        instelUitleg: 'Two-step verification is required for your account. In Microsoft Authenticator tap + → Other account, and scan this QR code.', sleutel: 'Cannot scan? Enter this key manually:',
        instelCode: 'Then type the 6-digit code the app shows.', onthoud: 'Remember this device for 30 days', bevestig: 'Confirm', terug: 'Back to sign in',
        herstelUitleg: 'Two-step verification is on. Keep these recovery codes somewhere safe (not on your phone). Each code works once, if you lose your phone.', herstelKlaar: 'I have saved them, continue' },
      nl: { email: 'E-mail of gebruikersnaam', password: 'Wachtwoord', submit: 'Inloggen', failed: 'Inloggen mislukt', noConnection: 'Kon geen verbinding maken met de server',
        code: 'Code uit je authenticator-app', codeUitleg: 'Open Microsoft Authenticator (of een andere authenticator-app) en typ de code van 6 cijfers bij Stocuro. Een herstelcode werkt ook.',
        instelUitleg: 'Tweestapsverificatie is verplicht voor jouw account. Tik in Microsoft Authenticator op + → Ander account, en scan deze QR-code.', sleutel: 'Lukt scannen niet? Voer deze sleutel handmatig in:',
        instelCode: 'Typ daarna de code van 6 cijfers die de app toont.', onthoud: 'Dit apparaat 30 dagen onthouden', bevestig: 'Bevestigen', terug: 'Terug naar inloggen',
        herstelUitleg: 'Tweestapsverificatie staat aan. Bewaar deze herstelcodes op een veilige plek (niet op je telefoon). Elke code werkt één keer, als je je telefoon kwijt bent.', herstelKlaar: 'Ik heb ze bewaard, verder' },
    };
    var lang = localStorage.getItem('stocuro_lang') || 'en';
    var tsStap = null;

    function applyLoginLang() {
      var s = LOGIN_STRINGS[lang];
      document.getElementById('lblEmail').textContent = s.email;
      document.getElementById('lblPassword').textContent = s.password;
      document.getElementById('btnSubmit').textContent = s.submit;
      document.getElementById('lblCode').textContent = s.code;
      document.getElementById('lblOnthoud').textContent = s.onthoud;
      document.getElementById('btnCode').textContent = s.bevestig;
      document.getElementById('tsTerug').textContent = s.terug;
      document.getElementById('tsSleutelLabel').textContent = s.sleutel;
      document.getElementById('tsInstelUitleg').textContent = s.instelUitleg;
      document.getElementById('tsHerstelUitleg').textContent = s.herstelUitleg;
      document.getElementById('btnHerstelKlaar').textContent = s.herstelKlaar;
      document.getElementById('tsCodeUitleg').textContent = tsStap === 'instellen' ? s.instelCode : s.codeUitleg;
      document.getElementById('langToggle').textContent = lang === 'en' ? 'NL' : 'EN';
      document.documentElement.lang = lang;
    }
    applyLoginLang();

    document.getElementById('langToggle').addEventListener('click', function () {
      lang = lang === 'en' ? 'nl' : 'en';
      localStorage.setItem('stocuro_lang', lang);
      applyLoginLang();
    });

    document.getElementById('loginForm').addEventListener('submit', function (e) {
      e.preventDefault();
      var errorEl = document.getElementById('loginError');
      errorEl.style.display = 'none';

      fetch('api/login.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          email: document.getElementById('email').value,
          wachtwoord: document.getElementById('wachtwoord').value,
        }),
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data.success) {
            window.location.href = 'app.php';
          } else if (data.tweestap) {
            toonTweestap(data);
          } else {
            errorEl.textContent = data.error || LOGIN_STRINGS[lang].failed;
            errorEl.style.display = 'block';
          }
        })
        .catch(function () {
          errorEl.textContent = LOGIN_STRINGS[lang].noConnection;
          errorEl.style.display = 'block';
        });
    });

    // v1.1.31: tweede stap van het inloggen.
    function toonTweestap(data) {
      tsStap = data.tweestap;
      document.getElementById('loginForm').style.display = 'none';
      document.getElementById('tweestapForm').style.display = 'block';
      document.getElementById('tsInstellen').style.display = tsStap === 'instellen' ? 'block' : 'none';
      if (tsStap === 'instellen') {
        document.getElementById('tsQr').innerHTML = data.qrSvg || ''; // SVG door de server gemaakt
        document.getElementById('tsSleutel').textContent = data.geheim || '';
      }
      applyLoginLang();
      document.getElementById('tsCode').value = '';
      document.getElementById('tsCode').focus();
    }
    function naarWachtwoord() {
      tsStap = null;
      document.getElementById('tweestapForm').style.display = 'none';
      document.getElementById('loginForm').style.display = 'block';
      document.getElementById('wachtwoord').value = '';
      document.getElementById('wachtwoord').focus();
    }
    document.getElementById('tsTerug').addEventListener('click', function (e) {
      e.preventDefault();
      fetch('api/tweestap.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ actie: 'annuleren' }) })
        .finally(naarWachtwoord);
    });
    document.getElementById('tweestapForm').addEventListener('submit', function (e) {
      e.preventDefault();
      var errorEl = document.getElementById('loginError');
      errorEl.style.display = 'none';
      var knop = document.getElementById('btnCode');
      knop.disabled = true;
      fetch('api/tweestap.php', {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ actie: 'code', code: document.getElementById('tsCode').value, onthouden: document.getElementById('tsOnthoud').checked }),
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          knop.disabled = false;
          if (data.success && data.herstelcodes) {
            document.getElementById('tweestapForm').style.display = 'none';
            document.getElementById('tsHerstel').style.display = 'block';
            document.getElementById('tsHerstelCodes').textContent = data.herstelcodes.join('\n');
          } else if (data.success) {
            window.location.href = 'app.php';
          } else {
            errorEl.textContent = data.error || LOGIN_STRINGS[lang].failed;
            errorEl.style.display = 'block';
            if (data.opnieuw) naarWachtwoord();
            else { document.getElementById('tsCode').value = ''; document.getElementById('tsCode').focus(); }
          }
        })
        .catch(function () {
          knop.disabled = false;
          errorEl.textContent = LOGIN_STRINGS[lang].noConnection;
          errorEl.style.display = 'block';
        });
    });
    document.getElementById('btnHerstelKlaar').addEventListener('click', function () { window.location.href = 'app.php'; });
  </script>
</body>
</html>
