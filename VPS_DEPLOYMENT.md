# VPS deployment (Ubuntu 24.04)

For a VPS you control (Hostinger KVM, DigitalOcean, and similar). Two options:
- **A. Native:** Nginx, PHP-FPM and MySQL on the host. This is the recommended option.
- **B. Docker Compose:** uses `Dockerfile` and `docker-compose.yml` from this repository.

In both, MySQL listens on **127.0.0.1 only** and only ports 22, 80 and 443 are open.

> Do not deploy publicly during development. Turn on real lending mode only after legal review.

## A. Native install

### 1. Base system and firewall

```bash
sudo apt update && sudo apt -y upgrade
sudo adduser --disabled-password apna && sudo usermod -aG www-data apna
sudo ufw default deny incoming && sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
sudo timedatectl set-timezone Asia/Kolkata
```

In `/etc/ssh/sshd_config`, set `PasswordAuthentication no` and `PermitRootLogin no`, then `sudo systemctl restart ssh`.

### 2. Packages

```bash
sudo add-apt-repository -y ppa:ondrej/php
sudo apt install -y nginx mysql-server unzip git \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-bcmath php8.4-gd php8.4-zip php8.4-intl php8.4-xml php8.4-curl php8.4-opcache
curl -sS https://getcomposer.org/installer | sudo php -- --install-dir=/usr/local/bin --filename=composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo bash - && sudo apt install -y nodejs
```

### 3. MySQL (localhost only)

```bash
sudo mysql_secure_installation
sudo cp docker/mysql/my.cnf /etc/mysql/mysql.conf.d/zz-apna.cnf     # utf8mb4, IST, strict mode, triggers
echo -e "[mysqld]\nbind-address = 127.0.0.1\nmysqlx-bind-address = 127.0.0.1" | sudo tee /etc/mysql/mysql.conf.d/zz-bind.cnf
sudo systemctl restart mysql
sudo mysql -e "CREATE DATABASE apna_finance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'apna'@'localhost' IDENTIFIED BY 'CHANGE-ME-long-random';
  GRANT ALL PRIVILEGES ON apna_finance.* TO 'apna'@'localhost'; FLUSH PRIVILEGES;"
sudo ss -ltnp | grep 3306        # must show 127.0.0.1:3306 only
```

### 4. Application

```bash
sudo mkdir -p /var/www/apna-finance && sudo chown apna:www-data /var/www/apna-finance
sudo -u apna git clone <your-private-repo> /var/www/apna-finance
cd /var/www/apna-finance
sudo -u apna cp .env.example .env
# edit .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://your-domain,
#            DB_USERNAME=apna, DB_PASSWORD=..., SESSION_SECURE_COOKIE=true, LOG_LEVEL=warning
sudo -u apna composer install --no-dev --optimize-autoloader
sudo -u apna php artisan key:generate
sudo -u apna sh -c 'echo "BACKUP_ENCRYPTION_KEY=$(php -r "echo base64_encode(random_bytes(32));")" >> .env'
sudo -u apna npm ci && sudo -u apna npm run build && rm -rf node_modules
sudo -u apna php artisan app:install --owner-name="Owner" --owner-email=owner@example.com
sudo -u apna php artisan optimize
sudo chown -R apna:www-data storage bootstrap/cache && sudo chmod -R ug+rwX storage bootstrap/cache
chmod 600 .env
```

Copy `.env` to an offline place. It contains the keys needed to read documents and backups.

### 5. PHP-FPM and Nginx

Use `/etc/php/8.4/fpm/conf.d/99-apna.ini` (it mirrors `docker/php/php.ini`):

```ini
expose_php = Off
memory_limit = 256M
upload_max_filesize = 6M
post_max_size = 8M
date.timezone = Asia/Kolkata
opcache.validate_timestamps = 0
```

Create `/etc/nginx/sites-available/apna-finance`. Start from `docker/nginx/default.conf` and change:
- `root /var/www/apna-finance/public;`
- `fastcgi_pass unix:/run/php/php8.4-fpm.sock;`
- `server_name your-domain;`

Then enable it and add TLS:

```bash
sudo ln -s /etc/nginx/sites-available/apna-finance /etc/nginx/sites-enabled/ && sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx php8.4-fpm
sudo apt install -y certbot python3-certbot-nginx && sudo certbot --nginx -d your-domain
```

The config serves only `public/`, denies dotfiles and `*.afbk`, `*.sql`, `*.env`, `*.log` and `*.bin`, and blocks every PHP file except `index.php`.

### 6. Scheduler

```bash
sudo -u apna crontab -e
* * * * * cd /var/www/apna-finance && php artisan schedule:run >> /dev/null 2>&1
```

### 7. Offsite backups

The nightly encrypted backup lands in `storage/app/backups`. Copy it off the server, for example with a pull from your office PC or a second server:

```bash
rsync -az apna@your-vps:/var/www/apna-finance/storage/app/backups/ ~/apna-backups/
```

Restore: `php artisan backup:restore <file> --inspect`, then `--force` (a safety backup is taken first).

### 8. Updates

```bash
cd /var/www/apna-finance
sudo -u apna php artisan backup:create --type=pre-deploy
sudo -u apna php artisan down
sudo -u apna git pull && sudo -u apna composer install --no-dev --optimize-autoloader
sudo -u apna npm ci && sudo -u apna npm run build && rm -rf node_modules
sudo -u apna php artisan migrate --force && sudo -u apna php artisan optimize
sudo -u apna php artisan up && sudo systemctl reload php8.4-fpm
```

For automated deploys to a VPS, the Hostinger workflow (`.github/workflows/deploy-hostinger.yml` with `deploy/hostinger/remote-deploy.sh`) works unchanged:
- Set `HOSTINGER_SSH_PORT=22`.
- Set the app path to `/var/www/apna-finance`.
- Point Nginx `root` at `/var/www/apna-finance/current/public`.

## B. Docker Compose on a VPS

```bash
cp .env.docker.example .env.docker   # APP_URL=https://your-domain, SESSION_SECURE_COOKIE=true, strong passwords
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker exec app php artisan app:install --owner-name="Owner" --owner-email=owner@example.com
```

The stack listens on `127.0.0.1:8000` only. Put the host's Nginx (with certbot TLS) in front of it with `proxy_pass http://127.0.0.1:8000;`. MySQL publishes no port at all.

Back up with `docker compose exec app php artisan backup:create`. The files are in the `storage` volume.

## Hardening checklist

- [ ] SSH keys only; root login disabled; `ufw` allows 22, 80 and 443 only
- [ ] `ss -ltnp` shows MySQL on 127.0.0.1 only
- [ ] `APP_DEBUG=false`; HTTPS; `SESSION_SECURE_COOKIE=true`
- [ ] `.env` mode 600, with an offline copy
- [ ] Unattended security upgrades: `sudo apt install unattended-upgrades`
- [ ] Owner 2FA on; backups downloaded and test-restored regularly
