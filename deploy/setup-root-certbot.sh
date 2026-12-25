#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — TLS for zocial.live via Let's Encrypt (certbot, webroot mode)
# Run as:  sudo bash /home/hermes/projects/zocial/deploy/setup-root-certbot.sh
# Options:
#   sudo bash setup-root-certbot.sh --email you@example.com
#   sudo bash setup-root-certbot.sh --takeover-443
#
# Default (no flag): Wazuh dashboard keeps :443; the app serves real-LE TLS on
#   :8443 (https://zocial.live:8443) and plain HTTP on :80.
# --takeover-443: relocates the Wazuh OPENSEARCH dashboard to 127.0.0.1:8444
#   (reachable through an SSH tunnel: ssh -L 8444:127.0.0.1:8444 <host>
#   then open https://localhost:8444) and gives nginx :443
#   (https://zocial.live canonical).
# =============================================================================
set -euo pipefail
APP=/home/hermes/projects/zocial
DOMAIN=${DOMAIN:-zocial.live}
WWW=${WWW:-www.zocial.live}
ACME_EMAIL=${ACME_EMAIL:-admin@zocial.live}
TAKEOVER=0
while [ $# -gt 0 ]; do
  case "$1" in
    --email) ACME_EMAIL=$2; shift 2;;
    --takeover-443) TAKEOVER=1; shift;;
    *) echo "unknown arg $1"; exit 1;;
  esac
done
[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }

echo "== [1/5] certbot =="
command -v certbot >/dev/null || { apt-get update -qq; apt-get install -y -qq certbot; }
certbot --version

echo "== [2/5] issue/renew certificate for $DOMAIN =="
# :80 already serves /.well-known/* (deny rule excludes well-known) ✓
certbot certonly --webroot -w "$APP/public" \
    -d "$DOMAIN" -d "$WWW" \
    --email "$ACME_EMAIL" --agree-tos -n --keep-until-expiring
CERT=/etc/letsencrypt/live/$DOMAIN/fullchain.pem
KEY=/etc/letsencrypt/live/$DOMAIN/privkey.pem
[ -f "$CERT" ] && [ -f "$KEY" ] || { echo "cert missing after issuance"; exit 1; }
openssl x509 -in "$CERT" -noout -issuer -dates

# reload nginx whenever certs rotate
mkdir -p /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/zocial-nginx-reload.sh <<'HOOK'
#!/usr/bin/env bash
systemctl reload nginx
HOOK
chmod +x /etc/letsencrypt/renewal-hooks/deploy/zocial-nginx-reload.sh
systemctl is-enabled certbot.timer 2>/dev/null || systemctl enable --now certbot.timer
echo "auto-renew timer active"

echo "== [3/5] Wazuh dashboard placement =="
# The dashboard must vacate port 443 ENTIRELY (a 127.0.0.1:443 bind still
# collides with nginx's 0.0.0.0:443 — EADDRINUSE). Move it to 127.0.0.1:8444;
# admins reach it via: ssh -L 8444:127.0.0.1:8444 <host> -> https://localhost:8444
if [ "$TAKEOVER" = 1 ]; then
  OSD=/etc/wazuh-dashboard/opensearch_dashboards.yml
  if [ -f "$OSD" ]; then
    cp -n "$OSD" "$OSD.bak-pre-443"
    grep -qE '^server\.host:' "$OSD" && sed -i 's/^server\.host:.*/server.host: "127.0.0.1"/' "$OSD" || printf '\nserver.host: "127.0.0.1"\n' >> "$OSD"
    grep -qE '^server\.port:' "$OSD" && sed -i 's/^server\.port:.*/server.port: 8444/' "$OSD" || printf 'server.port: 8444\n' >> "$OSD"
    systemctl restart wazuh-dashboard
    sleep 4
    if ss -tln | grep -qE ':443( |$)'; then
      echo "!! something still holds :443 — aborting before nginx binds"; ss -tlnp | grep ':443' || true; exit 1
    fi
    echo "wazuh dashboard now on 127.0.0.1:8444; :443 free for nginx"
  else
    echo "!! $OSD not found — cannot relocate dashboard"; exit 1
  fi
else
  echo "Wazuh keeps :443 (default). App TLS -> :8443. Re-run with --takeover-443 to change."
fi

echo "== [4/5] nginx vhost with real certificate =="
NGINX_SITE=/etc/nginx/sites-available/zocial
cp "$NGINX_SITE" "$NGINX_SITE.bak-pre-tls-$(date +%s)"

# swap the 8443 block cert to the LE certificate and pin server_name
sed -i \
  -e "s|ssl_certificate     /etc/nginx/ssl/zocial-selfsigned.crt;|ssl_certificate     $CERT;|" \
  -e "s|ssl_certificate_key /etc/nginx/ssl/zocial-selfsigned.key;|ssl_certificate_key $KEY;|" \
  -e "s|^\(listen 8443 ssl;\)|\1 server_name $DOMAIN $WWW;|" \
  "$NGINX_SITE"
# ensure the 8443 server_name line exists (idempotent)
grep -q "listen 8443 ssl; server_name" "$NGINX_SITE" || \
  sed -i "s/^    listen 8443 ssl;/    listen 8443 ssl;\n    server_name $DOMAIN $WWW;/" "$NGINX_SITE"

if [ "$TAKEOVER" = 1 ]; then
  cat >> "$NGINX_SITE" <<TLS443

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name $DOMAIN $WWW;

    ssl_certificate     $CERT;
    ssl_certificate_key $KEY;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers on;
    ssl_session_cache shared:ZSSL2:10m;
    ssl_session_timeout 10m;

    root $APP/public;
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

    access_log /var/log/nginx/zocial-tls.access.log;
    error_log  /var/log/nginx/zocial-tls.error.log;
}

server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN $WWW;
    location ^~ /.well-known/acme-challenge/ { root $APP/public; }
    location / { return 301 https://\$host\$request_uri; }
}
TLS443
fi

if nginx -t; then
  systemctl reload nginx
  sleep 1
  ss -tln | grep -qE ':8443' && echo "nginx :8443 real-cert TLS up" || { echo "!! :8443 missing"; exit 1; }
  [ "$TAKEOVER" = 1 ] && (ss -tln | grep -qE ':443 ' && echo "nginx :443 up (canonical https://$DOMAIN)" || { echo "!! :443 missing"; exit 1; })
else
  echo "!! nginx -t FAILED — config NOT activated; restore from the .bak-pre-tls file above"
  exit 1
fi

echo "== [5/5] verify =="
curl -s -o /dev/null -w "http://$DOMAIN/        -> %{http_code} (redirects to https if takeover)\n" "http://$DOMAIN/" || true
curl -s -o /dev/null -w "https://$DOMAIN:8443/health -> %{http_code}\n" "https://$DOMAIN:8443/health" || true
[ "$TAKEOVER" = 1 ] && curl -s -o /dev/null -w "https://$DOMAIN/health  -> %{http_code}\n" "https://$DOMAIN/health" || true
echo "DONE. Wazuh dashboard: ssh -L 8444:127.0.0.1:8444 <host> -> https://localhost:8444"; echo "Next (agent does this): set APP_URL/FORCE_HTTPS in .env, rebuild caches, re-run tests."
