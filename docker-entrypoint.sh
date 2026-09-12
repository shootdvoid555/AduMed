#!/bin/sh
set -e

php artisan config:cache
php artisan route:cache
php artisan migrate --force

# --no-reload is not optional here: `artisan serve` silently ignores
# PHP_CLI_SERVER_WORKERS without it (see Illuminate\Foundation\Console\
# ServeCommand::initialize) and falls back to a single-threaded server, which
# lets the queue drain at /internal/run-scheduled-tasks block every other
# request — including Render's /up health check. Watching for file changes is
# pointless in an immutable container anyway.
exec php artisan serve --no-reload --host 0.0.0.0 --port "${PORT:-10000}"
