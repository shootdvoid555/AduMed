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
RUN composer install --no-dev --no-scripts --optimize-autoloader

########################################
# Stage 2: build frontend assets
########################################
FROM node:20-slim AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

########################################
# Stage 3: PHP application
########################################
FROM php:8.4-cli AS app

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    unzip \
    git \
    tini \
    # pcntl lets queue:work enforce job timeouts and stop cleanly on SIGTERM;
    # without it a hung provider call blocks the worker indefinitely. It only
    # ever applies in CLI processes: the queue is never worked inside a web
    # request (see App\Support\QueueDrain\QueueDrainLauncher).
    && docker-php-ext-install pdo_pgsql pcntl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

RUN chmod -R a+rwX storage bootstrap/cache

COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 10000

# tini as PID 1 reaps orphaned processes — the detached queue:drain runs and
# the scheduler's runInBackground tasks — which `php artisan serve` as PID 1
# would leave as zombies, and passes SIGTERM on to the server.
ENTRYPOINT ["tini", "--", "docker-entrypoint.sh"]
