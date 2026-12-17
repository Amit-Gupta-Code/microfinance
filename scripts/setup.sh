#!/usr/bin/env bash
# Apna Finance — local setup (Linux, macOS, Windows Git Bash). Safe to re-run: never drops data.
#
#   scripts/setup.sh --demo                                  # fictional demo data (empty database only)
#   scripts/setup.sh --owner-name "Ramesh" --owner-email you@example.com   # fresh install, no demo data
#
# Environment overrides: PHP=/path/to/php  COMPOSER=/path/to/composer
set -euo pipefail
cd "$(dirname "$0")/.."

PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
INSTALL_ARGS=("$@")

say()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

say "Checking requirements"
"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || fail "PHP 8.3+ is required (found $("$PHP" -r 'echo PHP_VERSION;'))."
for ext in pdo_mysql mbstring bcmath gd zip intl openssl fileinfo; do
  "$PHP" -r "exit(extension_loaded('$ext') ? 0 : 1);" || fail "PHP extension '$ext' is missing. Enable it in php.ini."
done
command -v "$COMPOSER" >/dev/null 2>&1 || fail "Composer not found. Install from https://getcomposer.org"
command -v npm >/dev/null 2>&1 || fail "Node.js 20+ / npm not found. Install from https://nodejs.org"

if [ ! -f .env ]; then
  say "Creating .env from .env.example"
  cp .env.example .env
fi

say "Installing PHP packages"
"$COMPOSER" install --no-interaction --prefer-dist

if ! grep -qE '^APP_KEY=base64:' .env; then
  say "Generating application key"
  "$PHP" artisan key:generate --force
fi
if ! grep -qE '^BACKUP_ENCRYPTION_KEY=.+' .env; then
  say "Generating backup encryption key (keep an OFFLINE copy of .env!)"
  KEY=$("$PHP" -r 'echo base64_encode(random_bytes(32));')
  sed -i.bak "s#^BACKUP_ENCRYPTION_KEY=.*#BACKUP_ENCRYPTION_KEY=${KEY}#" .env && rm -f .env.bak
fi

say "Building front-end assets"
npm ci --no-audit --no-fund
npm run build

say "Creating the database if it does not exist (existing data is never touched)"
"$PHP" -r '
  $env = parse_ini_file(".env", false, INI_SCANNER_RAW);
  $db = trim($env["DB_DATABASE"] ?? "apna_finance", "\"");
  if (! preg_match("/^[A-Za-z0-9_]+$/", $db)) { fwrite(STDERR, "Invalid DB_DATABASE\n"); exit(1); }
  $pdo = new PDO("mysql:host=".($env["DB_HOST"] ?? "127.0.0.1").";port=".($env["DB_PORT"] ?? 3306), $env["DB_USERNAME"] ?? "root", trim($env["DB_PASSWORD"] ?? "", "\""));
  $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  echo "Database $db ready.\n";
' || fail "Cannot connect to MySQL. Check DB_HOST / DB_USERNAME / DB_PASSWORD in .env and that MySQL is running."

say "Installing Apna Finance"
"$PHP" artisan app:install "${INSTALL_ARGS[@]}"

say "Done. Start the app with:  $PHP artisan serve --host=127.0.0.1 --port=8000"
echo "Then open http://localhost:8000"
