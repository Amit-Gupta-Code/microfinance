#!/usr/bin/env bash
# Apna Finance — create an encrypted backup and (optionally) copy it to an offline/offsite folder.
#
#   scripts/backup.sh                       # backup into storage/app/backups (last N kept)
#   scripts/backup.sh /mnt/usb/apna-backups # ...and copy the new file there
#   scripts/backup.sh --no-files            # database only (skip encrypted documents)
#
# Restore (DESTRUCTIVE — replaces current data; a safety backup is taken first):
#   php artisan backup:restore storage/app/backups/<file>.afbk --inspect   # verify only
#   php artisan backup:restore storage/app/backups/<file>.afbk --force
#
# Backups are AES-256-GCM encrypted with BACKUP_ENCRYPTION_KEY (or APP_KEY). Without that key
# a backup cannot be restored — keep a copy of .env somewhere safe and OFFLINE.
set -euo pipefail
cd "$(dirname "$0")/.."
PHP="${PHP:-php}"

DEST=""
ARGS=(--type=manual)
for a in "$@"; do
  case "$a" in
    --no-files) ARGS+=(--no-files) ;;
    *) DEST="$a" ;;
  esac
done

"$PHP" artisan backup:create "${ARGS[@]}"
LATEST=$(ls -1t storage/app/backups/*.afbk 2>/dev/null | head -1 || true)
[ -n "$LATEST" ] || { echo "No backup file found." >&2; exit 1; }
echo "Backup: $LATEST ($(du -h "$LATEST" | cut -f1))"

if [ -n "$DEST" ]; then
  mkdir -p "$DEST"
  cp -p "$LATEST" "$DEST/"
  echo "Copied to $DEST/$(basename "$LATEST")"
fi
