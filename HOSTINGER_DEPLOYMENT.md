# Deploying to Hostinger Business (shared hosting) with CI/CD

This guide puts Apna Finance on a Hostinger **Business** web hosting plan. GitHub Actions tests every push, builds the release, uploads it over SSH and switches it live atomically. A pre-deploy encrypted backup is taken every time.

> Deploy publicly only when you are ready to use the system. Development and training should stay on `localhost`.
> Real lending mode stays **off** until your lawyer has reviewed the templates and licensing.

## How it works

```
git push main ──► GitHub Actions
                   1. CI: composer + npm build + Pint + full test suite on MySQL 8
                   2. Build release: composer --no-dev, npm run build (Hostinger has no Node)
                   3. rsync → ~/domains/<domain>/apna-finance/releases/<time-sha>/
                   4. ssh: deploy/hostinger/remote-deploy.sh
                        • link shared/.env and shared/storage
                        • php artisan backup:create --type=pre-deploy   (encrypted)
                        • php artisan down → migrate --force → db:seed (base setup only)
                        • config/route/view/event cache
                        • atomic switch: current → new release, php artisan up
                        • keep last 5 releases (rollback)
```

Server layout:

```
/home/u123456789/domains/example.com/
├── public_html  ->  apna-finance/current/public      (symlink: only /public is web-visible)
└── apna-finance/
    ├── current  ->  releases/20261217101500-abc1234
    ├── releases/…                                      (last 5)
    └── shared/
        ├── .env                                        (chmod 600, never in git)
        └── storage/                                    (documents, backups, logs, sessions)
```

Documents, signatures and backups stay in `shared/storage/app/private` and `shared/storage/app/backups`.
These folders sit **outside** `public_html`, so they can never be reached by URL.

## One-time setup in hPanel

1. **PHP version.** Websites → Manage → Advanced → PHP Configuration:
   - Select **PHP 8.4** (or 8.3).
   - Under *PHP extensions*, make sure these are on: `pdo_mysql`, `mbstring`, `bcmath`, `gd`, `intl`, `zip`, `fileinfo`, `openssl`, `exif`.
   - Under *PHP options*: `memory_limit` 256M, `upload_max_filesize` 6M, `post_max_size` 8M, `max_execution_time` 120.
2. **Database.** Databases → Management:
   - Create a database and user, for example `u123456789_apna` / `u123456789_apnauser`, with a long random password.
   - The host is `localhost`.
   - Leave **Remote MySQL** disabled, so the database is never reachable from outside.
3. **SSL.** Security → SSL: install the free SSL certificate and turn on *Force HTTPS*.
4. **SSH.** Advanced → SSH Access:
   - Enable SSH and note the IP, port (**65002**) and username (`u123456789`).
   - On your computer, create a deploy key: `ssh-keygen -t ed25519 -f hostinger_deploy -C "github-deploy"`.
   - Add `hostinger_deploy.pub` under *SSH keys*.
5. **Prepare folders.** Connect with SSH (`ssh -p 65002 u123456789@<ip>`) and run:

   ```bash
   cd ~/domains/example.com
   mkdir -p apna-finance/shared/storage apna-finance/releases
   php -v                       # confirm the CLI is 8.3+; if not:  ls /opt/alt/   (e.g. /opt/alt/php84/usr/bin/php)
   php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"   # APP_KEY
   php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"             # BACKUP_ENCRYPTION_KEY
   nano apna-finance/shared/.env && chmod 600 apna-finance/shared/.env
   ```

   Use this `.env`, adjusting the values:

   ```dotenv
   APP_NAME="Apna Finance"
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=base64:...                 # from the command above
   APP_URL=https://example.com
   APP_TIMEZONE=Asia/Kolkata
   APP_LOCALE=hi
   APP_FALLBACK_LOCALE=en
   LOG_CHANNEL=stack
   LOG_STACK=daily
   LOG_LEVEL=warning
   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=u123456789_apna
   DB_USERNAME=u123456789_apnauser
   DB_PASSWORD=...
   SESSION_DRIVER=database
   SESSION_LIFETIME=60
   SESSION_ENCRYPT=true
   SESSION_SECURE_COOKIE=true
   CACHE_STORE=database
   QUEUE_CONNECTION=sync
   MAIL_MAILER=log
   BACKUP_ENCRYPTION_KEY=...          # from the command above
   BACKUP_KEEP_LAST=14
   SMS_ENABLED=false
   WHATSAPP_ENABLED=false
   ```

   **Copy this `.env` to a safe offline place** (for example a USB drive kept at home). Without `APP_KEY` and `BACKUP_ENCRYPTION_KEY`, the encrypted documents and backups cannot be recovered.

6. **Point the website at the app.** Do this once, after the first deploy has created `current`:

   ```bash
   cd ~/domains/example.com
   mv public_html public_html.old          # keep Hostinger's default page, delete later
   ln -s ~/domains/example.com/apna-finance/current/public public_html
   ```

## GitHub repository setup

1. Push the project to a **private** GitHub repository. `.env`, backups and keys are already in `.gitignore`.
2. Settings → Secrets and variables → Actions → **Secrets**:

   | Secret | Example |
   |---|---|
   | `HOSTINGER_SSH_HOST` | `153.92.x.x` |
   | `HOSTINGER_SSH_PORT` | `65002` |
   | `HOSTINGER_SSH_USER` | `u123456789` |
   | `HOSTINGER_SSH_KEY` | contents of `hostinger_deploy` (private key) |
   | `HOSTINGER_APP_PATH` | `/home/u123456789/domains/example.com/apna-finance` |

3. Optional **variable** `HOSTINGER_PHP`: the PHP CLI path, if plain `php` is not 8.3+ (for example `/opt/alt/php84/usr/bin/php`).
4. Settings → Environments → create `production`. Optionally add *required reviewers*, so each deploy waits for your approval.

Workflows:
- `.github/workflows/ci.yml` runs tests on every push and pull request.
- `.github/workflows/deploy-hostinger.yml` runs on push to `main` or manually (*Actions → Deploy to Hostinger → Run workflow*). It deploys only if CI passes.

## First deploy

1. Push to `main`, or run the workflow manually, and wait for it to turn green.
2. Do step 6 above (the `public_html` symlink).
3. Create the owner login over SSH:

   ```bash
   cd ~/domains/example.com/apna-finance/current
   php artisan app:install --owner-name="Ramesh Prasad" --owner-email=owner@example.com
   # prints a generated password once — store it safely and change it after first login
   ```

   Do **not** use `--demo` on the live site.
4. Open `https://example.com`, log in, enable 2FA (Security), then fill in Settings, Partners and Capital.

## Cron (scheduler)

In hPanel → Advanced → **Cron Jobs**, add a custom job that runs **every minute** (`* * * * *`):

```
/usr/bin/php /home/u123456789/domains/example.com/apna-finance/current/artisan schedule:run >> /dev/null 2>&1
```

Use the PHP path from step 5 if it differs. This runs:
- `loans:daily` at 06:00: overdue and completed statuses, and in-app reminders.
- `backup:create --type=scheduled` at 23:30: an encrypted backup. The last 14 are kept.

## Backups on Hostinger

- **Automatic:** a nightly encrypted backup to `shared/storage/app/backups`, plus a backup before every deploy.
- **Download:** log in as owner → **Backup** → download. Keep weekly copies offline. Hostinger's own backups are a second layer, not a replacement.
- **Restore** (over SSH; this replaces the current data, and a safety backup is taken first):

  ```bash
  cd ~/domains/example.com/apna-finance/current
  php artisan backup:restore storage/app/backups/<file>.afbk --inspect
  php artisan backup:restore storage/app/backups/<file>.afbk --force
  ```

## Rollback

```bash
bash ~/domains/example.com/apna-finance/current/deploy/hostinger/rollback.sh ~/domains/example.com/apna-finance
```

This switches back to the previous release folder. It does not reverse database migrations. If a migration must be undone, restore that deploy's `pre-deploy` backup.

## Checklist before going live

- [ ] `APP_DEBUG=false`, `APP_ENV=production`, HTTPS forced, `SESSION_SECURE_COOKIE=true`
- [ ] Remote MySQL disabled; strong database password
- [ ] `.env` copied offline; `chmod 600` on the server
- [ ] Owner 2FA enabled; partner and staff accounts created with the correct roles
- [ ] Cron job added and confirmed (Activity log shows the daily status refresh)
- [ ] A backup downloaded and test-restored on a local copy
- [ ] Compliance limits set (Settings) and agreement templates reviewed by a lawyer before turning on real lending mode

## Notes and limits of shared hosting

- Hostinger has no Node.js build step, so assets are always built in GitHub Actions.
- If MySQL refuses `CREATE TRIGGER` (shared database users sometimes lack the privilege), the migration continues without triggers. The application-level guard still blocks every ledger edit and delete.
- Keep the 14-backup limit in mind: each backup is roughly the database plus documents. Watch disk and inode usage in hPanel.
- Uploads are limited to 5 MB per file by the app.
