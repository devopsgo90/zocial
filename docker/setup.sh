#!/usr/bin/env bash
# One-shot service: migrate the database and provision the single owner account.
#
# Owner credentials are read from /run/zocial/owner.env (three lines: email,
# name, password) which the compose file mounts read-only from .owner.env on
# the host. Keeping them out of .env means they never show up in compose
# output or in interpolated variables.
set -euo pipefail

cd /var/www/html

log() { printf '[zocial][setup] %s\n' "$*"; }
warn() { printf '[zocial][setup] WARNING: %s\n' "$*" >&2; }

OWNER_ENV_FILE="${OWNER_ENV_FILE:-/run/zocial/owner.env}"

if [ -f "$OWNER_ENV_FILE" ]; then
    OWNER_EMAIL="$(sed -n '1p' "$OWNER_ENV_FILE")"
    OWNER_NAME="$(sed -n '2p' "$OWNER_ENV_FILE")"
    OWNER_PASSWORD="$(sed -n '3p' "$OWNER_ENV_FILE")"
    export OWNER_EMAIL OWNER_NAME OWNER_PASSWORD
fi

mkdir -p \
    storage/app/public \
    storage/app/media \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

log "running database migrations"
php artisan migrate --force

if [ -z "${OWNER_EMAIL:-}" ]; then
    log "no owner email configured - skipping owner provisioning"
    log "add credentials to .owner.env (lines: email, name, password) and run: docker compose run --rm setup"
    exit 0
fi

# tinker returns exit 1 even on success in this environment, so check
# the printed value instead of relying on its exit status.
OWNER_STATUS="$(php artisan tinker --execute='echo App\Models\OwnerAccount::provisioned() ? "yes" : "no";' 2>/dev/null | tail -n 1 || true)"
if [ "${OWNER_STATUS:-}" = "yes" ]; then
    log "owner account already exists - skipping provisioning"
    exit 0
fi

if [ -z "${OWNER_PASSWORD:-}" ]; then
    warn "OWNER_EMAIL is set but OWNER_PASSWORD is empty"
    exit 1
fi

log "provisioning owner ${OWNER_EMAIL}"
php artisan zocial:owner:provision \
    --email="$OWNER_EMAIL" \
    --name="${OWNER_NAME:-Zocial Owner}" \
    --password="$OWNER_PASSWORD" \
    --without-2fa

chown -R www-data:www-data storage bootstrap/cache
log "done"