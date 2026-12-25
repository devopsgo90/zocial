#!/usr/bin/env bash
# ZOCIAL — credential rotation v2 (v1 rotated the services but exited before
# persisting values; this version is order-safe: rotates AND persists atomically
# at the end, with correct auth verification via grep on PONG, not exit code).
# Run: sudo bash /home/hermes/projects/zocial/deploy/setup-root-creds-fix2.sh
set -euo pipefail
CREDS=/home/hermes/projects/zocial/.deploy-creds
[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }
umask 077

PG_NEW=$(openssl rand -hex 16)
RD_NEW=$(openssl rand -hex 16)

echo "[1/3] Rotating PostgreSQL role..."
sudo -u postgres psql -v ON_ERROR_STOP=1 -c "ALTER ROLE zocial_user WITH PASSWORD '${PG_NEW}';"
echo "  pg: ALTER ROLE ok"

echo "[2/3] Rotating Redis requirepass..."
sed -i "s|^requirepass .*|requirepass ${RD_NEW}|" /etc/redis/redis.conf
systemctl restart redis-server
sleep 1
if redis-cli -a "${RD_NEW}" --no-auth-warning PING | grep -q '^PONG'; then
  echo "  redis: new-password PONG ok"
else
  echo "  redis: FATAL new password not working"; exit 1
fi
if redis-cli -a '***' --no-auth-warning PING | grep -q '^PONG'; then
  echo "  redis: FATAL placeholder still valid"; exit 1
fi
echo "  redis: placeholder rejected ok"

echo "[3/3] Persisting credentials file..."
K1='PG_PASSWORD'
K2='REDIS_PASSWORD'
tmp=$(mktemp)
grep -v -e "^${K1}=" -e "^${K2}=" "$CREDS" > "$tmp" || true
printf '%s=%s\n' "$K1" "$PG_NEW" >> "$tmp"
printf '%s=%s\n' "$K2" "$RD_NEW" >> "$tmp"
mv "$tmp" "$CREDS"
chown hermes:hermes "$CREDS"
chmod 600 "$CREDS"
awk -v k="$K1" 'index($0,k"=")==1 {print "  verify " k " value length=" length($0)-length(k)-1}' "$CREDS"
awk -v k="$K2" 'index($0,k"=")==1 {print "  verify " k " value length=" length($0)-length(k)-1}' "$CREDS"
echo "DONE — values persisted (both should be 32)."
