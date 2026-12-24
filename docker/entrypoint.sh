#!/bin/sh
# Prepares the app on start: environment, database (first run: demo data), storage link.
set -e
cd /srv/app/backend

if [ ! -f .env ]; then
  cp .env.example .env
fi
# Settings from docker-compose override .env.
for var in APP_URL DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD QUEUE_CONNECTION KIRI_API_KEY ANTHROPIC_API_KEY SCAN_PROVIDER RENDER_PYTHON AI_ENGINE_PYTHON APP_LOCALE; do
  eval "val=\${$var:-}"
  if [ -n "$val" ]; then
    if grep -q "^#\? *$var=" .env; then sed -i "s|^#\? *$var=.*|$var=$val|" .env; else echo "$var=$val" >> .env; fi
  fi
done
grep -q "^APP_KEY=base64" .env || php artisan key:generate --force

if [ "${ROLE:-app}" = "app" ]; then
  echo "Waiting for the database..."
  until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do sleep 2; done
  php artisan migrate --force
  # Demo stores and products the first time only.
  if [ "$(php artisan tinker --execute='echo \App\Models\Product::count();' 2>/dev/null | tail -1)" = "0" ]; then
    php artisan db:seed --force
  fi
  php artisan storage:link >/dev/null 2>&1 || true
  php artisan config:cache >/dev/null
else
  # Worker: wait until the app has migrated.
  until php artisan migrate:status >/dev/null 2>&1; do sleep 3; done
fi

exec "$@"
