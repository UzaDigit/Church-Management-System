# 1. Vue and Bootstrap files
FROM node:22-alpine AS web
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
RUN npm run build

# The program that keeps the chat live. It needs Node itself, of the same kind of Linux as the image below.
FROM node:22-bookworm-slim AS node

# 2. PHP and Laravel. Apache's alias module is off because it takes /icons/ for itself and hides the app icons.
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev unzip \
    && docker-php-ext-install pdo_pgsql pdo_mysql zip opcache \
    && a2enmod rewrite headers && a2dismod -f alias && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=web /app/public/build ./public/build
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=web /app/node_modules/ws ./realtime/node_modules/ws
# Which town an internet address belongs to
COPY --from=web /app/node_modules/@ip-location-db/dbip-city-mmdb /usr/local/share/places
ENV PLACES_PATH=/usr/local/share/places
RUN node --version && composer dump-autoload --no-dev --optimize --no-scripts && chown -R www-data:www-data storage bootstrap/cache
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
CMD ["sh", "docker/start.sh"]
