#!/usr/bin/env bash
# Container entrypoint for the Zocial "app" service.
#
# Root is only used to fix ownership on the persistent storage volume and to
# start supervisord (php-fpm + nginx). Worker services (queue/scheduler) run
# as www-data and simply exec their command.
set -euo pipefail

log() { printf '[zocial][entrypoint] %s\n' "$*"; }

cd /var/www/html

if [ "$(id -u)" = "0" ]; then
    mkdir -p \
        storage/app/public \
        storage/app/media \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

    # A named volume mounts over the image's storage/ directory: restore
    # ownership so php-fpm (www-data) can write media, logs and compiled views.
    chown -R www-data:www-data storage bootstrap/cache

    # Never serve a config cache baked with another environment's values.
    php artisan config:clear >/dev/null 2>&1 || true

    # Safety net: migrations also run by the one-shot setup service, but the
    # app must never serve a schema that is behind the code. Failing here is
    # intentional - a restart loop is louder than a half-working site.
    log "applying database migrations"
    php artisan migrate --force
fi

if [ "$#" -gt 0 ]; then
    exec "$@"
fi

exec supervisord -c /etc/supervisor/conf.d/zocial.conf