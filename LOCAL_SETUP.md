# Local setup

The app runs at **http://localhost:8000**. Every service binds to `127.0.0.1`, so nothing is reachable
from other computers. Do not expose a development copy to the internet.

## 1. Requirements

| Need | Version | Check |
|---|---|---|
| PHP | 8.3 or 8.4 with `pdo_mysql mbstring bcmath gd zip intl openssl fileinfo` | `php -v`, `php -m` |
| Composer | 2.x | `composer -V` |
| Node.js / npm | 20+ | `node -v` |
| MySQL / MariaDB | MySQL 8.0+ or MariaDB 10.4+ | listening on 127.0.0.1:3306 |

## 2. Windows with XAMPP

1. Install XAMPP and start **MySQL only** from the XAMPP control panel. Apache is not needed.
2. Make sure PHP 8.3+ is on your PATH. XAMPP 8.2 ships an older PHP, so install PHP 8.4 separately (for example with `winget install PHP.PHP.8.4`).
   - In its `php.ini`, enable: `extension=pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `intl`, `openssl`, `fileinfo`.
3. Open **Git Bash** in the project folder:

   ```bash
   cp .env.example .env
   # edit .env: DB_USERNAME=root, DB_PASSWORD= (XAMPP default is an empty password)
   scripts/setup.sh --demo
   php artisan serve --host=127.0.0.1 --port=8000
   ```

XAMPP's MySQL listens on all interfaces by default. To keep it local only, add `bind-address=127.0.0.1` under `[mysqld]` in `xampp/mysql/bin/my.ini` and restart MySQL.

## 3. Linux / macOS

```bash
sudo apt install php8.4-cli php8.4-mysql php8.4-mbstring php8.4-bcmath php8.4-gd php8.4-zip php8.4-intl php8.4-xml mysql-server
cp .env.example .env     # set DB_USERNAME / DB_PASSWORD
scripts/setup.sh --demo
php artisan serve --host=127.0.0.1 --port=8000
```

## 4. What `scripts/setup.sh` does

1. Checks PHP, its extensions, Composer and npm.
2. Creates `.env` if it is missing, then generates `APP_KEY` and `BACKUP_ENCRYPTION_KEY` if they are empty.
3. Runs `composer install`, `npm ci` and `npm run build`.
4. Runs `CREATE DATABASE IF NOT EXISTS`. It never drops anything.
5. Runs `php artisan app:install`, which applies migrations, base setup and the owner login.
   - With `--demo` it loads fictional demo data, but **only into an empty database**. If data exists, it refuses and changes nothing.

### Fresh install without demo data

```bash
scripts/setup.sh --owner-name "Ramesh Prasad" --owner-email owner@example.com
# a strong password is generated and printed once, or pass --owner-password="..."
```

After logging in as owner:
1. Partners → add partners and set profit-sharing ratios (they must total 100%).
2. Capital → record opening capital.
3. Settings → business details and compliance limits.
4. Security → turn on 2FA.

## 5. Docker (optional)

```bash
cp .env.docker.example .env.docker      # fill APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD, BACKUP_ENCRYPTION_KEY
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker exec app php artisan app:install --owner-name="Owner" --owner-email=owner@example.com
# demo instead (empty database only):
docker compose --env-file .env.docker exec app php artisan app:install --demo
```

Services:
- **web**: Nginx on `127.0.0.1:8000`, localhost only.
- **app**: PHP-FPM.
- **scheduler**: runs `schedule:work`.
- **db**: MySQL 8 with **no published port**, so it is reachable only inside the Docker network.

Data lives in the `dbdata` and `storage` volumes.

## 6. Tests

The tests use a separate database, `apna_finance_test` (see `phpunit.xml`). Create it once:

```sql
CREATE DATABASE apna_finance_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
php artisan test
```

## 7. Backups

```bash
scripts/backup.sh                         # encrypted .afbk in storage/app/backups (last 14 kept)
scripts/backup.sh /path/to/usb/folder     # also copy to an offline folder
php artisan backup:restore storage/app/backups/<file>.afbk --inspect   # verify a backup
php artisan backup:restore storage/app/backups/<file>.afbk --force     # restore (DESTRUCTIVE; safety backup first)
```

Owners can also create and download backups from **Backup** in the app. Restoring is possible only from the command line, on purpose.

## 8. Troubleshooting

| Problem | Fix |
|---|---|
| `Unable to locate file in Vite manifest` | `npm run build` |
| `SQLSTATE[HY000] [2002]` | MySQL is not running, or the DB_HOST/port is wrong |
| Hindi shows as boxes in PDFs | Run `composer install` again (mPDF ships the FreeSerif font) |
| `1419 You do not have the SUPER privilege` | Harmless: ledger triggers are skipped and the application guard still blocks edits. To add the triggers, set `log_bin_trust_function_creators=1` in MySQL |
| Login says "too many attempts" | Wait one minute (rate limit is 5 attempts per minute) |
