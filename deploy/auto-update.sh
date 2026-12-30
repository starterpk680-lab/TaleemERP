#!/usr/bin/env bash
# Automatic updates. Add ONE cron job in hPanel (every 5 minutes):
#   bash /home/USER/taleemerp/deploy/auto-update.sh >> /home/USER/taleemerp/storage/logs/auto-update.log 2>&1
#
# It checks GitHub for a new build on the `release` branch (made by GitHub
# Actions after a PR is merged and CI passes). If there is one, it runs
# update.sh (backup, migrate, copy public files). Otherwise it does nothing.
set -uo pipefail
export PATH="$HOME/bin:$HOME/.local/bin:/usr/local/bin:/usr/bin:/bin:$PATH"

APP="$HOME/taleemerp"
cd "$APP" || exit 1

# Never run two updates at once.
LOCK="$APP/storage/framework/auto-update.lock"
if ! mkdir "$LOCK" 2>/dev/null; then
  # A lock older than 30 minutes is left over from a crash.
  if [ -n "$(find "$LOCK" -maxdepth 0 -mmin +30 2>/dev/null)" ]; then rmdir "$LOCK"; mkdir "$LOCK" || exit 0; else exit 0; fi
fi
trap 'rmdir "$LOCK" 2>/dev/null' EXIT

# Pause switch: create storage/framework/auto-update.off to stop automatic updates.
[ -f "$APP/storage/framework/auto-update.off" ] && exit 0

git fetch -q origin release || { echo "$(date '+%F %T') ✗ git fetch failed (check GitHub access)"; exit 1; }
# REVISION is written only when an update finished completely (update.sh), so an update
# that stopped half-way (new code, old website files) is tried again on the next run.
LOCAL=$(cat "$APP/REVISION" 2>/dev/null || echo none)
REMOTE=$(git rev-parse --short origin/release)
[ "$LOCAL" = "$REMOTE" ] && exit 0

echo "$(date '+%F %T') New release $(git log -1 --format='%h %s' origin/release) — updating…"
# Run a copy, because update.sh replaces itself while it runs.
cp "$APP/deploy/update.sh" "$APP/storage/framework/update-run.sh"
if bash "$APP/storage/framework/update-run.sh"; then
  echo "$(date '+%F %T') ✓ Updated"
else
  echo "$(date '+%F %T') ✗ Update failed — site brought back up; see output above"
  php artisan up >/dev/null 2>&1 || true
fi
