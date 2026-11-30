# Running and deploying Campora

## Local development

Requirements: PHP 8.3 (pdo_pgsql, intl, mbstring, redis), Composer, PostgreSQL 14+, Redis (optional locally), Node 22, Flutter (stable).

```bash
# API
cd services/api
cp .env.example .env            # set DB_PASSWORD; VIDEO_PROVIDER=fake works with no credentials
composer install
php artisan key:generate
php artisan migrate --seed       # roles, categories, launch universities (+ admin if CAMPORA_ADMIN_* set)
php artisan db:seed --class=DemoSeeder   # optional sample content (refuses in production)
php artisan serve                # http://localhost:8000
php artisan queue:work           # only if QUEUE_CONNECTION is not "sync"

# Web
cd apps/web && cp .env.example .env.local && npm install && npm run dev   # http://localhost:3000

# Mobile (Android emulator reaches your machine on 10.0.2.2)
cd apps/mobile && flutter pub get && flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000
```

Tests: `cd services/api && php artisan test` (PostgreSQL database `campora_test`, see `phpunit.xml`).

With `VIDEO_PROVIDER=fake`, uploads work end to end locally: the fake upload/tus endpoints accept the file, emit a
signed "ready" webhook and point playback at a public HLS test stream. They are never registered in production.

## Production (Vultr)

Step-by-step instructions, including every account to create: **[SETUP_GUIDE.md](SETUP_GUIDE.md)**.

What the scripts in `deploy/vultr/` do:

| Script | Purpose |
|---|---|
| `provision.sh` | One-time server setup on Ubuntu 24.04: Nginx, PHP 8.3-FPM, PostgreSQL, Redis (password), Node 22, Supervisor, Certbot (HTTPS), UFW firewall, fail2ban, the `campora` user, database, cron, sudo rules, backup passphrase |
| `deploy.sh` | Builds a new release in `releases/<timestamp>`, installs dependencies, migrates, caches config, builds the web app, switches `current` atomically, reloads PHP and restarts workers, health-checks, keeps 5 releases |
| `backup.sh` | Nightly (02:30): encrypted `pg_dump` + public media, verified, rotated (14 days), optional off-server copy via rclone. Student ID evidence is deliberately excluded |
| `restore-test.sh` | Monthly: restores the latest backup into a throwaway database and checks it |
| `nginx/*.conf`, `supervisor/*.conf` | Site configs (public API, internal API listener for the web app, web app) and long-running processes (2 queue workers, Next.js) |

Scheduled jobs (via one cron entry → `php artisan schedule:run`): feed scoring (10 min), scheduled publishing (1 min),
abandoned uploads (hourly), verification expiry and evidence purge (daily), deleted-account purge (daily), token pruning.

Rollback: `ln -sfn /var/www/campora/releases/<previous> /var/www/campora/current && sudo systemctl reload php8.3-fpm && sudo supervisorctl restart campora-web`
(migrations are additive; check before rolling back past a migration).
