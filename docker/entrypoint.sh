#!/bin/sh
set -e
cd /var/www/html

export PORT="${PORT:-10000}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf

if [ -z "$APP_KEY" ]; then
  export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
  echo "WARNING: APP_KEY is not set. A temporary key was generated; set APP_KEY in Render."
fi

php artisan config:clear >/dev/null 2>&1 || true
until php artisan migrate --force; do
  echo "Database not ready, retrying in 5 seconds..."; sleep 5
done
php artisan db:seed --force
if [ -n "$RESET_ADMIN_PASSWORD" ]; then
  php artisan admin:reset "$RESET_ADMIN_PASSWORD" || true
fi
php artisan config:cache
chown -R www-data:www-data storage bootstrap/cache

# SMS sender: runs next to the web server and restarts itself if it stops.
( while true; do
    su -s /bin/sh www-data -c "php artisan queue:work --sleep=3 --tries=1 --max-time=3600"
    sleep 2
  done ) &

# Releases tickets of online bookings that were not paid in time (once a minute).
( while true; do
    su -s /bin/sh www-data -c "php artisan bookings:expire" || true
    sleep 60
  done ) &

exec apache2-foreground
