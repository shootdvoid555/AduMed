########################################
# Stage 1: composer dependencies
########################################
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
COPY database/ database/
# No --ignore-platform-reqs: it is what let a lock resolved against PHP 8.5 on
# a dev machine install into the 8.3 runtime below, where every Symfony 8
# package silently expected a PHP 8.4 builtin. composer.json pins
# config.platform.php to the runtime version, so this resolves and validates
# against exactly what stage 3 runs, whatever PHP the composer image ships.
RUN composer install --no-dev --no-scripts --optimize-autoloader \
    --ignore-platform-req=ext-gd --ignore-platform-req=ext-zip

########################################
# Stage 2: build frontend assets
########################################
FROM node:24-slim AS assets

WORKDIR /app

# --ignore-scripts mirrors .npmrc, which .dockerignore keeps out of the build
# context (and so out of the runtime image's `COPY . .`). Without it, npm ci
# would run every dependency's install scripts during the image build.
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts

COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

########################################
# Stage 3: PHP application
########################################
FROM php:8.4-cli AS app

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    tini \
    # pcntl lets queue:work enforce job timeouts and stop cleanly on SIGTERM;
    # without it a hung provider call blocks the worker indefinitely. It only
    # ever applies in CLI processes: the queue is never worked inside a web
    # request (see App\Support\QueueDrain\QueueDrainLauncher).
    # gd and zip back the PDF and Excel report exports (DomPDF, PhpSpreadsheet).
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql pcntl zip gd \
    && rm -rf /var/lib/apt/lists/*

# The base image ships no php.ini, so PHP's built-in defaults apply:
# display_errors on, which can print an early fatal error into the response.
# Use the production template; the conf.d files below still override it.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Code stays root-owned and read-only to the app; only the directories Laravel
# writes at runtime (logs, sessions, cache, compiled views, and the config and
# route caches the entrypoint builds) belong to the unprivileged runtime user.
# The php base image ships /var/www/html as www-data with mode 1777; reset it.
RUN chown root:root . && chmod 755 . \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R u=rwX,go=rX storage bootstrap/cache

COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini
COPY docker/php/security.ini /usr/local/etc/php/conf.d/security.ini

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 10000

USER www-data

# tini as PID 1 reaps orphaned processes — the detached queue:drain runs and
# the scheduler's runInBackground tasks — which `php artisan serve` as PID 1
# would leave as zombies, and passes SIGTERM on to the server.
ENTRYPOINT ["tini", "--", "docker-entrypoint.sh"]
