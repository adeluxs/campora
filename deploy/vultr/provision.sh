#!/usr/bin/env bash
# One-time server setup for Campora on Ubuntu 24.04 (Vultr). Run as root:
#   sudo bash provision.sh api.campora.app campora.app you@example.com
# Installs Nginx, PHP 8.3-FPM, PostgreSQL 16, Redis, Node 22, Supervisor, Certbot and a firewall,
# creates the "campora" user, database and directories. Safe to re-run.
set -euo pipefail

API_DOMAIN=${1:?usage: provision.sh API_DOMAIN WEB_DOMAIN LETSENCRYPT_EMAIL}
WEB_DOMAIN=${2:?usage: provision.sh API_DOMAIN WEB_DOMAIN LETSENCRYPT_EMAIL}
LE_EMAIL=${3:?usage: provision.sh API_DOMAIN WEB_DOMAIN LETSENCRYPT_EMAIL}
APP_DIR=/var/www/campora
HERE="$(cd "$(dirname "$0")" && pwd)"

[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)."; exit 1; }
. /etc/os-release
[ "$VERSION_ID" = "24.04" ] || echo "Warning: tested on Ubuntu 24.04; you have $PRETTY_NAME."

export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y ca-certificates curl gnupg unzip git ufw fail2ban nginx supervisor redis-server \
  postgresql postgresql-contrib certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-redis php8.3-intl php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-bcmath php8.3-gd php8.3-opcache ffmpeg

# Node 22 (NodeSource) for the Next.js web app.
if ! command -v node >/dev/null || ! node -v | grep -q '^v22'; then
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
  apt-get install -y nodejs
fi

# Composer
if ! command -v composer >/dev/null; then
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
fi

# App user and directories (releases/, shared/, current -> releases/<id>)
id campora >/dev/null 2>&1 || useradd --create-home --shell /bin/bash campora
usermod -aG www-data campora
mkdir -p "$APP_DIR"/{releases,shared/storage,shared/web} /var/backups/campora /var/log/campora /etc/campora
mkdir -p "$APP_DIR"/shared/storage/{app/public/videos,app/uploads,app/private-evidence,framework/{cache,sessions,views},logs}
chown -R campora:www-data "$APP_DIR" /var/log/campora
chmod 700 "$APP_DIR"/shared/storage/app/private-evidence "$APP_DIR"/shared/storage/app/uploads
chown campora:campora /var/backups/campora && chmod 700 /var/backups/campora

# PostgreSQL database with a generated password (stored root-only in /etc/campora/db.env).
if [ ! -f /etc/campora/db.env ]; then
  DB_PASS=$(openssl rand -hex 24)
  sudo -u postgres psql -v ON_ERROR_STOP=1 <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'campora') THEN
    CREATE ROLE campora LOGIN PASSWORD '${DB_PASS}';
  END IF;
END \$\$;
SQL
  sudo -u postgres psql -tc "SELECT 1 FROM pg_database WHERE datname='campora'" | grep -q 1 || sudo -u postgres createdb -O campora campora
  # CREATEDB lets the monthly restore test build a throwaway database.
  sudo -u postgres psql -c "ALTER ROLE campora CREATEDB"
  printf 'DB_DATABASE=campora\nDB_USERNAME=campora\nDB_PASSWORD=%s\n' "$DB_PASS" > /etc/campora/db.env
  chmod 600 /etc/campora/db.env
fi

# Redis: local only, with a password.
if ! grep -q '^requirepass' /etc/redis/redis.conf; then
  REDIS_PASS=$(openssl rand -hex 24)
  sed -i 's/^# *requirepass .*/requirepass '"$REDIS_PASS"'/' /etc/redis/redis.conf
  grep -q '^requirepass' /etc/redis/redis.conf || echo "requirepass $REDIS_PASS" >> /etc/redis/redis.conf
  printf 'REDIS_PASSWORD=%s\n' "$REDIS_PASS" >> /etc/campora/db.env
  systemctl restart redis-server
fi

# PHP-FPM tuning for a small VPS.
FPM=/etc/php/8.3/fpm/pool.d/www.conf
sed -i 's/^pm.max_children = .*/pm.max_children = 20/; s/^;*pm.max_requests = .*/pm.max_requests = 500/' "$FPM"
cat > /etc/php/8.3/fpm/conf.d/90-campora.ini <<'INI'
upload_max_filesize = 12M
post_max_size = 12M
memory_limit = 256M
expose_php = Off
opcache.enable = 1
opcache.validate_timestamps = 0
opcache.memory_consumption = 128
INI
systemctl restart php8.3-fpm

# Nginx sites
sed "s/__API_DOMAIN__/$API_DOMAIN/g" "$HERE/nginx/campora-api.conf" > /etc/nginx/sites-available/campora-api.conf
sed "s/__WEB_DOMAIN__/$WEB_DOMAIN/g" "$HERE/nginx/campora-web.conf" > /etc/nginx/sites-available/campora-web.conf
ln -sf /etc/nginx/sites-available/campora-api.conf /etc/nginx/sites-enabled/
ln -sf /etc/nginx/sites-available/campora-web.conf /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

# Supervisor: queue workers + Next.js
cp "$HERE/supervisor/campora-queue.conf" "$HERE/supervisor/campora-web.conf" /etc/supervisor/conf.d/
supervisorctl reread && supervisorctl update || true

# Let the deploy script reload services without a password (only these exact commands).
cat > /etc/sudoers.d/campora <<'SUDO'
campora ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm, /usr/bin/supervisorctl restart campora-web, /usr/bin/supervisorctl restart campora-video
SUDO
chmod 440 /etc/sudoers.d/campora
visudo -cf /etc/sudoers.d/campora

# Backup settings (fill in BACKUP_PASSPHRASE before the first nightly run).
if [ ! -f /etc/campora/backup.env ]; then
  printf 'BACKUP_PASSPHRASE=%s\nKEEP_DAYS=14\n# RCLONE_REMOTE=r2:campora-backups\n' "$(openssl rand -base64 33)" > /etc/campora/backup.env
  chown campora:campora /etc/campora/backup.env && chmod 600 /etc/campora/backup.env
  echo "Generated a backup passphrase in /etc/campora/backup.env — COPY IT to your password manager now."
fi

# Cron: Laravel scheduler, nightly backup, monthly restore test
cat > /etc/cron.d/campora <<CRON
* * * * * campora cd $APP_DIR/current/services/api && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * campora $APP_DIR/current/deploy/vultr/backup.sh >> /var/log/campora/backup.log 2>&1
0 4 1 * * campora $APP_DIR/current/deploy/vultr/restore-test.sh >> /var/log/campora/restore-test.log 2>&1
CRON
chmod 644 /etc/cron.d/campora

# Firewall: SSH, HTTP, HTTPS only. Postgres and Redis stay on localhost.
ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw --force enable
systemctl enable --now fail2ban

# HTTPS (DNS A records for both domains must already point at this server).
certbot --nginx --non-interactive --agree-tos -m "$LE_EMAIL" -d "$API_DOMAIN" -d "$WEB_DOMAIN" --redirect || \
  echo "Certbot failed — check DNS, then run: certbot --nginx -d $API_DOMAIN -d $WEB_DOMAIN"

echo
echo "Done. Next: as the campora user, run deploy.sh (see docs/DEPLOYMENT.md)."
echo "Database and Redis passwords are in /etc/campora/db.env (root only)."
