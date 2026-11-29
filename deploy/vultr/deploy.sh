#!/usr/bin/env bash
# Deploy a new release. Run as the campora user:  ./deploy.sh [branch]
# Builds into releases/<timestamp>, runs migrations, then switches the `current` symlink atomically.
# Shared files: shared/api.env (Laravel .env), shared/web.env (Next.js env), shared/storage/.
set -euo pipefail

BRANCH=${1:-main}
REPO=${CAMPORA_REPO:-https://github.com/adeluxs/campora.git}
APP_DIR=/var/www/campora
RELEASE="$APP_DIR/releases/$(date -u +%Y%m%d%H%M%S)"
KEEP=5

[ "$(whoami)" = "campora" ] || { echo "Run as the campora user: sudo -u campora ./deploy.sh"; exit 1; }
[ -f "$APP_DIR/shared/api.env" ] || { echo "Missing $APP_DIR/shared/api.env — copy services/api/.env.example there and fill it in."; exit 1; }
[ -f "$APP_DIR/shared/web.env" ] || { echo "Missing $APP_DIR/shared/web.env — copy apps/web/.env.example there and fill it in."; exit 1; }

echo "→ Fetching $BRANCH"
git clone --depth 1 --branch "$BRANCH" "$REPO" "$RELEASE"

echo "→ API"
cd "$RELEASE/services/api"
ln -s "$APP_DIR/shared/api.env" .env
rm -rf storage && ln -s "$APP_DIR/shared/storage" storage
php artisan storage:link --quiet   # public/storage -> shared media (self-hosted videos, thumbnails)
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

echo "→ Web"
cd "$RELEASE/apps/web"
ln -s "$APP_DIR/shared/web.env" .env.production
npm ci --no-audit --no-fund
npm run build

echo "→ Switching release"
ln -sfn "$RELEASE" "$APP_DIR/current.tmp" && mv -Tf "$APP_DIR/current.tmp" "$APP_DIR/current"
sudo /usr/bin/systemctl reload php8.3-fpm
cd "$APP_DIR/current/services/api" && php artisan queue:restart
sudo /usr/bin/supervisorctl restart campora-web
sudo /usr/bin/supervisorctl restart campora-video || true

echo "→ Health check"
sleep 3
API_URL=$(grep '^APP_URL=' "$APP_DIR/shared/api.env" | cut -d= -f2-)
if curl -fsS --max-time 10 "$API_URL/api/v1/health" >/dev/null; then echo "API healthy"; else echo "WARNING: API health check failed ($API_URL)"; fi

echo "→ Cleaning old releases"
ls -1dt "$APP_DIR"/releases/* | tail -n +$((KEEP + 1)) | xargs -r rm -rf
echo "Deployed $(basename "$RELEASE")"
