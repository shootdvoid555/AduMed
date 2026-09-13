#!/bin/sh
set -e

# render.yaml declares these as `sync: false`, meaning the blueprint deliberately
# leaves them blank for manual entry in the dashboard. When that step is skipped,
# Laravel falls back to the stock defaults in config/database.php (127.0.0.1:5432,
# user root) and the first sign of trouble is a 40-frame PDO stack trace out of
# `migrate` that names neither the missing variable nor the dashboard.
# This has to run before config:cache: that step bakes the fallback into
# bootstrap/cache/config.php, after which migrate never re-reads the environment.
# DB_CONNECTION is in this list for a quieter reason than the other two. The
# image ships without a .env (see .dockerignore), so an unset DB_CONNECTION
# falls back to the framework default of sqlite — at which point DATABASE_URL
# is simply never read, migrate cheerfully creates database/database.sqlite
# inside the container, and the app serves perfectly well against a blank
# database that vanishes on the next deploy. Failing here is far better than
# discovering that from a patient's missing records.
#
# Known way to trip this that is nobody's mistake: a blueprint sync that
# *creates* a new service. Render only prompts for `sync: false` variables
# during the initial Blueprint creation flow and ignores them on later syncs,
# so a service created by a subsequent sync starts with APP_KEY and
# DATABASE_URL empty and dies here on its first deploy. The blueprint then
# shows "Failed sync" while the service you actually use carries on deploying
# from its own branch, unaffected. That is the intended outcome — the new
# service has no database — but see README.md before assuming a sync wiped
# something: it did not, it stood up an empty service next door.
for var in APP_KEY DATABASE_URL DB_CONNECTION; do
    if [ -z "$(printenv "$var" || true)" ]; then
        echo "FATAL: $var is not set. Add it under Settings > Environment for this" >&2
        echo "service in the Render dashboard and redeploy (see render.yaml)." >&2
        exit 1
    fi
done

php artisan config:cache
php artisan route:cache

# Retry migrate rather than dying on the first connection error.
#
# The database is Supabase behind Supavisor, and a free-tier project that has
# been idle is woken on demand. While it is waking, the pooler answers on the
# socket but reports the backend as unreachable:
#
#   SQLSTATE[08006] FATAL: Failed to connect to database: {:error, :econnrefused}
#
# With `set -e` and a single attempt, that one transient error killed the
# entrypoint, so the container exited and the whole service went 503 — for a
# condition that clears itself in under a minute.
#
# Retrying is safe: Postgres runs each migration in a transaction, so a failed
# attempt leaves nothing half-applied, and migrations that already ran are
# skipped. Genuine failures (bad SQL, wrong credentials) still exhaust the
# attempts and exit non-zero, which is what should fail a deploy.
migrate_with_retry() {
    attempt=1
    max_attempts=6

    while true; do
        if php artisan migrate --force --no-interaction; then
            return 0
        fi

        if [ "$attempt" -ge "$max_attempts" ]; then
            echo "FATAL: migrate failed after ${max_attempts} attempts. If this is a" >&2
            echo "connection error, check the Supabase project is running and that" >&2
            echo "DATABASE_URL uses the Session pooler on port 5432." >&2
            return 1
        fi

        delay=$((attempt * 10))
        echo "migrate attempt ${attempt}/${max_attempts} failed; retrying in ${delay}s..." >&2
        attempt=$((attempt + 1))
        sleep "$delay"
    done
}

migrate_with_retry

# --no-reload is not optional here: `artisan serve` silently ignores
# PHP_CLI_SERVER_WORKERS without it (see Illuminate\Foundation\Console\
# ServeCommand::initialize) and falls back to a single-threaded server, which
# lets the queue drain at /internal/run-scheduled-tasks block every other
# request — including Render's /up health check. Watching for file changes is
# pointless in an immutable container anyway.
exec php artisan serve --no-reload --host 0.0.0.0 --port "${PORT:-10000}"
