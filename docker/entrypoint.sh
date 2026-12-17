#!/usr/bin/env bash
# Prepares caches and runs NON-destructive migrations. Never wipes data.
set -euo pipefail
cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
  echo "APP_KEY is missing. Generate one with: docker compose run --rm app php artisan key:generate --show" >&2
  exit 1
fi

# Wait for MySQL (max ~60 s).
for i in $(seq 1 30); do
  php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0);} catch (Throwable $e) { exit(1);}' && break
  echo "Waiting for database... ($i)"; sleep 2
done

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force --no-interaction
  php artisan db:seed --force --no-interaction   # base setup only; idempotent, no financial data
fi
# Publish the current release's public files (front controller + built assets) for nginx.
if [ -d /srv/public ] && [ -w /srv/public ]; then
  rm -rf /srv/public/build && cp -a /var/www/html/public/. /srv/public/
fi

php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache

exec "$@"
