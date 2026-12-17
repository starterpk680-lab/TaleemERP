#!/usr/bin/env bash
# TaleemERP one-command installer: a fresh install, or the NEW server when moving.
#
# On the new server (SSH), run:
#   curl -fsSL https://raw.githubusercontent.com/starterpk680-lab/TaleemERP/main/deploy/install.sh -o install.sh && bash install.sh
#
# It asks only for: the domain, the database details, and (when moving) the move file
# made on the old server with deploy/export-site.sh. Then it installs the code from GitHub,
# writes .env, brings over all data and files, connects the website folder, checks
# everything with "php artisan taleem:doctor" and prints the two cron jobs to add.
# Safe to run again: it never overwrites data that is already there without asking.
set -euo pipefail

REPO="${TALEEM_REPO:-https://github.com/starterpk680-lab/TaleemERP.git}"
APP="${TALEEM_APP:-$HOME/taleemerp}"
say()  { printf '\n\033[1;32m▸ %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m! %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31m✗ %s\033[0m\n' "$*"; exit 1; }
ask()  { local q="$1" def="${2:-}" a; read -rp "  $q${def:+ [$def]}: " a; echo "${a:-$def}"; }
trap 'printf "\033[1;31m✗ The installer stopped at line %s (%s). Fix the message above and run it again; it is safe to repeat.\033[0m\n" "$LINENO" "$BASH_COMMAND"' ERR
secret() { local a; read -rsp "  $1: " a; echo >&2; echo "$a"; }

# Writes KEY=value into .env safely (any characters in passwords; see deploy/set-env.php).
set_env() { K="$1" V="$2" php "$APP/deploy/set-env.php" "$APP/.env"; }
get_env() { { grep -E "^$1=" "$APP/.env" 2>/dev/null || true; } | head -1 | cut -d= -f2- | sed -E "s/^[\"'](.*)[\"']$/\\1/"; }

command -v php >/dev/null || die "PHP is not available. Choose PHP 8.3 in the hosting panel first."
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || die "PHP $(php -r 'echo PHP_VERSION;') is too old. Choose PHP 8.3 or newer in the hosting panel."
command -v git >/dev/null || die "git is not available on this server. Ask the host to enable it (or use a plan with SSH + git)."

echo "TaleemERP installer"
echo "-------------------"
DOMAIN=$(ask "Website domain (without https://), e.g. myschoolerp.com")
DOMAIN="${DOMAIN#https://}"; DOMAIN="${DOMAIN#http://}"; DOMAIN="${DOMAIN%%/*}"
[ -n "$DOMAIN" ] || die "A domain is needed."
MOVE=$(ask "Move file from the old server (leave empty for a brand-new install)" "")
MOVE="${MOVE/#\~/$HOME}"   # "~/file" typed as an answer means the home folder
if [ -n "$MOVE" ] && [ ! -f "$MOVE" ] && [ -f "$HOME/$MOVE" ]; then MOVE="$HOME/$MOVE"; fi
[ -z "$MOVE" ] || [ -f "$MOVE" ] || die "File not found: $MOVE (files in your home folder: $(ls "$HOME"/*.tar.gz 2>/dev/null | tr '\n' ' '))"

WEB="${WEB_ROOT:-}"
for d in "$HOME/domains/$DOMAIN/public_html" "$HOME/domains/${DOMAIN#www.}/public_html" "$HOME/public_html" "$HOME/www" "$HOME/htdocs"; do
  [ -z "$WEB" ] && [ -d "$d" ] && WEB="$d"
done
WEB=$(ask "Website folder (served by the web server)" "${WEB:-$HOME/public_html}")
[ -d "$WEB" ] || die "Folder $WEB not found. Add the domain in the hosting panel first."

echo; echo "  Database (create it in the hosting panel first):"
DB_HOST=$(ask "Database host" "localhost")
DB_NAME=$(ask "Database name")
DB_USER=$(ask "Database user" "$DB_NAME")
DB_PASS=$(secret "Database password (hidden)")
LOG_DB=$(ask "Second database for logs (optional, empty = use the main one)" "")
LOG_PASS=""; [ -z "$LOG_DB" ] || LOG_PASS=$(secret "Logs database password (empty = same as main)")

# 1. Code from GitHub (release branch: ready to run, no Node.js needed).
say "Getting the code from GitHub"
if [ -d "$APP/.git" ]; then
  git -C "$APP" fetch -q origin release && git -C "$APP" reset -q --hard origin/release
else
  git clone -q -b release "$REPO" "$APP"
fi
cd "$APP"
[ -f public/build/manifest.json ] || die "This release has no compiled website files (public/build). Wait for the GitHub \"Deploy\" workflow to finish, then run again."
git rev-parse --short HEAD > REVISION

if ! command -v composer >/dev/null; then
  say "Installing Composer in ~/bin"
  mkdir -p "$HOME/bin"
  php -r 'copy("https://getcomposer.org/installer", "/tmp/composer-setup.php");'
  php /tmp/composer-setup.php --quiet --install-dir="$HOME/bin" --filename=composer && rm -f /tmp/composer-setup.php
  export PATH="$HOME/bin:$PATH"
fi
say "Installing PHP libraries"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts --quiet
php artisan package:discover >/dev/null

# 2. .env: from the old server when moving (keeps APP_KEY, mail, Firebase, SMS keys), else new.
WORK=$(mktemp -d); trap 'rm -rf "$WORK"' EXIT
FROM_MOVE=""
OLD_URL=""
if [ -n "$MOVE" ]; then
  tar -xzf "$MOVE" -C "$WORK"
  FROM_MOVE=1
  [ -f "$WORK/database.sql.gz" ] || die "This is not a TaleemERP move file (made with deploy/export-site.sh)."
  if [ -f .env ]; then
    warn ".env already exists here; keeping it (delete it and run again to take the old server's settings)."
  else
    cp "$WORK/env.txt" .env
  fi
  OLD_URL=$({ grep -E '^APP_URL=' "$WORK/env.txt" || true; } | head -1 | cut -d= -f2- | sed -E "s/^[\"'](.*)[\"']$/\\1/")
elif [ ! -f .env ]; then
  cp .env.example .env
fi
chmod 600 .env
# A different hosting account has a different home folder: fix paths copied from the old .env.
if [ -n "$FROM_MOVE" ] && [ "${HOME#/home/}" != "$HOME" ]; then
  sed -i -E "s#/home/[A-Za-z0-9_.-]+/#${HOME}/#g" .env
fi
if [ -n "$FROM_MOVE" ] && [ -f "$WORK/firebase.json" ]; then
  install -m 600 "$WORK/firebase.json" "$APP/storage/firebase-key.json"
  set_env FCM_CREDENTIALS "$APP/storage/firebase-key.json"
fi
set_env APP_URL "https://$DOMAIN"
set_env APP_ENV production
set_env APP_DEBUG false
set_env DB_HOST "$DB_HOST"; set_env DB_DATABASE "$DB_NAME"; set_env DB_USERNAME "$DB_USER"; set_env DB_PASSWORD "$DB_PASS"
if [ -n "$LOG_DB" ]; then
  set_env LOG_DB_HOST "$DB_HOST"; set_env LOG_DB_DATABASE "$LOG_DB"; set_env LOG_DB_USERNAME "$DB_USER"; set_env LOG_DB_PASSWORD "${LOG_PASS:-$DB_PASS}"
else
  for k in LOG_DB_HOST LOG_DB_PORT LOG_DB_DATABASE LOG_DB_USERNAME LOG_DB_PASSWORD; do set_env "$k" ""; done
fi
if [ -n "$OLD_URL" ] && [ "${OLD_URL%/}" != "https://$DOMAIN" ]; then
  # Domain changed: accept the old address too (apps switch to the new one by themselves).
  PREV=$(get_env OLD_APP_URLS)
  set_env OLD_APP_URLS "$(echo "${PREV:+$PREV,}${OLD_URL%/}" | tr ',' '\n' | awk 'NF && !s[$0]++' | paste -sd, -)"
fi
[ -n "$(get_env APP_KEY)" ] || php artisan key:generate --force
php artisan config:clear >/dev/null

# 3. Data.
if [ -n "$MOVE" ] && php artisan migrate:status >/dev/null 2>&1; then
  warn "The new database already has TaleemERP data (maybe from an earlier run)."
  [ "$(ask "Replace it with the data in the move file? Type yes to replace" "no")" = "yes" ] || { MOVE=""; echo "  Keeping the data that is already here."; }
fi
if [ -n "$MOVE" ]; then
  say "Bringing over the database and files"
  mkdir -p storage/app/backups
  NAME="taleemerp-imported-$(date +%Y%m%d-%H%M%S).sql.gz"
  cp "$WORK/database.sql.gz" "storage/app/backups/$NAME"
  php artisan taleem:restore "$NAME" --force
  if [ -f "$WORK/logs.sql.gz" ]; then
    LOGS="taleemerp-importedlogs-$(date +%Y%m%d-%H%M%S).sql.gz"
    cp "$WORK/logs.sql.gz" "storage/app/backups/$LOGS"
    php artisan taleem:restore "$LOGS" --force --connection=logs
  fi
  tar -xzf "$WORK/files.tar.gz" -C storage
fi
say "Updating the database"
php artisan migrate --force
php artisan taleem:sync-permissions
php artisan db:seed --class=PlansSeeder --force >/dev/null
php artisan db:seed --class=WebsiteSeeder --force >/dev/null
CHECK=$(php artisan taleem:doctor --no-web 2>/dev/null || true)
if ! grep -q '✓ Super admin account' <<<"$CHECK"; then
  ADMIN=$(ask "Your email for the super admin account")
  php artisan taleem:create-super-admin "$ADMIN"
fi
if [ -n "$OLD_URL" ] && [ "${OLD_URL%/}" != "https://$DOMAIN" ]; then
  say "Changing saved links from $OLD_URL to https://$DOMAIN"
  php artisan taleem:change-domain "${OLD_URL%/}" "https://$DOMAIN" --apply
fi

# 4. Website folder.
say "Connecting $WEB"
if [ -n "$(ls -A "$WEB" 2>/dev/null | grep -vE '^(default.php|index.html|\.htaccess|cgi-bin|\.well-known)$' || true)" ] && [ ! -f "$WEB/build/manifest.json" ]; then
  B="$WEB.before-taleemerp-$(date +%Y%m%d-%H%M)"; cp -r "$WEB" "$B"; warn "Copied what was in $WEB to $B first."
fi
rm -f "$WEB/default.php" "$WEB/index.html"
rm -rf "$WEB/build"
cp -r public/. "$WEB/"
rm -f "$WEB/robots.txt"
cp deploy/public_html-index.php "$WEB/index.php"
if [ -n "$FROM_MOVE" ] && [ -f "$WORK/downloads.tar.gz" ]; then
  mkdir -p "$WEB/downloads" && tar -xzf "$WORK/downloads.tar.gz" -C "$WEB/downloads"
fi
cp public/.htaccess "$WEB/.htaccess"
php artisan storage:link >/dev/null 2>&1 || true
php artisan optimize >/dev/null

# 5. Check.
say "Checking everything"
php artisan taleem:doctor || true

PHPBIN=$(command -v php)
cat <<EOF

────────────────────────────────────────────────────────────
 Almost done. Add these two cron jobs in the hosting panel:

   Every minute:
   $PHPBIN $APP/artisan schedule:run

   Every 5 minutes (automatic updates from GitHub):
   bash $APP/deploy/auto-update.sh >> $APP/storage/logs/auto-update.log 2>&1

 Then:
   • Turn on SSL (HTTPS) for $DOMAIN in the hosting panel and point the domain here.
   • In GitHub (both repos) change the HOSTINGER_SSH_* secrets to this server,
     and set the variables TALEEM_DOMAIN=$DOMAIN and TALEEM_API_URL=https://$DOMAIN/
     (see docs/MOVING_HOSTING.md, section "GitHub after a move").
   • Run "php artisan taleem:doctor" again any time to check.
────────────────────────────────────────────────────────────
EOF
