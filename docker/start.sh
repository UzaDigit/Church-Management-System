#!/bin/sh
# Runs each time the hosting platform starts the app.
set -e
export PORT="${PORT:-10000}"
# The world reaches realtime/server.js, which passes pages on to Apache and keeps the chat live. Apache itself is only for this machine.
export APP_PORT=8081 REALTIME_PORT=8090
[ "$PORT" != "$APP_PORT" ] && [ "$PORT" != "$REALTIME_PORT" ] || { export APP_PORT=8181 REALTIME_PORT=8190; }
echo "Listen 127.0.0.1:${APP_PORT}" > /etc/apache2/ports.conf
export REALTIME_URL="http://127.0.0.1:${REALTIME_PORT}"
REALTIME_KEY="$(php -r 'echo bin2hex(random_bytes(24));')"; export REALTIME_KEY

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
# Started again if it ever stops.
( while true; do setpriv --reuid=www-data --regid=www-data --clear-groups node --max-old-space-size=96 realtime/server.js || true; echo "realtime stopped, starting again"; sleep 1; done ) &
exec apache2-foreground
