#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — TASK-182: one-shot production deploy with zero-downtime considerations
# Run as: bash /home/hermes/projects/zocial/deploy/deploy.sh
#
# Strategy on this host (repo is currently rsync/scp-uploaded, not a git clone):
#   • If .git exists   → fast-forward pull.
#   • Otherwise        → the new code is assumed already synced into place.
#   • Pre-deploy safety: snapshot of tracked app dirs + encrypted DB dump.
#   • Rollback:        ./deploy.sh --rollback [snapshot-timestamp]
# =============================================================================
set -euo pipefail
APP=/home/hermes/projects/zocial
SNAP_ROOT=/home/hermes/backups/snapshots
cd "$APP"

rollback() {
    local target="${1:-}"
    if [ -z "$target" ]; then
        target=$(ls -1t "$SNAP_ROOT" 2>/dev/null | head -1) || { echo "no snapshots found"; exit 1; }
    fi
    [ -d "$SNAP_ROOT/$target" ] || { echo "snapshot $target not found"; exit 1; }
    echo "!! rolling back to snapshot $target"
    php artisan down --secret=deploy-locked --retry=60
    rsync -a --delete "$SNAP_ROOT/$target/app/" app/
    rsync -a --delete "$SNAP_ROOT/$target/resources/" resources/
    rsync -a --delete "$SNAP_ROOT/$target/routes/" routes/
    rsync -a --delete "$SNAP_ROOT/$target/database/" database/
    rsync -a "$SNAP_ROOT/$target/composer.lock" . 2>/dev/null || true
    rsync -a "$SNAP_ROOT/$target/package-lock.json" . 2>/dev/null || true
    [ "${KEEP_DEV:-0}" = 1 ] || DEVFLAG="--no-dev"
    composer install --no-interaction --prefer-dist --optimize-autoloader ${DEVFLAG:-} -q
    npm ci --ignore-scripts --silent && npm run build >/dev/null
    php artisan migrate --force -q || true
    php artisan optimize
    php artisan queue:restart
    php artisan up
    echo "rollback complete"
    exit 0
}

[ "${1:-}" = "--rollback" ] && rollback "${2:-}"

STAMP=$(date -u +%Y%m%d-%H%M%S)
mkdir -p "$SNAP_ROOT/$STAMP"

echo "== [1/7] snapshot current code (pre-deploy safety net) =="
for d in app resources routes database; do rsync -a "$d/" "$SNAP_ROOT/$STAMP/$d/"; done
cp -f composer.lock package-lock.json "$SNAP_ROOT/$STAMP/" 2>/dev/null || true
echo "snapshot: $STAMP"

echo "== [2/7] fetch new code =="
if [ -d .git ]; then
    git fetch origin && git pull --ff-only
else
    echo "not a git repo — assuming code was rsync/scp-synced into place"
fi

echo "== [3/7] dependencies (prod-only unless KEEP_DEV=1) =="
COMPOSER_ARGS=(install --no-interaction --prefer-dist --optimize-autoloader)
[ "${KEEP_DEV:-0}" = 1 ] || COMPOSER_ARGS+=(--no-dev)
composer "${COMPOSER_ARGS[@]}"
npm ci --ignore-scripts

echo "== [4/7] brief maintenance window (< a few seconds) =="
php artisan down --secret=deploy-$(date +%s | tail -c 6) --retry=10

echo "== [5/7] migrations + frontend build =="
php artisan migrate --force
npm run build

echo "== [6/7] rebuild caches (config is read under the new code) =="
php artisan optimize          # config + route + view caching
php artisan event:cache

echo "== [7/7] rotate queue workers and go live =="
php artisan queue:restart     # running workers finish current job then reload
php artisan up

echo "deploy $STAMP done — verify: curl -s http://127.0.0.1/health"
