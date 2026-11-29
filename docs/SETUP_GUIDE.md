# Campora — accounts and launch setup (step by step)

Everything in the code is ready for these services; each step below is something only the account owner can do.
Do them in this order. Each step ends with a command that proves it works.

You will put secrets in two files on the server, never in git:
- `/var/www/campora/shared/api.env` — copy of `services/api/.env.example`
- `/var/www/campora/shared/web.env` — copy of `apps/web/.env.example`

---

## 1. Server (Vultr) — about 30 minutes

1. **Create the server.** Vultr → Deploy → Cloud Compute → Ubuntu 24.04 LTS. Size: 2 vCPU / 4 GB for staging; **4 vCPU / 8 GB for launch**, with enough disk for videos (see section 2 and `docs/TEST_REPORT.md`). Region: closest to Nigeria that Vultr offers (e.g. Johannesburg). Add your SSH key. Enable automatic backups in Vultr too (belt and braces).
2. **DNS.** At your domain registrar add two A records pointing at the server IP: `api.yourdomain` and `yourdomain` (or `app.yourdomain`). Wait until `ping api.yourdomain` shows the server IP.
3. **Provision** (as root on the server):
   ```bash
   git clone https://github.com/adeluxs/campora.git /root/campora
   bash /root/campora/deploy/vultr/provision.sh api.yourdomain yourdomain you@email.com
   ```
   It installs everything, creates the database, enables HTTPS and prints where the generated passwords are.
   **Copy the backup passphrase from `/etc/campora/backup.env` into your password manager now** — without it, backups cannot be restored.
4. **Configure the API**: `cp /root/campora/services/api/.env.example /var/www/campora/shared/api.env`, then edit it:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api.yourdomain`, `FRONTEND_URL=https://yourdomain`, `CORS_ALLOWED_ORIGINS=https://yourdomain`
   - `DB_PASSWORD` and `REDIS_PASSWORD` from `/etc/campora/db.env`; `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`
   - `APP_KEY`: run `php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"` and paste the result
   - `CAMPORA_ADMIN_EMAIL` / `CAMPORA_ADMIN_PASSWORD` for the first admin (remove them after the first deploy)
5. **Configure the web app**: `cp /root/campora/apps/web/.env.example /var/www/campora/shared/web.env` and set
   `CAMPORA_API_URL=http://127.0.0.1:8081` (internal, keeps real visitor IPs for rate limiting) and `NEXT_PUBLIC_SITE_URL=https://yourdomain`, plus the `NEXT_PUBLIC_SUPPORT_EMAIL` / `PRIVACY_EMAIL` / `SAFETY_EMAIL` / `OPERATOR_*` values shown on the legal pages.
6. `chown campora:campora /var/www/campora/shared/*.env && chmod 600 /var/www/campora/shared/*.env`
7. **Deploy**: `sudo -u campora bash /root/campora/deploy/vultr/deploy.sh main` (for staging, deploy the branch name instead of `main`).
8. **Seed once**: `cd /var/www/campora/current/services/api && sudo -u campora php artisan db:seed --force` — creates roles, categories, the 6 launch campuses and your admin. Then delete `CAMPORA_ADMIN_*` from `api.env` and run `php artisan config:cache`.

✅ Check: open `https://api.yourdomain/api/v1/health` (should say `"status":"ok"`) and `https://yourdomain`, then log in at `https://yourdomain/admin`.

## 2. Video — on your own server (default)

Nothing to sign up for. With `VIDEO_PROVIDER=local` (the default) videos are uploaded to your Vultr server in resumable
5 MB chunks, converted by ffmpeg into two qualities (360p for weak data, 720p) plus a thumbnail, and served by Nginx.
`provision.sh` already installs ffmpeg and a dedicated low-priority conversion worker (`campora-video`).

What to watch (numbers from `docs/TEST_REPORT.md`):
- **CPU:** a 1-minute 1080p phone video takes about 25 seconds to convert on 2 vCPUs (one at a time, low priority).
- **Disk:** each published minute of video uses about 16 MB (both qualities). 1,000 one-minute videos ≈ 16 GB.
  New uploads pause automatically if free disk drops below `VIDEO_MIN_FREE_DISK_GB` (default 3 GB).
- **Bandwidth:** each minute watched is about 4.5 MB (low) to 12 MB (high). 100,000 minutes watched a month
  ≈ 0.5–1.2 TB. Compare with your Vultr plan's monthly transfer allowance (Vultr dashboard → server → Usage).

✅ Check: after deploying, upload a video from the web app; within a minute it should play in the feed.
`tail -f /var/log/campora/video.log` shows conversions.

**Moving to Cloudflare Stream or Mux later** (when bandwidth or disk gets expensive): create the account, set
`VIDEO_PROVIDER=cloudflare` (or `mux`) with its keys, run `php artisan campora:video-check --register-webhook`.
New uploads go to the service; videos already converted keep playing from your server.

## 3. Email — Brevo

1. Create a Brevo account. **Senders, Domains & Dedicated IPs → Domains → Add a domain** and add the DNS records it gives you (DKIM, DMARC) so mail doesn't land in spam.
2. **SMTP & API → SMTP** → create an SMTP key. Note the SMTP login shown there.
3. In `api.env`: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp-relay.brevo.com`, `MAIL_PORT=587`, `MAIL_SCHEME=smtp`, `MAIL_USERNAME=<SMTP login>`, `MAIL_PASSWORD=<SMTP key>`, `MAIL_FROM_ADDRESS=no-reply@yourdomain` (must be on the verified domain).
4. `php artisan config:cache && sudo supervisorctl restart campora-queue:*` (codes are sent by the queue worker).

✅ Check: `php artisan campora:mail-test you@email.com` — the email should arrive (check spam the first time). The free plan's daily limit is enough for a pilot; upgrade before public launch.

## 4. Push notifications — Firebase

1. console.firebase.google.com → **Add project** “Campora”.
2. **Add app → Android**, package name `com.swiftmynd.campora`. Download `google-services.json` and keep it safe (not committed). From it you need: `api_key[0].current_key`, `client[0].client_info.mobilesdk_app_id`, `project_info.project_number`, `project_info.project_id`.
3. Build the app with them:
   ```bash
   flutter build apk --release --dart-define=API_BASE_URL=https://api.yourdomain --dart-define=SITE_URL=https://yourdomain \
     --dart-define=FIREBASE_API_KEY=… --dart-define=FIREBASE_APP_ID=… --dart-define=FIREBASE_SENDER_ID=<project_number> \
     --dart-define=FIREBASE_PROJECT_ID=…
   ```
4. **Project settings → Service accounts → Generate new private key.** Upload the JSON to the server at `/etc/campora/firebase.json`, `chown campora /etc/campora/firebase.json && chmod 600 …`.
5. In `api.env`: `FCM_CREDENTIALS=/etc/campora/firebase.json`, `FCM_PROJECT_ID=<project id>`; `php artisan config:cache`; restart the queue workers.

✅ Check: log into the app on a phone (it asks for notification permission), then `php artisan campora:push-test <your username>`.

## 5. Google sign-in (optional)

The API supports Google sign-in (`POST /auth/google`); the app buttons are not added yet. When you want it:
Google Cloud Console (same project as Firebase) → **APIs & Services → Credentials → Create OAuth client ID** — one *Android* client (package `com.swiftmynd.campora` + your signing key's SHA-1) and one *Web* client. Put all client IDs comma-separated in `GOOGLE_CLIENT_IDS`.

## 6. Error monitoring and uptime

1. **Sentry**: create a free account → new project → *Laravel*. Put the DSN in `SENTRY_LARAVEL_DSN`, `php artisan config:cache`. Check: `php artisan sentry:test`.
2. **Uptime**: create a free monitor at UptimeRobot or Better Stack for `https://api.yourdomain/api/v1/health` (keyword `"status":"ok"`, every 1–5 minutes) and `https://yourdomain`. Add your phone/WhatsApp/email for alerts.

## 7. Backups — off-server copy

Nightly encrypted backups already run at 02:30 into `/var/backups/campora` and a restore test runs on the 1st of each month.
To keep a copy off the server (recommended): create a Cloudflare R2 or Backblaze B2 bucket, `apt install rclone`, run `sudo -u campora rclone config` to add it as a remote (e.g. `r2`), then set `RCLONE_REMOTE=r2:campora-backups` in `/etc/campora/backup.env`.

✅ Check: `sudo -u campora /var/www/campora/current/deploy/vultr/backup.sh` then `…/restore-test.sh` → “restore ok”.

## 8. Student email domains (per campus)

For each campus, find out whether students get addresses on a **separate** domain from staff (ask the ICT unit or 3–5 current students in different faculties). Only if students alone use it, add it in **Admin → Universities → Edit → Student-only email domains**. If staff and students share one domain, leave it empty — those students verify with their ID card instead. Record who confirmed it and when.

## 9. Before public launch

- Fill in the company details on the legal pages (`NEXT_PUBLIC_OPERATOR_*`, contact emails) and have a Nigerian lawyer review the Terms, Privacy Policy and the actions in `docs/PRIVACY_REVIEW_NDPA.md`.
- Create a release keystore for the Android app (`android/key.properties`, never committed) and use the `flutter-play-release` checklist for the Play Store listing.
- Walk through `docs/SECURITY_REVIEW.md` “before launch” items.
