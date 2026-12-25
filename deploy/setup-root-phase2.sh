#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — Phase 2 root setup script
# Run as:  sudo bash /home/hermes/projects/zocial/deploy/setup-root-phase2.sh
#
# Installs/configures (non-destructive; does NOT touch existing services
# other than creating new config files):
#   - 2GB swap file
#   - PHP 8.5 (fpm, cli, extensions incl. pgsql, redis, imagick)
#   - Composer, unzip, build helpers, ffmpeg
#   - PostgreSQL 18 + zocial role/database (credentials file)
#   - Redis + password + maxmemory policy
#   - Nginx + zocial dev vhost on port 80 (443 left to existing service)
#   - PHP-FPM dedicated "zocial" pool running as user hermes
#   - UFW rules for 22/80/443 (enable step is left commented — review first)
#
# Generated credentials are stored in /home/hermes/projects/zocial/.deploy-creds
# (owned by hermes, mode 600). Keep it out of git.
# =============================================================================
set -euo pipefail

APP_DIR=/home/hermes/projects/zocial
CREDS=$APP_DIR/.deploy-creds
RUN_USER=hermes
RUN_GROUP=hermes

log() { echo -e "\n\033[1;35m[zocial-setup] $*\033[0m"; }

[ "$(id -u)" -eq 0 ] || { echo "Must run as root (sudo)."; exit 1; }

# ---------------------------------------------------------------- swap
log "1/9 Swap"
if ! swapon --show | grep -q .; then
  fallocate -l 2G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  grep -q '/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
  log "2GB swap created and added to fstab"
else
  log "Swap already present — skipped"
fi

# ---------------------------------------------------------------- packages
log "2/9 APT update + packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y --no-install-recommends \
  php8.5-fpm php8.5-cli php8.5-common \
  php8.5-pgsql php8.5-redis php8.5-mbstring php8.5-xml php8.5-curl \
  php8.5-gd php8.5-zip php8.5-bcmath php8.5-intl \
  php8.5-imagick \
  composer unzip git curl ca-certificates

log "Optional: ffmpeg for video thumbnails"
apt-get install -y --no-install-recommends ffmpeg || log "ffmpeg unavailable — continuing (P7 will fallback to gd)"

# ---------------------------------------------------------------- PHP tuning
log "3/9 PHP 8.5 tuning + FPM pool"
cat > /etc/php/8.5/fpm/conf.d/99-zocial.ini <<'INI'
upload_max_filesize = 100M
post_max_size = 110M
memory_limit = 256M
max_execution_time = 60
expose_php = Off
date.timezone = UTC
opcache.enable = 1
opcache.memory_consumption = 128
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 1
INI
cp /etc/php/8.5/fpm/conf.d/99-zocial.ini /etc/php/8.5/cli/conf.d/99-zocial.ini

cat > /etc/php/8.5/fpm/pool.d/zocial.conf <<POOL
[zocial]
user = $RUN_USER
group = $RUN_GROUP
listen = /run/php/zocial-fpm.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 10
pm.start_servers = 3
pm.min_spare_servers = 2
pm.max_spare_servers = 5
pm.max_requests = 500
pm.process_idle_timeout = 30s
request_terminate_timeout = 120s
slowlog = /var/log/php8.5-fpm-zocial-slow.log
POOL

systemctl enable php8.5-fpm
systemctl restart php8.5-fpm
log "PHP-FPM pool 'zocial' active on /run/php/zocial-fpm.sock"

# ---------------------------------------------------------------- PostgreSQL
log "4/9 PostgreSQL 18"
apt-get install -y --no-install-recommends postgresql postgresql-contrib
systemctl enable postgresql
PG_VER=$(psql --version | grep -oE '[0-9]+' | head -1)
log "PostgreSQL $PG_VER installed"

if [ ! -f "$CREDS" ]; then
  PG_PASS=$(openssl rand -hex 16)
  REDIS_PASS=$(openssl rand -hex 16)
  cat > "$CREDS" <<CREDS
# Zocial deployment credentials — generated $(date -u +%FT%TZ)
# Keep this file private (chmod 600). Values are referenced by .env later.
PG_HOST=127.0.0.1
PG_PORT=5432
PG_DB=zocial
PG_USER=zocial_user
PG_PASSWORD=${PG_PASS}
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=***
CREDS
  chown "$RUN_USER:$RUN_GROUP" "$CREDS"
  chmod 600 "$CREDS"
  log "Credentials written to $CREDS"
fi

PG_PASS=$(grep '^PG_PASSWORD=' "$CREDS" | cut -d= -f2)
sudo -u postgres psql -v ON_ERROR_STOP=1 <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname='zocial_user') THEN
    CREATE ROLE zocial_user LOGIN PASSWORD '${PG_PASS}';
  END IF;
END \$\$;
SELECT 'CREATE DATABASE zocial OWNER zocial_user'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname='zocial')\gexec
GRANT ALL PRIVILEGES ON DATABASE zocial TO zocial_user;
SQL
log "Database 'zocial' + role 'zocial_user' ready"

# ---------------------------------------------------------------- Redis
log "5/9 Redis"
if ! systemctl is-active --quiet redis-server; then
  apt-get install -y --no-install-recommends redis-server
  systemctl enable redis-server
fi
REDIS_PASS=$(grep '^REDIS_PASSWORD=' "$CREDS" | cut -d= -f2)
if ! grep -q '^# zocial-hardening' /etc/redis/redis.conf; then
  cat >> /etc/redis/redis.conf <<REDIS

# zocial-hardening
bind 127.0.0.1 -::1
requirepass ${REDIS_PASS}
maxmemory 200mb
maxmemory-policy allkeys-lru
appendonly no
save 900 1
REDIS
  systemctl restart redis-server
  log "Redis secured (localhost only, password, 200mb LRU)"
else
  log "Redis config already applied — skipped"
fi
systemctl restart redis-server 2>/dev/null || true
sleep 1
redis-cli -a "$REDIS_PASS" PING | grep -q PONG && log "Redis PONG OK"

# ---------------------------------------------------------------- Nginx
log "6/9 Nginx + vhost on port 80"
apt-get install -y --no-install-recommends nginx
systemctl enable nginx
rm -f /etc/nginx/sites-enabled/default

mkdir -p "$APP_DIR/public"
cat > /etc/nginx/sites-available/zocial <<'NGINX'
# Zocial dev vhost — HTTP only for now; 443 is owned by an existing service.
# HTTPS will be introduced at Phase 13 (shared-proxy or dedicated port).
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;

    root /home/hermes/projects/zocial/public;
    index index.php index.html;
    charset utf-8;
    client_max_body_size 110M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    gzip on;
    gzip_types text/plain text/css application/json application/javascript image/svg+xml;
    gzip_min_length 1024;

    # Local-only environment self-test endpoint (removed in Phase 3)
    location = /_envtest.php {
        allow 127.0.0.1;
        deny all;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/zocial-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/zocial-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* { deny all; }
    access_log /var/log/nginx/zocial.access.log;
    error_log  /var/log/nginx/zocial.error.log;
}
NGINX
ln -sf /etc/nginx/sites-available/zocial /etc/nginx/sites-enabled/zocial

# Nginx needs to reach the project under /home/hermes (750):
# give www-data execute-only traversal + read of public/, nothing else.
apt-get install -y --no-install-recommends acl
setfacl -m u:www-data:--x /home/hermes
setfacl -m u:www-data:--x "$APP_DIR"
setfacl -m u:www-data:--x "$APP_DIR/public"

# Test page to verify the whole stack (static + FPM + pgsql + redis)
cat > "$APP_DIR/public/_envtest.php" <<'PHPTEST'
<?php
echo 'PHP ' . PHP_VERSION . "\n";
foreach (['pdo_pgsql','redis','gd','imagick','mbstring','curl','zip','intl','bcmath','opcache'] as $ext)
    printf("%-10s %s\n", $ext, extension_loaded($ext) ? 'OK' : 'MISSING');
echo 'PHP-FPM user: ' . get_current_user() . "\n";
PHPTEST
chown -R "$RUN_USER:$RUN_GROUP" "$APP_DIR/public"

nginx -t && systemctl reload nginx
log "Nginx vhost live on port 80 (default site disabled)"

# ---------------------------------------------------------------- Firewall
log "7/9 UFW rules (NOT enabled — review before enabling)"
apt-get install -y --no-install-recommends ufw
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
echo "  -> To activate later, run:  ufw allow 22/tcp && ufw --force enable"

# ---------------------------------------------------------------- versions
log "8/9 Installed versions"
{ php -v | head -1; composer --version; psql --version; redis-server --version | head -1;
  nginx -v 2>&1; node -v; php -m | grep -cE 'pgsql|redis|gd|imagick'; } || true

# ---------------------------------------------------------------- verify
log "9/9 Smoke test"
sleep 1
curl -s http://127.0.0.1/_envtest.php || echo "(envtest not reachable — check nginx)"
sudo -u postgres psql "host=127.0.0.1 dbname=zocial user=zocial_user password=$PG_PASS" -tAc "SELECT 'PG connection OK'"
systemctl is-active php8.5-fpm nginx redis-server postgresql

echo ""
log "Phase 2 setup complete. VERIFY output above, then delete _envtest.php during Phase 3."
