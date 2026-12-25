#!/usr/bin/env bash
# Zocial Phase 11 — root-level ops tasks (run as root: sudo bash deploy/setup-root-phase11.sh)
# 1) OPcache production profile (TASK-158): JIT + preload + validate_timestamps off
# 2) PostgreSQL slow-query log (TASK-154): statements > 250 ms go to the log
# 3) nginx security headers (TASK-153): mirror Laravel's SecureHeaders at the edge
set -euo pipefail

APP=/home/hermes/projects/zocial
INI=/etc/php/8.5/fpm/conf.d/99-zocial-prod.ini
NGINX_SITE=/etc/nginx/sites-available/zocial

echo "== 1. OPcache production ini =="
cat > "$INI" << 'EOF'
; TASK-158 — loaded after 99-zocial.ini, overrides same keys
opcache.enable = 1
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 30000
opcache.validate_timestamps = 0
opcache.revalidate_freq = 0
opcache.file_update_protection = 0
; JIT (x86 tracing)
opcache.jit_buffer_size = 128M
opcache.jit = 1255
; preload app bootstrap + framework classes at fpm start
opcache.preload = /home/hermes/projects/zocial/deploy/opcache-preload.php
opcache.preload_user = www-data
EOF
echo "wrote $INI"

echo "== 2. Postgres slow query log =="
sudo -u postgres psql -c "ALTER SYSTEM SET log_min_duration_statement = 250;"
sudo -u postgres psql -c "SELECT pg_reload_conf();"
echo "slow queries (>250ms) now logged — review: sudo tail /var/log/postgresql/postgresql-*-main.log | grep 'duration:'"

echo "== 3. nginx: long cache for hashed build assets =="
# Security headers stay in Laravel's SecureHeaders middleware (single source);
# the existing nginx add_header trio sends identical values — harmless dupes.
# Vite assets are content-hashed, so /build/* can be cached for a year.
if ! grep -q "location ^~ /build/" "$NGINX_SITE"; then
    cp "$NGINX_SITE" "$NGINX_SITE.bak-phase11"
    awk 'BEGIN{done=0} /^    location \/ \{/ && !done { print "    location ^~ /build/ {"; print "        expires 1y;"; print "        add_header Cache-Control \"public, immutable\";"; print "        access_log off;"; print "    }"; print ""; done=1 } { print }' "$NGINX_SITE.bak-phase11" > "$NGINX_SITE"
    if nginx -t && systemctl reload nginx; then
        echo "nginx reloaded with /build immutable cache"
    else
        echo "nginx config test FAILED — restoring"; cp "$NGINX_SITE.bak-phase11" "$NGINX_SITE"; exit 1
    fi
else
    echo "/build cache block already present — skipped"
fi

echo "== 4. Cache + fpm restart (activates preload; jit needs no restart of app) =="
sudo -u hermes bash -c "cd $APP && php artisan optimize"
systemctl reload php8.5-fpm
echo "php8.5-fpm reloaded"

echo
echo "== 5. Verify (temporary probe, removed right after) =="
PROBE="opcache-probe-$RANDOM$RANDOM.php"
cat > "$APP/public/$PROBE" << 'EOF'
<?php header('Content-Type: application/json');
$s = opcache_get_status(false);
echo json_encode([
    'enabled' => $s['opcache_enabled'] ?? null,
    'full' => $s['cache_full'] ?? null,
    'num_cached' => $s['num_cached_scripts'] ?? null,
    'jit' => opcache_get_configuration()['directives']['opcache.jit_buffer_size'] ?? null,
    'preload' => opcache_get_configuration()['directives']['opcache.preload'] ?? null,
    'memory_used_mb' => round(($s['memory_usage']['used_memory'] ?? 0) / 1048576, 1),
]);
EOF
sleep 1
curl -s "http://127.0.0.1/$PROBE" || true
rm -f "$APP/public/$PROBE"
echo
echo "NOTE: validate_timestamps=0 means every deploy MUST end with:"
echo "      php artisan optimize && sudo systemctl reload php8.5-fpm"
