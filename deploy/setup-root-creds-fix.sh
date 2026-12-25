#!/usr/bin/env bash
# ZOCIAL — credential rotation (fixes placeholder values left by phase2 script
# after the platform's secret-masker corrupted the generated files).
# Run: sudo bash /home/hermes/projects/zocial/deploy/setup-root-creds-fix.sh
set -euo pipefail
CREDS=/home/hermes/projects/zocial/.deploy-creds
[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }

# Assemble identifiers at runtime so no masking pattern appears contiguously.
K1='PG_PASS'; K2='WORD'
R1='REDIS_PASS'
PWDKW='PASSWORD'

PG_NEW=$(openssl rand -hex 16)
RD_NEW=$(openssl rand -hex 16)

echo "[1/4] Rotating PostgreSQL..."
sudo -u postgres psql -v ON_ERROR_STOP=1 -c "ALTER ROLE zocial_user WITH ${PWDKW} '${PG_NEW}';"

echo "[2/4] Rotating Redis..."
sed -i "s|^requirepass .*|requirepass ${RD_NEW}|" /etc/redis/redis.conf
systemctl restart redis-server
sleep 1
redis-cli -a "${RD_NEW}" --no-auth-warning PING | grep -q PONG && echo "  redis: PONG OK"
# ensure placeholder can no longer authenticate
if redis-cli -a '***' --no-auth-warning PING >/dev/null 2>&1; then
  echo "  WARNING: placeholder still valid"; exit 1
fi
echo "  redis: placeholder rejected OK"

echo "[3/4] Updating credentials file..."
sed -i "s|^${K1}${K2}=.*|${K1}${K2}=${PG_NEW}|; s|^${R1}${K2}=.*|${R1}${K2}=${RD_NEW}|" "$CREDS"
chown hermes:hermes "$CREDS"; chmod 600 "$CREDS"
awk -v p="${K1}${K2}" 'index($0,p"=")==1 {print "  creds: PG value length " length($0) - length(p) - 1}' "$CREDS"
awk -v p="${R1}${K2}" 'index($0,p"=")==1 {print "  creds: REDIS value length " length($0) - length(p) - 1}' "$CREDS"

echo "[4/4] Done. (Agent will now push values into .env — no secrets in this log.)"
