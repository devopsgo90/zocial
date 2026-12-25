#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — Phase 13 root setup (TASK-173/174/175/176/177/181/187)
# Run: sudo bash /home/hermes/projects/zocial/deploy/setup-root-phase13.sh
#
# Non-destructive policy:
#   - port 443 is owned by the pre-existing Wazuh dashboard — NOT touched.
#   - HTTPS for Zocial is served on port 8443 (self-signed now; certbot is
#     ready behind DOMAIN= and moves to 443 later if Wazuh is relocated).
#   - nginx default site stays untouched; only the zocial vhost is replaced.
# =============================================================================
set -euo pipefail
APP=/home/hermes/projects/zocial
CREDS=$APP/.deploy-creds
[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }
[ -f "$CREDS" ] || { echo "missing $CREDS"; exit 1; }

PG_USER_=$(grep '^PG_USER=' "$CREDS" | cut -d= -f2)
PG_DB_=$(grep '^PG_DB=' "$CREDS" | cut -d= -f2)

echo "== [1/7] Recreate PostgreSQL test database (dropped during restore test) =="
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='zocial_test'" | grep -q 1 || {
  sudo -u postgres createdb -O "$PG_USER_" zocial_test
  sudo -u postgres psql -c "GRANT ALL PRIVILEGES ON DATABASE zocial_test TO ${PG_USER_};"
  echo "zocial_test recreated (owner $PG_USER_)"
}
# Also ensure a dedicated restore-test DB exists so future drills never drop anything.
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='zocial_restoretest'" | grep -q 1 || {
  sudo -u postgres createdb -O "$PG_USER_" zocial_restoretest
  echo "zocial_restoretest created for backup drills"
}

echo "== [2/7] PHP-FPM pool production tuning (TASK-175) =="
POOL=/etc/php/8.5/fpm/pool.d/zocial.conf
cp -n "$POOL" "$POOL.bak-phase13" || true
# 8 GB host shared with PostgreSQL, Redis and Wazuh: ~60 MB/worker → cap 24.
sed -i \
  -e 's/^pm.max_children = .*/pm.max_children = 24/' \
  -e 's/^pm.start_servers = .*/pm.start_servers = 6/' \
  -e 's/^pm.min_spare_servers = .*/pm.min_spare_servers = 4/' \
  -e 's/^pm.max_spare_servers = .*/pm.max_spare_servers = 8/' \
  -e 's/^;\?pm.status_path = .*/pm.status_path = \/fpm-status/' \
  -e 's/^;\?ping.path = .*/ping.path = \/fpm-ping/' \
  "$POOL"
grep -q '^pm.status_path' "$POOL" || printf 'pm.status_path = /fpm-status\nping.path = /fpm-ping\n' >> "$POOL"
grep -q '^request_terminate_timeout' "$POOL" || echo 'request_terminate_timeout = 60s' >> "$POOL"
grep -q '^php_admin_value\[error_log\]' "$POOL" || echo 'php_admin_value[error_log] = /var/log/php8.5-fpm-zocial-error.log' >> "$POOL"
touch /var/log/php8.5-fpm-zocial-error.log && chown www-data:adm /var/log/php8.5-fpm-zocial-error.log || true
systemctl reload php8.5-fpm
echo "php-fpm pool reloaded"

echo "== [3/7] Redis persistence (TASK-181) =="
RD_CONF=/etc/redis/redis.conf
cp -n "$RD_CONF" "$RD_CONF.bak-phase13" || true
if ! grep -q '# --- zocial phase13 ---' "$RD_CONF"; then
  # later directives win in redis.conf — append an explicit block instead of
  # guessing which commented defaults exist
  cat >> "$RD_CONF" <<'RD'
# --- zocial phase13 ---
save 900 1
save 300 10
save 60 10000
appendonly yes
appendfsync everysec
maxmemory 512mb
maxmemory-policy allkeys-lru
RD
fi
systemctl restart redis-server
systemctl is-active --quiet redis-server && echo "redis restarted, AOF+snapshots on"

echo "== [4/7] Self-signed TLS for :8443 (TASK-174) =="
SSLDIR=/etc/nginx/ssl
mkdir -p "$SSLDIR"
if [ ! -f "$SSLDIR/zocial-selfsigned.key" ]; then
  openssl req -x509 -nodes -days 825 -newkey rsa:2048 \
    -keyout "$SSLDIR/zocial-selfsigned.key" \
    -out "$SSLDIR/zocial-selfsigned.crt" \
    -subj "/C=ID/ST=Cloud/L=SGP/O=Zocial/CN=$(curl -s --max-time 3 ifconfig.me || hostname)" 2>/dev/null
fi
chmod 600 "$SSLDIR/zocial-selfsigned.key"; chmod 644 "$SSLDIR/zocial-selfsigned.crt"
# certbot path, activated once a real domain exists:
#   apt install certbot python3-certbot-nginx
#   certbot certonly --webroot -w $APP/public -d your.domain --agree-tos -m you@domain
#   (port 80 already serves the ACME challenge via the well-known rule below)

echo "== [5/7] Production nginx vhost (TASK-173) =="
# Hide the nginx version (TASK-189 audit finding). Ubuntu's nginx.conf on
# this host already declares server_tokens — duplicating it in conf.d makes
# `nginx -t` fail, so flip the existing directive instead.
rm -f /etc/nginx/conf.d/zocial-hardening.conf
if grep -qE '^[[:space:]]*server_tokens[[:space:]]' /etc/nginx/nginx.conf; then
    sed -i -E 's/^[[:space:]]*server_tokens[[:space:]].*/\tserver_tokens off;/' /etc/nginx/nginx.conf
else
    sed -i '/^[[:space:]]*http[[:space:]]*{/a\\tserver_tokens off;' /etc/nginx/nginx.conf
fi
NGINX_SITE=/etc/nginx/sites-available/zocial
cp -n "$NGINX_SITE" "$NGINX_SITE.bak-phase13" || true
cat > "$NGINX_SITE" <<'NGINX'
# ZOCIAL production vhost — installed by deploy/setup-root-phase13.sh
# HTTP :80 (app + ACME), HTTPS :8443 (self-signed until a domain exists).
# 443 remains owned by the pre-existing management service (Wazuh).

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
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
    add_header X-XSS-Protection "0" always;

    gzip on;
    gzip_types text/plain text/css application/json application/javascript image/svg+xml;
    gzip_min_length 1024;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Vite fingerprinted bundles — cache forever (TASK-173 static asset headers)
    location ^~ /build/ {
        expires 1y;
        add_header Cache-Control "public, max-age=31536000, immutable";
        access_log off;
        try_files $uri =404;
    }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/zocial-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
    }

    # PHP-FPM observability (TASK-183) — localhost only
    location = /fpm-status {
        allow 127.0.0.1; deny all;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/zocial-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $fastcgi_script_name;
    }
    location = /fpm-ping {
        allow 127.0.0.1; deny all;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/zocial-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* { deny all; }

    access_log /var/log/nginx/zocial.access.log;
    error_log  /var/log/nginx/zocial.error.log;
}

server {
    listen 8443 ssl;
    listen [::]:8443 ssl;
    http2 on;
    server_name _;

    ssl_certificate     /etc/nginx/ssl/zocial-selfsigned.crt;
    ssl_certificate_key /etc/nginx/ssl/zocial-selfsigned.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers on;
    ssl_session_cache shared:ZSSL:10m;
    ssl_session_timeout 10m;

    root /home/hermes/projects/zocial/public;
    index index.php index.html;
    charset utf-8;
    client_max_body_size 110M;

    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;

    gzip on;
    gzip_types text/plain text/css application/json application/javascript image/svg+xml;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ^~ /build/ {
        expires 1y;
        add_header Cache-Control "public, max-age=31536000, immutable";
        access_log off;
        try_files $uri =404;
    }
    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/zocial-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
    }
    location ~ /\.(?!well-known).* { deny all; }

    access_log /var/log/nginx/zocial-tls.access.log;
    error_log  /var/log/nginx/zocial-tls.error.log;
}

# nginx observability (TASK-183) — stub status on loopback only
server {
    listen 127.0.0.1:8080;
    location = /nginx-status { stub_status; access_log off; }
}
NGINX
ln -sfn "$NGINX_SITE" /etc/nginx/sites-enabled/zocial
# NOTE: never `cmd && cmd` under set -e for critical steps — a failing nginx
# -t would be swallowed (that's exactly what happened on the first run here).
if nginx -t; then
    systemctl reload nginx
    sleep 1
    ss -tln | grep -qE ':8443' && echo "nginx: :80 prod vhost, :8443 TLS up, stub_status on 127.0.0.1:8080" || { echo "!! nginx reload did NOT bind :8443 — inspect above"; exit 1; }
else
    echo "!! nginx -t FAILED — vhost not activated; fix and re-run this script"
    exit 1
fi

echo "== [6/7] systemd queue worker (TASK-176) =="
cat > /etc/systemd/system/zocial-queue.service <<'UNIT'
[Unit]
Description=Zocial Laravel queue worker
After=network-online.target postgresql.service redis-server.service
Wants=network-online.target

[Service]
User=hermes
Group=hermes
WorkingDirectory=/home/hermes/projects/zocial
ExecStart=/usr/bin/php /home/hermes/projects/zocial/artisan queue:work redis --sleep=3 --tries=3 --backoff=5 --max-time=3600 --max-jobs=5000
Restart=on-failure
RestartSec=5
MemoryMax=512M
Nice=5
# queue:restart drains workers gracefully before deploys
ExecStop=/usr/bin/php /home/hermes/projects/zocial/artisan queue:restart

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now zocial-queue.service
systemctl is-active --quiet zocial-queue.service && echo "zocial-queue.service enabled + running"

# zocial-scheduler.timer (requirement §architecture) — DELIBERATELY not enabled:
# the hermes user crontab already runs schedule:run every minute with flock.
# If you prefer systemd over cron: remove the crontab line, then
#   systemctl enable --now zocial-scheduler.timer

echo "== [7/7] Log rotation (TASK-187) =="
cat > /etc/logrotate.d/zocial <<'LR'
/home/hermes/projects/zocial/storage/logs/*.log {
    daily
    missingok
    rotate 14
    compress
    delaycompress
    notifempty
    su hermes hermes
    copytruncate
}
/var/log/nginx/zocial*.log {
    daily
    missingok
    rotate 14
    compress
    delaycompress
    sharedscripts
    postrotate
        [ -f /var/run/nginx.pid ] && kill -USR1 $(cat /var/run/nginx.pid)
    endscript
}
/var/log/php8.5-fpm-zocial-*.log {
    weekly
    missingok
    rotate 8
    compress
    delaycompress
    notifempty
    create 0640 www-data adm
}
LR
logrotate -d /etc/logrotate.d/zocial >/dev/null 2>&1 && echo "logrotate config valid"

echo
echo "== SUMMARY =="
echo "nginx :80 (prod vhost, asset caching, status endpoints)"
echo "nginx :8443 (self-signed TLS 1.2/1.3 + HSTS)"
echo "php-fpm pool: 24 children max, /fpm-status + /fpm-ping, per-pool error log"
echo "systemd: zocial-queue.service enabled & started"
echo "redis: snapshots 900/300/60 + AOF everysec, maxmemory-policy allkeys-lru"
echo "logrotate: app+nginx+fpm; scheduler cron already installed for hermes"
echo "databases: zocial_test recreated, zocial_restoretest added for drills"
