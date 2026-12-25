#!/usr/bin/env bash
# ZOCIAL — Phase 5 root step: test database + FPM opcache + browser QA libs.
# Run: sudo bash /home/hermes/projects/zocial/deploy/setup-root-phase5.sh
set -euo pipefail
CREDS=/home/hermes/projects/zocial/.deploy-creds
[ "$(id -u)" -eq 0 ] || { echo "run with sudo"; exit 1; }

echo "[1/3] Creating PostgreSQL test database..."
PGUSER_=$(grep '^PG_USER=' "$CREDS" | cut -d= -f2)
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='zocial_test'" | grep -q 1 || {
  sudo -u postgres createdb -O "$PGUSER_" zocial_test
  sudo -u postgres psql -c "GRANT ALL PRIVILEGES ON DATABASE zocial_test TO ${PGUSER_};"
}
sudo -u postgres psql -d zocial_test -c "GRANT CREATE, USAGE ON SCHEMA public TO ${PGUSER_};" 2>/dev/null || \
  sudo -u postgres psql -d zocial_test -c "ALTER SCHEMA public OWNER TO ${PGUSER_};"
echo "  zocial_test ready (owner ${PGUSER_})"

echo "[2/3] Enabling OPcache for PHP-FPM..."
if [ -f /etc/php/8.5/mods-available/opcache.ini ]; then
  phpenmod -s php8.5-fpm opcache || ln -sf /etc/php/8.5/mods-available/opcache.ini /etc/php/8.5/fpm/conf.d/10-opcache.ini
  systemctl restart php8.5-fpm
  echo "  opcache enabled"
else
  apt-get install -y --no-install-recommends php8.5-opcache 2>/dev/null || echo "  opcache module not found in this build — check manually"
fi

echo "[3/3] Installing Chromium runtime libs (browser QA tooling)..."
apt-get install -y --no-install-recommends \
  libatk1.0-0t64 libatk-bridge2.0-0t64 libcups2t64 libdrm2 libxkbcommon0 \
  libxcomposite1 libxdamage1 libxfixes3 libxrandr2 libgbm1 libpango-1.0-0 \
  libcairo2 libasound2t64 libnspr4 libnss3 libatspi2.0-0t64 libx11-6 \
  libxcb1 libxext6 fonts-liberation || echo "  some browser libs unavailable — QA visual check deferred"

echo "DONE"
