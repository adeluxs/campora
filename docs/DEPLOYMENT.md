# Running and deploying Campora

## Local development

Requirements: PHP 8.3 (pdo_pgsql, intl, mbstring, redis), Composer, PostgreSQL 14+, Redis (optional locally), Node 22.

```bash
# API
cd services/api
cp .env.example .env            # set DB_PASSWORD; VIDEO_PROVIDER=fake works with no credentials
composer install                 # first time on a new machine: `composer update`, then commit composer.lock
php artisan key:generate
php artisan migrate --seed       # roles, categories, launch universities (+ admin if CAMPORA_ADMIN_* set)
php artisan db:seed --class=DemoSeeder   # optional sample creators, videos, events, a challenge (refuses in production)
php artisan serve                # http://localhost:8000

# Web
cd apps/web
cp .env.example .env.local
npm install
npm run dev                      # http://localhost:3000
```

Tests: `cd services/api && php artisan test` (uses the `campora_test` PostgreSQL database configured in `phpunit.xml`).

With `VIDEO_PROVIDER=fake`, the web upload flow works end to end locally: the fake upload URL accepts the file, emits a signed "ready" webhook and points playback at a public HLS test stream. The fake provider is refused when `APP_ENV=production`.

## Scheduled jobs

Add one cron entry on the server:

```
* * * * * cd /path/to/services/api && php artisan schedule:run >> /dev/null 2>&1
```

It runs: `feed:score` (every 10 min), `videos:publish-scheduled` (every minute), `videos:expire-uploads` (hourly), `verifications:expire` and `verifications:purge-evidence` (daily), `sanctum:prune-expired` (daily).

Queue: notifications and mail are queued when `QUEUE_CONNECTION=redis` or `database`. Run `php artisan queue:work --tries=3` under Supervisor on a VPS. On shared hosting without long-running processes, add a cron: `* * * * * php artisan queue:work --stop-when-empty --max-time=55`.

## Production hosting options

### Option A — cPanel / shared hosting (lowest cost to start)
- **API:** upload `services/api`, point the API subdomain's document root to `services/api/public`. Use cPanel's PostgreSQL databases if your host offers them (confirm this first; Campora uses PostgreSQL-specific SQL). If Redis is unavailable, set `CACHE_STORE=database` and `QUEUE_CONNECTION=database`; the `cache` and `jobs` tables are already part of the migrations.
- **Web:** use cPanel's "Setup Node.js App" (Passenger) if available: app root `apps/web`, startup `node_modules/next/dist/bin/next start`, after running `npm ci && npm run build`. If the host has no Node support, deploy the web app to a Node-capable host instead (see B) and keep the API on cPanel.
- Add the scheduler cron above.

### Option B — small VPS (e.g. an existing Vultr server)
- Nginx → PHP-FPM for the API, Nginx → `next start` (PM2 or systemd) for the web app, PostgreSQL and Redis on the same box to begin with.
- Supervisor for `queue:work`; cron for the scheduler.
- Nightly `pg_dump` to off-server storage, and test a restore before launch.

Either way: HTTPS everywhere, `APP_ENV=production`, `APP_DEBUG=false`, unique `APP_KEY`, and the private evidence disk on storage that is not web-accessible (for S3-compatible storage, set `PRIVATE_DISK_DRIVER=s3` and configure a **private** bucket).

## Video provider setup
1. Create a Cloudflare Stream or Mux account.
2. Set `VIDEO_PROVIDER` and that provider's credentials in `.env`.
3. Register the webhook URL `https://<api-domain>/api/v1/webhooks/video/<cloudflare|mux>` with the provider and copy its signing secret into `CLOUDFLARE_STREAM_WEBHOOK_SECRET` / `MUX_WEBHOOK_SECRET`.
4. Upload a test video from the web app on staging and confirm it reaches `published`.

## Before public launch
See `docs/SECURITY.md` and Phase 6 in `docs/MVP_ROADMAP.md`. In particular: commit a Packagist-resolved `composer.lock`, configure mail, add student-only email domains per campus, set `CAMPORA_ADMIN_*` once then remove it, complete the privacy/legal review (Nigeria Data Protection Act), and test backups.
