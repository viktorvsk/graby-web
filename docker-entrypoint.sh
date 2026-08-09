#!/bin/sh
set -e

if [ ! -d /var/www/html/vendor ]; then
    echo "Error: Composer dependencies not found. Please ensure vendor directory exists."
    exit 1
fi

if [ ! -f /var/www/html/public/index.php ]; then
    echo "Error: Application entry point not found."
    exit 1
fi

if [ ! -f /etc/nginx/nginx.conf ]; then
    echo "Error: Nginx configuration not found."
    exit 1
fi

if [ ! -f /usr/local/etc/php-fpm.d/www.conf ]; then
    echo "Error: PHP-FPM configuration not found."
    exit 1
fi

# Runtime mounts used by read-only deployments start empty. Recreate the
# Nginx state tree without requiring writable host paths.
mkdir -p \
    /var/lib/nginx/logs \
    /var/lib/nginx/tmp/client_body \
    /var/lib/nginx/tmp/fastcgi \
    /var/lib/nginx/tmp/proxy \
    /var/lib/nginx/tmp/scgi \
    /var/lib/nginx/tmp/uwsgi
touch /var/lib/nginx/logs/error.log
chown -R nginx:nginx /var/lib/nginx
chown root:nginx /var/lib/nginx/logs/error.log
chmod 0664 /var/lib/nginx/logs/error.log

php-fpm -D

exec "$@"
