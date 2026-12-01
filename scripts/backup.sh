#!/usr/bin/env bash
# =====================================================================
# Stocuro: dagelijkse back-up (Docker-installatie)
#
# Maakt per dag één back-up in $STOCURO_BACKUP_DIR (standaard
# ~/stocuro-backups/dagelijks):
#   stocuro-db-JJJJ-MM-DD.sql.gz     volledige database (mariadb-dump)
#   stocuro-files-JJJJ-MM-DD.tar.gz  uploads/, config/*.local.php, install.lock
#
# Bedoeld om ELK UUR via cron te draaien: bestaat de back-up van vandaag
# al, dan stopt het script meteen. Zo komt er ook een back-up als de
# machine 's nachts uit staat. Zie DOCKER.md, "Backups".
#
# Een dump wordt alleen bewaard als mariadb-dump hem netjes afsloot
# ("Dump completed"); anders wordt hij verwijderd en eindigt het script
# met een foutcode (zichtbaar in backup.log).
#
# Instellingen (omgevingsvariabelen):
#   STOCURO_BACKUP_DIR        doelmap        (standaard ~/stocuro-backups/dagelijks)
#   STOCURO_BACKUP_BEWAARDAGEN aantal dagen   (standaard 30)
#
# Terugzetten: zie DOCKER.md, "Backups".
# =====================================================================
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${STOCURO_BACKUP_DIR:-$HOME/stocuro-backups/dagelijks}"
BEWAARDAGEN="${STOCURO_BACKUP_BEWAARDAGEN:-30}"
DATUM="$(date +%F)"
DB_BESTAND="$BACKUP_DIR/stocuro-db-$DATUM.sql.gz"
FILES_BESTAND="$BACKUP_DIR/stocuro-files-$DATUM.tar.gz"
LOG="$BACKUP_DIR/backup.log"

umask 077                     # back-ups bevatten persoonsgegevens: alleen eigenaar
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
log() { echo "$(date '+%F %T') $*" >> "$LOG"; }

# Vandaag al gedaan? Dan niets doen.
if [ -s "$DB_BESTAND" ] && [ -s "$FILES_BESTAND" ]; then
    exit 0
fi

cd "$PROJECT_DIR"

# Database -- credentials komen uit de omgeving van de db-container zelf.
TMP="$DB_BESTAND.tmp"
if ! docker compose exec -T db sh -c 'exec mariadb-dump --single-transaction --routines --triggers -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' 2>>"$LOG" | gzip > "$TMP"; then
    rm -f "$TMP"; log "FOUT: database-dump mislukt (draait de db-container?)"; exit 1
fi
if ! zcat "$TMP" | tail -n 1 | grep -q "Dump completed"; then
    rm -f "$TMP"; log "FOUT: database-dump onvolledig, niet bewaard"; exit 1
fi
mv "$TMP" "$DB_BESTAND"

# Bestanden die niet in de database staan.
BESTANDEN=(uploads)
for f in config/database.local.php config/instance.local.php install.lock .env; do
    [ -e "$f" ] && BESTANDEN+=("$f")
done
tar -czf "$FILES_BESTAND" "${BESTANDEN[@]}"

# Oude back-ups opruimen.
find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'stocuro-db-*.sql.gz' -o -name 'stocuro-files-*.tar.gz' \) -mtime +"$BEWAARDAGEN" -delete

log "OK: $(basename "$DB_BESTAND") ($(du -h "$DB_BESTAND" | cut -f1)), $(basename "$FILES_BESTAND") ($(du -h "$FILES_BESTAND" | cut -f1))"
