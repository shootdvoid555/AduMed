#!/bin/sh
set -e

# render.yaml declares these as `sync: false`, meaning the blueprint deliberately
# leaves them blank for manual entry in the dashboard. When that step is skipped,
# Laravel falls back to the stock defaults in config/database.php (127.0.0.1:5432,
# user root) and the first sign of trouble is a 40-frame PDO stack trace out of
# `migrate` that names neither the missing variable nor the dashboard.
# This has to run before config:cache: that step bakes the fallback into
# bootstrap/cache/config.php, after which migrate never re-reads the environment.
for var in APP_KEY DATABASE_URL; do
    if [ -z "$(printenv "$var" || true)" ]; then
        echo "FATAL: $var is not set. Add it under Settings > Environment for this" >&2
        echo "service in the Render dashboard and redeploy (see render.yaml)." >&2
        exit 1
    fi
done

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
