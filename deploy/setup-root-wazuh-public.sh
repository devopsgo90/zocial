#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — expose Wazuh dashboard publicly at wazuh.zocial.live
#
# Run:  sudo bash /home/hermes/projects/zocial/deploy/setup-root-wazuh-public.sh
#
# Behaviour:
#   - Wazuh dashboard stays bound to 127.0.0.1:8444 (never exposed directly)
#   - nginx terminates TLS on :443 for wazuh.zocial.live and proxies to it
#   - Let's Encrypt cert for wazuh.zocial.live via webroot (HTTP-01 on :80)
#   - idempotent: safe to re-run; nginx -t gates the reload and rolls back on failure
#
# Optional lock-down (only if you have fixed IPs):
#   ALLOW_CIDR="203.0.113.7/32,198.51.100.0/24" \
#     sudo bash deploy/setup-root-wazuh-public.sh
#   Leave ALLOW_CIDR empty to allow everyone (default, as requested).
# =============================================================================
set -euo pipefail

DOMAIN=${DOMAIN:-wazuh.zocial.live}
ACME_EMAIL=${ACME_EMAIL:-admin@zocial.live}
ACME_ROOT=/var/www/certbot
NGINX_SITE=/etc/nginx/sites-available/zocial
MAP_FILE=/etc/nginx/conf.d/10-wazuh-upgrade-map.conf
DASH_UPSTREAM=https://127.0.0.1:8444
ALLOW_CIDR=${ALLOW_CIDR:-}

[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }
[ -f "$NGINX_SITE" ] || { echo "$NGINX_SITE not found"; exit 1; }

BACKUP="$NGINX_SITE.bak-wazuh-public-$(date +%Y%m%d%H%M%S)"
cp -n "$NGINX_SITE" "$BACKUP"
echo "backup: $BACKUP"

# --- 1. ACME webroot + HTTP-01 vhost for the new hostname (idempotent) -------
mkdir -p "$ACME_ROOT"
if ! grep -q "WAZUH-PUBLIC-80" "$NGINX_SITE"; then
  cat >> "$NGINX_SITE" <<HTTP80

# --- WAZUH-PUBLIC-80 (setup-root-wazuh-public.sh) ---
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN};

    location ^~ /.well-known/acme-challenge/ {
        root ${ACME_ROOT};
        default_type text/plain;
    }
    location / {
        return 301 https://\$host\$request_uri;
    }
}
HTTP80
  echo "added :80 vhost for $DOMAIN (ACME webroot: $ACME_ROOT)"
else
  echo ":80 vhost for $DOMAIN already present"
fi

# --- 2. WebSocket upgrade map (http context) ----------------------------------
if [ ! -f "$MAP_FILE" ]; then
  cat > "$MAP_FILE" <<'MAP'
# WebSocket upgrade support for reverse-proxied Wazuh dashboard
map $http_upgrade $wazuh_connection_upgrade {
    default upgrade;
    ''      close;
}
MAP
  echo "created $MAP_FILE"
fi

# --- 2b. make the ACME vhost live BEFORE requesting the cert ------------------
if nginx -t && systemctl reload nginx; then
  echo "nginx reloaded (ACME vhost active for $DOMAIN)"
else
  echo "!! nginx config invalid — not continuing"; exit 1
fi

# --- 3. Let's Encrypt certificate ---------------------------------------------
if ! certbot certificates 2>/dev/null | grep -q "Certificate Name: ${DOMAIN}$"; then
  echo "== issuing certificate for $DOMAIN =="
  certbot certonly --webroot -w "$ACME_ROOT" -d "$DOMAIN" \
    --email "$ACME_EMAIL" --agree-tos -n --keep-until-expiring
else
  echo "certificate for $DOMAIN already exists — skipping issuance"
fi

# make sure renewals reload nginx
mkdir -p /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/zocial-nginx-reload.sh <<'HOOK'
#!/usr/bin/env bash
systemctl reload nginx
HOOK
chmod +x /etc/letsencrypt/renewal-hooks/deploy/zocial-nginx-reload.sh

# --- 4. HTTPS reverse proxy (idempotent) ---------------------------------------
if ! grep -q "WAZUH-PUBLIC-443" "$NGINX_SITE"; then
  ALLOW_BLOCK=""
  if [ -n "$ALLOW_CIDR" ]; then
    while IFS= read -r cidr; do
      [ -n "$cidr" ] || continue
      ALLOW_BLOCK+="        allow ${cidr};"$'\n'
    done < <(tr ',' '\n' <<< "$ALLOW_CIDR")
    ALLOW_BLOCK+="        deny all"$'\n'
  fi

  cat >> "$NGINX_SITE" <<NGINX443

# --- WAZUH-PUBLIC-443 (setup-root-wazuh-public.sh) ---
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name ${DOMAIN};

    ssl_certificate     /etc/letsencrypt/live/${DOMAIN}/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/${DOMAIN}/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers on;
    ssl_session_cache shared:ZWAZUH:10m;
    ssl_session_timeout 10m;

    client_max_body_size 100M;

${ALLOW_BLOCK}    location / {
        proxy_pass ${DASH_UPSTREAM};
        proxy_ssl_server_name on;
        proxy_ssl_verify off;              # dashboard cert is self-signed on loopback
        proxy_http_version 1.1;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection \$wazuh_connection_upgrade;
        proxy_read_timeout 300s;
        proxy_send_timeout 300s;
        proxy_buffering off;
    }
}
NGINX443
  echo "added :443 reverse proxy for $DOMAIN -> $DASH_UPSTREAM"
else
  echo ":443 reverse proxy already present"
fi

# --- 5. validate + reload (rollback on failure) --------------------------------
if ! nginx -t; then
  echo "!! nginx -t FAILED — restoring $BACKUP"
  cp "$BACKUP" "$NGINX_SITE"
  nginx -t || true
  exit 1
fi
systemctl reload nginx
sleep 1

# --- 6. verify ----------------------------------------------------------------
IP=$(dig +short "$DOMAIN" A | head -1)
if [ -z "$IP" ]; then
  echo "!! no A record for $DOMAIN — add it first (currently not resolvable)"
  exit 1
fi
CODE=$(curl -sk -o /dev/null -w '%{http_code}' --resolve "${DOMAIN}:443:${IP}" "https://${DOMAIN}/" || true)
echo "https://$DOMAIN/ -> HTTP $CODE (302 to /app/login or 200 = OK)"
if [ "$CODE" = "000" ] || [ "$CODE" = "502" ] || [ "$CODE" = "503" ]; then
  echo "!! proxy not working — check: journalctl -u nginx -n 50; journalctl -u wazuh-dashboard -n 50"
  exit 1
fi

echo
echo "DONE."
echo "  Open: https://$DOMAIN  (login with your Wazuh dashboard credentials)"
echo "  Dashboard still bound to loopback: $(ss -lnt | awk '$4 ~ /:8444$/ {print $4}' | head -1)"
echo "  Fallback tunnel still works: ssh -L 8444:127.0.0.1:8444 <host> -> https://localhost:8444"