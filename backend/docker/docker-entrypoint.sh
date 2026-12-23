#!/bin/sh
set -eu

PORT="${PORT:-10000}"

case "$PORT" in
    ''|*[!0-9]*)
        printf 'ERROR: PORT must be a numeric TCP port, got "%s"\n' "$PORT" >&2
        exit 1
        ;;
esac

if [ "$PORT" -lt 1 ] || [ "$PORT" -gt 65535 ]; then
    printf 'ERROR: PORT must be between 1 and 65535, got "%s"\n' "$PORT" >&2
    exit 1
fi

# Ensure Nginx non-root temporary directories exist under /tmp
mkdir -p \
    /tmp/nginx/client_body \
    /tmp/nginx/proxy \
    /tmp/nginx/fastcgi \
    /tmp/nginx/uwsgi \
    /tmp/nginx/scgi

# Ensure Laravel writable runtime directories exist
mkdir -p \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/testing \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Generate runtime Nginx config bound to Render's $PORT
sed "s/__PORT__/${PORT}/g" /etc/nginx/resotel-nginx.conf.template > /tmp/nginx.conf

# Fail fast if Nginx or PHP-FPM configuration is invalid
/usr/sbin/nginx -e /dev/stderr -t -c /tmp/nginx.conf
/usr/local/sbin/php-fpm -t

# Cache Laravel config, routes, views, and events using runtime environment variables
php /var/www/html/artisan optimize --no-interaction

# Exec supervisord as PID 1 so SIGTERM is forwarded cleanly to Nginx and PHP-FPM
exec /usr/bin/supervisord -c /etc/supervisor/supervisord.conf
