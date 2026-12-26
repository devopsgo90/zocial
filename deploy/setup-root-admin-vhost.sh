#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — TLS + nginx vhost for admin.zocial.live (root only)
#
# The app is already deployed and routed on admin.zocial.live; this script
# issues a Let's Encrypt certificate for that subdomain and adds a dedicated
# 443 vhost (the shared zocial.live block currently presents the wrong cert).
#
# Run as:  sudo bash /home/hermes/projects/zocial/deploy/setup-root-admin-vhost.sh
# Renew:   sudo bash .../setup-root-admin-vhost.sh --renew
# =============================================================================
set -euo pipefail

[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }

APP=/home/hermes/projects/zocial
DOMAIN=admin.zocial.live
EMAIL=${ACME_EMAIL:-admin@zocial.live}
SITE=/etc/nginx/sites-available/zocial-admin
ENABLED=/etc/nginx/sites-enabled/zocial-admin
CERT=/etc/letsencrypt/live/$DOMAIN/fullchain.pem
KEY=/etc/letsencrypt/live/$DOMAIN/privkey.pem
WEBROOT=/var/www/certbot
RENEW=0
[ "${1:-}" = "--renew" ] && RENEW=1

mkdir -p "$WEBROOT"

write_http_block() {
    cat > "$SITE" <<EOF
# Managed by setup-root-admin-vhost.sh — $DOMAIN (HTTP/ACME)
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;

    location ^~ /.well-known/acme-challenge/ {
        root $WEBROOT;
        default_type "text/plain";
    }
    location / {
        return 301 https://\$host\$request_uri;
    }
}
EOF
}

write_https_block() {
    cat >> "$SITE" <<EOF

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name $DOMAIN;

    ssl_certificate     $CERT;
    ssl_certificate_key $KEY;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers on;
    ssl_session_cache shared:ZADMIN:10m;
    ssl_session_timeout 10m;

    root $APP/public;
    index index.php index.html;
    charset utf-8;
    client_max_body_size 110M;

    add_header Strict-Transport-Security "max-age=31536000" always;
    # ADM-13: the portal is never framed and never indexed (tightened after
    # the TASK-258 probe run found SAMEORIGIN here).
    add_header X-Frame-Options "DENY" always;
    add_header X-Robots-Tag "noindex, nofollow" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;

    gzip on;
    gzip_types text/plain text/css application/json application/javascript image/svg+xml;

    # TASK-258: static public/ files (robots.txt) and the framework liveness
    # path must not answer on the admin host.
    location = /robots.txt { return 404; }
    location = /up { return 404; }

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ^~ /build/ {
        expires 1y;
        add_header Cache-Control "public, max-age=31536000, immutable";
        access_log off;
        try_files \$uri =404;
    }
    location ~ \.php$ {
        try_files \$uri =404;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/zocial-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
    }
    location ~ /\.(?!well-known).* { deny all; }

    access_log /var/log/nginx/zocial-admin.access.log;
    error_log  /var/log/nginx/zocial-admin.error.log;
}
EOF
}

echo "== [1/4] HTTP block for ACME =="
write_http_block
ln -sfn "$SITE" "$ENABLED"
nginx -t
systemctl reload nginx

echo "== [2/4] certificate =="
if [ "$RENEW" != 1 ] && [ -f "$CERT" ] && [ -f "$KEY" ]; then
    echo "certificate exists (skip; use --renew to reissue)"
else
    command -v certbot >/dev/null || { apt-get update -qq && apt-get install -y -qq certbot; }
    certbot certonly --webroot -w "$WEBROOT" -d "$DOMAIN" \
        --email "$EMAIL" --agree-tos -n --keep-until-expiring
fi
[ -f "$CERT" ] && [ -f "$KEY" ] || { echo "!! certificate missing after issuance"; exit 1; }

echo "== [3/4] HTTPS vhost =="
write_https_block
nginx -t
systemctl reload nginx

mkdir -p /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/zocial-admin-reload.sh <<'HOOK'
#!/usr/bin/env bash
systemctl reload nginx
HOOK
chmod +x /etc/letsencrypt/renewal-hooks/deploy/zocial-admin-reload.sh
systemctl is-enabled certbot.timer >/dev/null 2>&1 || systemctl enable --now certbot.timer

echo "== [4/4] verify =="
openssl x509 -in "$CERT" -noout -subject -dates
echo | openssl s_client -connect "$DOMAIN:443" -servername "$DOMAIN" 2>/dev/null | openssl x509 -noout -subject
curl -s -o /dev/null -w "https://$DOMAIN/login -> %{http_code}\n" "https://$DOMAIN/login" || true
curl -s -o /dev/null -w "https://$DOMAIN/api/summary (guest, expect 401) -> %{http_code}\n" "https://$DOMAIN/api/summary" || true
echo "DONE"