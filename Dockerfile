FROM composer:2.7 AS composer-stage

WORKDIR /app

COPY composer.json composer.lock* ./

RUN composer install \
    --no-dev \
    --no-scripts \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --ignore-platform-reqs

FROM php:8.2-fpm-alpine AS production

ARG GRABY_WEB_VERSION=dev
ENV GRABY_WEB_VERSION=${GRABY_WEB_VERSION}

RUN apk add --no-cache \
    nginx \
    curl \
    wget \
    libxml2 \
    libzip \
    oniguruma \
    libxml2-dev \
    libzip-dev \
    oniguruma-dev \
    && docker-php-ext-install -j$(nproc) \
    dom \
    xml \
    mbstring \
    zip \
    opcache \
    && apk del \
    libxml2-dev \
    libzip-dev \
    oniguruma-dev

COPY --from=composer-stage /app/vendor /var/www/html/vendor

WORKDIR /var/www/html

COPY --chown=nginx:nginx . .

RUN mkdir -p /var/log/nginx /var/cache/nginx /var/run \
    && chown -R nginx:nginx /var/www/html \
    && chown -R nginx:nginx /var/log/nginx \
    && chown -R nginx:nginx /var/cache/nginx \
    && chown -R nginx:nginx /var/run

COPY nginx.conf /etc/nginx/nginx.conf
COPY php-fpm.conf /usr/local/etc/php-fpm.d/www.conf
COPY php.ini /usr/local/etc/php/php.ini

EXPOSE 80

COPY docker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["nginx", "-g", "daemon off;"]
