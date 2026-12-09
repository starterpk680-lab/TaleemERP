#!/usr/bin/env bash
# Update TaleemERP on Hostinger. Run on the server:  bash ~/taleemerp/deploy/update.sh
set -euo pipefail

APP="$HOME/taleemerp"
WEB="${WEB_ROOT:-$HOME/domains/taleemerp.store/public_html}"

cd "$APP"
php artisan down --retry=15 || true

git fetch origin release
git reset --hard origin/release

composer install --no-dev --optimize-autoloader --no-interaction --no-progress
php artisan migrate --force
php artisan taleem:sync-permissions

# Public files (index.php in public_html is the Hostinger version and is kept).
rsync -a --delete --exclude='index.php' --exclude='.htaccess' --exclude='.well-known' --exclude='media' public/ "$WEB/" 2>/dev/null \
  || { cp -r public/. "$WEB/"; cp deploy/public_html-index.php "$WEB/index.php"; }
cp deploy/public_html-index.php "$WEB/index.php"
cp public/.htaccess "$WEB/.htaccess"

php artisan optimize
php artisan queue:restart || true
php artisan up
echo "✓ TaleemERP updated to $(git log -1 --format='%h %s')"
