#!/bin/sh
# Prepares the app on every start: folders, database tables, caches. Then runs the services.
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
  echo "APP_KEY is missing. Run ./install.sh (or copy .env.production.example to .env and fill it in)." >&2
  exit 1
fi

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

php artisan config:clear >/dev/null 2>&1 || true

# Wait for the database, then create or update the tables. Safe to repeat.
i=0
until php artisan migrate --force --no-interaction; do
  i=$((i + 1))
  if [ "$i" -ge 30 ]; then
    echo "The database did not become ready in time." >&2
    exit 1
  fi
  echo "Waiting for the database ($i/30)..."
  sleep 3
done

php artisan db:seed --force --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
