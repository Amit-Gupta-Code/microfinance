#!/usr/bin/env bash
# Runs ON the Hostinger server (called by the GitHub Actions deploy workflow).
#   remote-deploy.sh <APP_PATH> <RELEASE>
# Layout:
#   APP_PATH/releases/<RELEASE>/   immutable code of each release
#   APP_PATH/shared/.env           production settings (created once by hand — never in git)
#   APP_PATH/shared/storage/       documents, backups, logs, sessions (persist across releases)
#   APP_PATH/current -> releases/<RELEASE>
#   ~/domains/<domain>/public_html -> APP_PATH/current/public   (one-time setup, see docs)
set -euo pipefail
APP_PATH="$1"; RELEASE="$2"; PHP="${PHP_BIN:-php}"
REL="$APP_PATH/releases/$RELEASE"
KEEP=5

[ -f "$APP_PATH/shared/.env" ] || { echo "Missing $APP_PATH/shared/.env — create it first (see HOSTINGER_DEPLOYMENT.md)." >&2; exit 1; }

# 1. Shared storage (first deploy seeds it from the skeleton; later deploys keep existing files).
mkdir -p "$APP_PATH/shared/storage"
cp -rn "$REL/storage-skeleton/." "$APP_PATH/shared/storage/" 2>/dev/null || true
rm -rf "$REL/storage-skeleton" "$REL/storage"
mkdir -p "$APP_PATH/shared/storage/app/private" "$APP_PATH/shared/storage/app/backups" \
         "$APP_PATH/shared/storage/framework/cache" "$APP_PATH/shared/storage/framework/sessions" \
         "$APP_PATH/shared/storage/framework/views" "$APP_PATH/shared/storage/logs"
chmod 700 "$APP_PATH/shared/storage/app/private" "$APP_PATH/shared/storage/app/backups"
ln -sfn "$APP_PATH/shared/storage" "$REL/storage"
ln -sfn "$APP_PATH/shared/.env" "$REL/.env"
chmod 600 "$APP_PATH/shared/.env"

cd "$REL"
"$PHP" -v | head -1

# 2. Encrypted safety backup of the live data BEFORE migrating (skipped on the very first deploy).
if [ -L "$APP_PATH/current" ]; then
  (cd "$APP_PATH/current" && "$PHP" artisan backup:create --type=pre-deploy) || { echo "Pre-deploy backup failed — aborting." >&2; exit 1; }
  (cd "$APP_PATH/current" && "$PHP" artisan down --retry=30) || true
fi

# 3. Non-destructive migrations + idempotent base setup (never seeds demo data).
"$PHP" artisan migrate --force --no-interaction
"$PHP" artisan db:seed --force --no-interaction

# 4. Caches for speed on shared hosting.
"$PHP" artisan optimize:clear >/dev/null
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan event:cache

# 5. Atomic switch, then bring the site back up.
ln -sfn "$REL" "$APP_PATH/current.tmp" && mv -Tf "$APP_PATH/current.tmp" "$APP_PATH/current"
"$PHP" artisan up || true

# 6. Keep the last $KEEP releases for quick rollback.
ls -1dt "$APP_PATH"/releases/*/ | tail -n +$((KEEP + 1)) | xargs -r rm -rf
echo "Deployed release $RELEASE"
