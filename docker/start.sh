#!/bin/sh
# Runs each time the hosting platform starts the app.
set -e
export PORT="${PORT:-10000}"
echo "Listen ${PORT}" > /etc/apache2/ports.conf

# APP_SECRET is any long random text; Laravel needs 32 bytes made from it.
if [ -z "$APP_KEY" ]; then
    [ -n "$APP_SECRET" ] || { echo "Set APP_SECRET first."; exit 1; }
    APP_KEY="base64:$(printf %s "$APP_SECRET" | php -r 'echo base64_encode(hash("sha256", stream_get_contents(STDIN), true));')"
    export APP_KEY
fi
export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"

php artisan package:discover --ansi
php artisan migrate --force
php artisan db:seed --force
php artisan kdtc:admin --if-missing --no-interaction || echo "Set ADMIN_PHONE and ADMIN_PASSWORD, then restart."
php artisan kdtc:storage-check || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
