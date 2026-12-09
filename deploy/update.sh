#!/usr/bin/env bash
# Update TaleemERP on Hostinger. Run on the server:  bash ~/taleemerp/deploy/update.sh
set -euo pipefail

APP="$HOME/taleemerp"
WEB="${WEB_ROOT:-$HOME/domains/taleemerp.store/public_html}"

cd "$APP"
php artisan down --retry=15 || true

git fetch origin release
git reset --hard origin/release

if [ ! -f public/build/manifest.json ]; then
  echo "✗ This release has no compiled assets (public/build). Not updating the website."
  php artisan up
  exit 1
fi

# Hostinger disables proc_open, so Composer cannot run its post-install scripts.
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
php artisan package:discover --ansi
php artisan migrate --force
php artisan taleem:sync-permissions
php artisan db:seed --class=PlansSeeder --force   # creates starter plans only if none exist

# Public files (index.php in public_html is the Hostinger version and is kept).
rm -rf "$WEB/build"
cp -r public/. "$WEB/"
cp deploy/public_html-index.php "$WEB/index.php"
cp public/.htaccess "$WEB/.htaccess"

php artisan optimize
php artisan queue:restart || true
php artisan up
echo "✓ TaleemERP updated to $(git log -1 --format='%h %s')"
