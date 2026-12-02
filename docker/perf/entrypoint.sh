#!/bin/bash
# The start of the performance image (TASK-048; D-159), in the temporary performance
# target of ENVIRONMENTS section 2 only. It refuses any environment but performance,
# by both names of ENV-04 (APP_ENV and APP_ENVIRONMENT_NAME); the database's marker
# is checked by the harness before it reads anything. Given a command, it runs only
# that: the migrations, run once with the migration role's settings, or a command of
# the harness. Given none, it caches the configuration, routes and views, as the
# release's start does, and serves HTTP. It skips the release's settings check, which
# accepts only drill, staging and production; it never migrates on its own.
set -euo pipefail

if [ "${APP_ENV:-}" != performance ] || [ "${APP_ENVIRONMENT_NAME:-}" != performance ]; then
    echo "The performance image starts only with APP_ENV and APP_ENVIRONMENT_NAME both performance." >&2
    exit 78
fi

if [ "$#" -gt 0 ]; then
    exec "$@"
fi

umask 027

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

exec /usr/local/bin/bantukasir-serve
