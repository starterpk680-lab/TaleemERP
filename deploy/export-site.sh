#!/usr/bin/env bash
# Moving to a new host — step 1 (run on the OLD server):
#   bash ~/taleemerp/deploy/export-site.sh --final   (the real move: the old site stays closed)
#   bash ~/taleemerp/deploy/export-site.sh           (a practice copy: the site reopens after)
# Creates ONE file, ~/taleemerp-move-YYYYMMDD-HHMM.tar.gz, containing:
#   - a fresh database backup
#   - all uploaded files (storage/app: photos, documents, logos)
#   - a copy of .env (your keys and settings)
#   - the Firebase key file (phone notifications), if one is set
#   - the apps for download (public_html/downloads), if any
# Download that file to your computer. It contains passwords and personal
# data: keep it private and delete it from both servers after the move.
set -euo pipefail
APP="$HOME/taleemerp"
cd "$APP"
FINAL=""; [ "${1:-}" = "--final" ] && FINAL=1
STAMP=$(date +%Y%m%d-%H%M)
OUT="$HOME/taleemerp-move-$STAMP.tar.gz"

php artisan down --retry=60 || true   # stop changes while exporting
# A practice copy reopens the site afterwards; the real move (--final) keeps it closed,
# so nothing entered here after the export gets lost.
[ -n "$FINAL" ] || trap 'php artisan up >/dev/null 2>&1 || true' EXIT
WORK=$(mktemp -d)
php artisan taleem:backup --keep=14
cp "$(ls -t storage/app/backups/taleemerp-*.sql.gz | head -1)" "$WORK/database.sql.gz"
# Separate logs database (audit log, job queue), if one is configured.
if grep -qE '^LOG_DB_DATABASE=.+' .env && [ "$(grep -E '^LOG_DB_DATABASE=' .env | cut -d= -f2-)" != "$(grep -E '^DB_DATABASE=' .env | cut -d= -f2-)" ]; then
  php artisan taleem:backup --keep=14 --connection=logs
  cp "$(ls -t storage/app/backups/taleemerp-*.sql.gz | head -1)" "$WORK/logs.sql.gz"
fi
cp .env "$WORK/env.txt"
tar -czf "$WORK/files.tar.gz" --exclude='backups' -C storage app
# Firebase key (FCM_CREDENTIALS may be anywhere on this account).
FCM=$(grep -E '^FCM_CREDENTIALS=' .env | head -1 | cut -d= -f2- | sed -E "s/^[\"'](.*)[\"']$/\1/" || true)
[ -n "$FCM" ] && [ "${FCM#/}" = "$FCM" ] && FCM="$APP/$FCM"
if [ -n "$FCM" ] && [ -f "$FCM" ]; then cp "$FCM" "$WORK/firebase.json"; echo "  + Firebase key"; fi
# Apps for download (put there by GitHub).
SITE=$(grep -E '^APP_URL=' .env | head -1 | cut -d= -f2- | sed -E "s#^[\"']?https?://##; s#[/\"'].*##")
for d in "$HOME/domains/$SITE/public_html/downloads" "$HOME/public_html/downloads"; do
  if [ -d "$d" ]; then tar -czf "$WORK/downloads.tar.gz" -C "$d" .; echo "  + apps for download"; break; fi
done
echo "Exported $(date) from $(hostname); app $(cat REVISION 2>/dev/null || echo unknown)" > "$WORK/README.txt"
tar -czf "$OUT" -C "$WORK" .
rm -rf "$WORK"
chmod 600 "$OUT"

echo "✓ Created $OUT ($(du -h "$OUT" | cut -f1))."
echo "  Download it, then follow docs/MOVING_HOSTING.md on the new server."
if [ -n "$FINAL" ]; then
  echo "  This site is now CLOSED for the move (maintenance mode). To open it again: cd ~/taleemerp && php artisan up"
else
  echo "  The site was in maintenance mode only while this ran (practice copy)."
fi
