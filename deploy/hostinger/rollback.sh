#!/usr/bin/env bash
# Roll back to the previous release on Hostinger (run over SSH on the server).
#   bash rollback.sh /home/uXXXX/domains/example.com/apna-finance
# Code only: database migrations are NOT reversed automatically. If a migration must be undone,
# restore the matching pre-deploy backup with:  php artisan backup:restore <file> --force
set -euo pipefail
APP_PATH="$1"; PHP="${PHP_BIN:-php}"
CURRENT=$(readlink -f "$APP_PATH/current")
PREVIOUS=$(ls -1dt "$APP_PATH"/releases/*/ | sed 's#/$##' | grep -vx "$CURRENT" | head -1)
[ -n "$PREVIOUS" ] || { echo "No previous release found." >&2; exit 1; }
ln -sfn "$PREVIOUS" "$APP_PATH/current.tmp" && mv -Tf "$APP_PATH/current.tmp" "$APP_PATH/current"
cd "$APP_PATH/current" && "$PHP" artisan optimize:clear && "$PHP" artisan config:cache && "$PHP" artisan route:cache && "$PHP" artisan view:cache
echo "Rolled back to $(basename "$PREVIOUS")"
