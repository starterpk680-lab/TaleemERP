#!/usr/bin/env bash
# Moving to a new host — step 1 (run on the OLD server):
#   bash ~/taleemerp/deploy/export-site.sh
# Creates ONE file, ~/taleemerp-move-YYYYMMDD-HHMM.tar.gz, containing:
#   - a fresh database backup
#   - all uploaded files (storage/app: photos, documents, logos)
#   - a copy of .env (your keys and settings)
# Download that file to your computer. It contains passwords and personal
# data: keep it private and delete it from both servers after the move.
set -euo pipefail
APP="$HOME/taleemerp"
cd "$APP"
STAMP=$(date +%Y%m%d-%H%M)
OUT="$HOME/taleemerp-move-$STAMP.tar.gz"

php artisan down --retry=60 || true   # stop changes while exporting
trap 'php artisan up >/dev/null 2>&1 || true' EXIT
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
echo "Exported $(date) from $(hostname); app $(cat REVISION 2>/dev/null || echo unknown)" > "$WORK/README.txt"
tar -czf "$OUT" -C "$WORK" .
rm -rf "$WORK"
chmod 600 "$OUT"

echo "✓ Created $OUT ($(du -h "$OUT" | cut -f1))."
echo "  Download it, then follow docs/MOVING_HOSTING.md on the new server."
echo "  The site stays in maintenance mode only while this script runs."
