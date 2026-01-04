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

php-fpm -D

exec "$@"


