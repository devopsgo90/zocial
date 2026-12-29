#!/usr/bin/env bash
# Zocial installer.
#
#   ./install.sh              # create .env + .owner.env (first run), build, ask, start
#   ./install.sh --build-only # build images only, never start containers
#   ./install.sh --down       # stop and remove containers/networks (keep data)
#   ./install.sh --down-volumes  # also delete the database/media volumes (DESTRUCTIVE)
#
# The installer always asks for confirmation before `docker compose up`.
set -euo pipefail

cd "$(dirname "$0")"

ENV_FILE=".env"
OWNER_FILE=".owner.env"
PORT="${ZOCAL_PORT:-8089}"
MODE="up"

info() { printf '\n\033[1m%s\033[0m\n' "$*"; }
warn() { printf 'WARNING: %s\n' "$*" >&2; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

usage() {
    cat <<'USAGE'
Zocial installer

Usage: ./install.sh [OPTION]

  (no option)      create .env/.owner.env on first run, build images, ask, then start
  --build-only     build images only; never start containers
  --down           stop containers and remove the network (keeps data)
  --down-volumes   also delete the database/media volumes (DESTRUCTIVE)
  -h, --help       show this help
USAGE
}

for arg in "$@"; do
    case "$arg" in
        --build-only|--no-up) MODE="build" ;;
        --down) MODE="down" ;;
        --down-volumes) MODE="down-volumes" ;;
        -h|--help) usage; exit 0 ;;
        *) die "unknown option: $arg (try --help)" ;;
    esac
done

command -v docker >/dev/null 2>&1 || die "docker not found in PATH"
docker compose version >/dev/null 2>&1 || die "docker compose plugin not found (install 'docker-compose-v2' or Docker Desktop)"

# ---------------------------------------------------------------------------
# .env : application/runtime configuration (no owner credentials)
# ---------------------------------------------------------------------------
if [ "$MODE" = "down" ] || [ "$MODE" = "down-volumes" ]; then
    info "Stopping Zocial"
    args=(down)
    [ "$MODE" = "down-volumes" ] && args+=(--volumes)
    docker compose "${args[@]}"
    [ "$MODE" = "down-volumes" ] && warn "Deleted database and media volumes. This cannot be undone."
    exit 0
fi

if [ ! -f "$ENV_FILE" ]; then
    info "Creating $ENV_FILE"
    APP_KEY="base64:$(openssl rand -base64 32 | tr -d '\n')"
    DB_PASSWORD="$(openssl rand -hex 24)"

    cat > "$ENV_FILE" <<EOF
APP_NAME=Zocial
APP_ENV=production
APP_KEY=${APP_KEY}
APP_DEBUG=false
APP_URL=http://localhost:${PORT}
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_TIMEZONE=UTC
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

FORCE_HTTPS=false
REQUIRE_EMAIL_VERIFICATION=false

DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=zocial
DB_USERNAME=zocial
DB_PASSWORD=${DB_PASSWORD}

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=null

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
BROADCAST_CONNECTION=log

FILESYSTEM_DISK=local

ADMIN_DOMAIN=admin.localhost
ADMIN_IDLE_TIMEOUT=1800
ADMIN_ABSOLUTE_LIFETIME=43200
ADMIN_PASSWORD_REAUTH_WINDOW=600
ADMIN_IP_ALLOWLIST=
ADMIN_POLL_ONLINE=10
ADMIN_POLL_ACTIVITY=15
ADMIN_POLL_CHARTS=60
ADMIN_ONLINE_TIMEOUT=120

MAIL_MAILER=log
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS=noreply@localhost
MAIL_FROM_NAME=Zocial

VITE_APP_NAME=Zocial
EOF
    chmod 600 "$ENV_FILE"
else
    info "Reusing existing $ENV_FILE"
fi

# ---------------------------------------------------------------------------
# .owner.env : three plain lines - email, name, password (gitignored, 600)
# ---------------------------------------------------------------------------
if [ ! -f "$OWNER_FILE" ]; then
    info "Creating the owner account for the admin panel"
    printf 'Owner email (e.g. owner@example.com): '
    read -r OWNER_EMAIL
    [ -n "${OWNER_EMAIL}" ] || die "owner email is required"

    printf 'Owner name [Zocial Owner]: '
    read -r OWNER_NAME
    OWNER_NAME="${OWNER_NAME:-Zocial Owner}"

    OWNER_PASSWORD=""
    OWNER_OK=0
    for attempt in 1 2 3; do
        printf 'Owner password (min. 12 characters, hidden): '
        read -rs OWNER_PASSWORD
        printf '\n'
        if [ "${#OWNER_PASSWORD}" -lt 12 ]; then
            warn "Password must be at least 12 characters."
            continue
        fi
        lower="$(printf '%s' "$OWNER_PASSWORD" | tr '[:upper:]' '[:lower:]')"
        if printf '%s' "$lower" | grep -Eq 'password|zocial|admin|owner|welcome|letmein|changeme'; then
            warn "Password contains a common word. Choose another."
            continue
        fi
        if [ "$(printf '%s' "$OWNER_PASSWORD" | fold -w1 | sort -u | wc -l)" -lt 3 ]; then
            warn "Password is too repetitive. Choose another."
            continue
        fi
        OWNER_OK=1
        break
    done
    [ "$OWNER_OK" = 1 ] || die "no valid owner password given"

    printf '%s\n%s\n%s\n' "$OWNER_EMAIL" "$OWNER_NAME" "$OWNER_PASSWORD" > "$OWNER_FILE"
    chmod 600 "$OWNER_FILE"
    unset OWNER_PASSWORD
fi

# ---------------------------------------------------------------------------
# Build
# ---------------------------------------------------------------------------
info "Building images (first build takes a few minutes)"
docker compose build

if [ "$MODE" = "build" ]; then
    info "Build complete. Containers were not started."
    echo "Start them with: ./install.sh"
    exit 0
fi

# ---------------------------------------------------------------------------
# Confirmation before starting anything
# ---------------------------------------------------------------------------
cat <<EOF

Zocial is ready to start.

  User panel   : http://localhost:${PORT}/
  Admin panel  : http://admin.localhost:${PORT}/
  Database     : PostgreSQL 18 (volume: db-data)
  Cache/queue  : Redis (volume: redis-data)
  Media/data   : persistent volume (zocial-storage)

Containers: app (nginx + php-fpm + queue + scheduler setup), queue, scheduler,
db, redis, plus the one-shot setup service that runs migrations and owner
provisioning.

EOF
read -rp "Start the containers now? [y/N] " ANSWER
case "${ANSWER}" in
    [yY]|[yY][eE][sS]) ;;
    *) echo "Not started. Run './install.sh' again (or 'docker compose up -d') when ready."; exit 0 ;;
esac

info "Starting Zocial"
docker compose up -d

echo
info "Waiting for the application to become healthy"
for i in $(seq 1 60); do
    if docker compose ps --format '{{.Health}}' app 2>/dev/null | grep -q '^healthy$'; then
        break
    fi
    sleep 2
done

echo
info "Status"
docker compose ps
echo
cat <<EOF

Next steps:
  1. Open http://localhost:${PORT}/          (user panel / registration)
  2. Open http://admin.localhost:${PORT}/     (admin panel, owner account above)
  3. Logs      : docker compose logs -f app
  4. Stop      : ./install.sh --down

If admin.localhost does not resolve, see README-DOCKER.md ("Hostnames").
EOF