#!/usr/bin/env bash
# Moving to a new host — step 2 (run on the NEW server, after the code is
# installed as in docs/DEPLOYMENT.md steps 1–3 and the new database exists):
#   bash ~/taleemerp/deploy/import-site.sh ~/taleemerp-move-YYYYMMDD-HHMM.tar.gz
#
# It restores the database and uploaded files, and creates .env from the old
# one if this server has none yet (you then change DB_* to the new database).
set -euo pipefail
FILE="${1:?Usage: import-site.sh /path/to/taleemerp-move-….tar.gz}"
APP="$HOME/taleemerp"
cd "$APP"
WORK=$(mktemp -d)
tar -xzf "$FILE" -C "$WORK"
[ -f "$WORK/database.sql.gz" ] || { echo "✗ Not a TaleemERP move file."; exit 1; }

if [ ! -f .env ]; then
  cp "$WORK/env.txt" .env && chmod 600 .env
  echo "→ .env copied from the old server."
  echo "  Now edit it (nano .env): set DB_HOST / DB_DATABASE / DB_USERNAME / DB_PASSWORD"
  echo "  for the NEW database (and APP_URL if the domain changes), then run this script again."
  rm -rf "$WORK"; exit 0
fi

php artisan config:clear >/dev/null
mkdir -p storage/app/backups
NAME="taleemerp-imported-$(date +%Y%m%d-%H%M%S).sql.gz"
cp "$WORK/database.sql.gz" "storage/app/backups/$NAME"
php artisan taleem:restore "$NAME" --force
if [ -f "$WORK/logs.sql.gz" ]; then
  # Goes into LOG_DB_* if set on this server, otherwise into the main database.
  LOGS="taleemerp-importedlogs-$(date +%Y%m%d-%H%M%S).sql.gz"
  cp "$WORK/logs.sql.gz" "storage/app/backups/$LOGS"
  php artisan taleem:restore "$LOGS" --force --connection=logs
fi
tar -xzf "$WORK/files.tar.gz" -C storage
php artisan migrate --force          # applies anything newer than the old server's code
php artisan taleem:sync-permissions
php artisan storage:link >/dev/null 2>&1 || true
php artisan optimize
rm -rf "$WORK"
echo "✓ Data and files restored. Open the site, sign in, and check a few students and receipts."
