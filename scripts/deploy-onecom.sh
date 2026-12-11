#!/usr/bin/env bash
# =====================================================================
# Stocuro: testomgeving op One.com (gewone webhosting) bijwerken.
#
# Draait op de machine die de site bijwerkt (bijv. een MacBook), vanuit
# een git-clone van Stocuro. Zet exact de versie van GitHub (origin/main)
# online: alleen bestanden die in git staan (git archive), via SFTP met
# lftp. Werkt op macOS (bash 3.2, BSD-tools) en Linux.
#
# Gebruik:
#   git pull && scripts/deploy-onecom.sh           # bijwerken
#   scripts/deploy-onecom.sh --proef               # alleen tonen wat er zou gebeuren
#
# Eenmalig:
#   - lftp installeren (macOS: brew install lftp; Linux: apt install lftp)
#   - scripts/deploy-onecom.example.conf kopiëren naar
#     scripts/deploy-onecom.local.conf en invullen (staat buiten git)
#   - één keer handmatig "sftp gebruiker@host" om de hostsleutel te accepteren
#
# Nooit aangeraakt op de server: alles wat niet in git staat, zoals
# config/*.local.php, install.lock, uploads/, backups/ en een eigen
# .htaccess in de webroot (SetEnv-instellingen). Er wordt niets "gespiegeld
# weggegooid"; alleen bestanden die sinds de vorige uitrol uit git zijn
# verwijderd, worden ook op de server verwijderd.
#
# Na afloop: als beheerder inloggen en install.php openen (migraties).
# =====================================================================
set -eu

cd "$(dirname "$0")/.."
ROOT="$(pwd)"
CONF="$ROOT/scripts/deploy-onecom.local.conf"
LAATSTE="$ROOT/scripts/.deploy-onecom.laatste"

PROEF=0
for arg in "$@"; do
  case "$arg" in
    --proef|--dry-run) PROEF=1 ;;
    -h|--help) sed -n '2,28p' "$0"; exit 0 ;;
    *) echo "Onbekende optie: $arg (gebruik --proef of --help)" >&2; exit 2 ;;
  esac
done

fout() { echo "FOUT: $*" >&2; exit 1; }

command -v lftp >/dev/null 2>&1 || fout "lftp ontbreekt. macOS: brew install lftp   Linux: sudo apt install lftp"
command -v git  >/dev/null 2>&1 || fout "git ontbreekt."
[ -f "$CONF" ] || fout "$CONF ontbreekt. Kopieer scripts/deploy-onecom.example.conf en vul het in."

ONECOM_HOST=""; ONECOM_USER=""; ONECOM_PASS=""; ONECOM_MAP=""; SITE_URL=""
# shellcheck disable=SC1090
. "$CONF"
for v in ONECOM_HOST ONECOM_USER ONECOM_PASS ONECOM_MAP SITE_URL; do
  eval "w=\${$v}"
  [ -n "$w" ] || fout "$v is leeg in $CONF"
done
case "$ONECOM_MAP" in
  ""|"/"|"."|"~") fout "ONECOM_MAP moet de map van de testomgeving zijn, niet de hoofdmap." ;;
esac

# --- git: exact gelijk aan GitHub ---------------------------------------
[ "$(git rev-parse --abbrev-ref HEAD)" = "main" ] || fout "Niet op branch main (git checkout main)."
git diff --quiet && git diff --cached --quiet || fout "Er zijn lokale wijzigingen. Deze machine werkt de site alleen bij, bouwt niet: git stash of git checkout ."
echo "GitHub bijwerken..."
git fetch -q origin main
LOKAAL="$(git rev-parse HEAD)"; GITHUB="$(git rev-parse origin/main)"
[ "$LOKAAL" = "$GITHUB" ] || fout "Deze clone loopt niet gelijk met GitHub. Eerst: git pull"

VERSIE="$(sed -n "s/.*APP_VERSION = '\([^']*\)'.*/\1/p" config/constants.php | head -n 1)"
[ -n "$VERSIE" ] || fout "Versienummer niet gevonden in config/constants.php"
KORT="$(git rev-parse --short HEAD)"

# --- verwijderde bestanden sinds de vorige uitrol ------------------------
WEG=""
if [ -f "$LAATSTE" ]; then
  VORIGE="$(cat "$LAATSTE")"
  if git cat-file -e "$VORIGE^{commit}" 2>/dev/null; then
    WEG="$(git diff --name-only --diff-filter=D "$VORIGE" HEAD)"
  fi
fi

# --- schone export van precies wat in git staat --------------------------
TMP="$(mktemp -d "${TMPDIR:-/tmp}/stocuro-deploy.XXXXXX")"
trap 'rm -rf "$TMP"' EXIT
git archive HEAD | tar -x -C "$TMP"
# Alleen nodig voor ontwikkeling, niet op de webserver.
rm -rf "$TMP/tests" "$TMP/.github" "$TMP/Dockerfile" "$TMP/docker-compose.yml" "$TMP/.dockerignore"

echo
echo "Stocuro $VERSIE ($KORT)  ->  $ONECOM_USER@$ONECOM_HOST:$ONECOM_MAP"
[ "$PROEF" = 1 ] && echo "PROEF: er wordt niets geüpload of verwijderd."
if [ -n "$WEG" ]; then
  echo "Te verwijderen (uit git gehaald sinds de vorige uitrol):"
  echo "$WEG" | sed 's/^/  - /'
fi
echo

# --- lftp-opdrachten -----------------------------------------------------
LFTP_SCRIPT="$TMP.lftp"
trap 'rm -rf "$TMP" "$LFTP_SCRIPT"' EXIT
{
  echo "set cmd:fail-exit yes"
  echo "set net:max-retries 2"
  echo "set net:timeout 30"
  echo "set sftp:auto-confirm no"
  echo "open --env-password -u \"$ONECOM_USER\" sftp://$ONECOM_HOST"
  echo "cd \"$ONECOM_MAP\""
  if [ "$PROEF" = 1 ]; then
    echo "mirror -R --dry-run --no-perms --verbose=1 \"$TMP\" ."
  else
    echo "mirror -R --no-perms --parallel=4 --verbose=1 \"$TMP\" ."
    if [ -n "$WEG" ]; then
      echo "set cmd:fail-exit no"
      echo "$WEG" | while IFS= read -r f; do [ -n "$f" ] && echo "rm -f \"$f\""; done
    fi
  fi
  echo "bye"
} > "$LFTP_SCRIPT"

LFTP_PASSWORD="$ONECOM_PASS" lftp -f "$LFTP_SCRIPT" || fout "Uploaden mislukt (zie hierboven). Controleer de gegevens in $CONF."

if [ "$PROEF" = 1 ]; then
  echo; echo "Proef klaar. Zonder --proef wordt dit echt uitgevoerd."
  exit 0
fi
echo "$LOKAAL" > "$LAATSTE"

# --- controle ------------------------------------------------------------
echo
URL="${SITE_URL%/}"
if command -v curl >/dev/null 2>&1; then
  LOGIN="$(curl -s -o /dev/null -w '%{http_code}' "$URL/login.php?v=$KORT" || true)"
  CONFIG="$(curl -s -o /dev/null -w '%{http_code}' "$URL/config/database.local.php" || true)"
  SCRIPTS="$(curl -s -o /dev/null -w '%{http_code}' "$URL/scripts/backup.sh" || true)"
  echo "Controle: login.php $LOGIN (verwacht 200), config/ $CONFIG en scripts/ $SCRIPTS (verwacht 403)"
  [ "$LOGIN" = 200 ] || echo "LET OP: de inlogpagina geeft geen 200."
  [ "$CONFIG" = 403 ] && [ "$SCRIPTS" = 403 ] || echo "LET OP: afgeschermde mappen zijn opvraagbaar. Staat .htaccess-ondersteuning aan?"
fi
echo
echo "Klaar: Stocuro $VERSIE staat online."
echo "Nu nog: log in als beheerder en open $URL/install.php om eventuele migraties te draaien."
