#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — downsizing phase 2: tune FPM untuk 4 GB dan verifikasi.
#
# Jalankan SETELAH droplet resize ke 4 GB dan boot:
#   sudo bash deploy/run-downsizing-finalize.sh --yes
#
# Kalau droplet masih 8 GB, script menolak kecuali diberi --force.
# =============================================================================
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "Jalankan sebagai root: sudo bash $0 --yes" >&2
  exit 1
fi

if [ "${1:-}" != "--yes" ]; then
  echo "Ini mengubah konfigurasi FPM. Jalankan: sudo bash $0 --yes" >&2
  exit 2
fi

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
HELPER="$HERE/setup-root-downsizing.sh"
FORCE=0
[ "${2:-}" = "--force" ] && FORCE=1

MEM_KB="$(awk '/^MemTotal:/ {print $2}' /proc/meminfo)"
MEM_GB=$(( MEM_KB / 1024 / 1024 ))
echo "[$(date -u +%FT%TZ)] Total RAM: ${MEM_GB} GB"

if [ "$MEM_GB" -gt 6 ] && [ "$FORCE" -ne 1 ]; then
  echo "Kesimpulan: droplet masih 8 GB. Selesaikan resize dulu, atau pakai --force untuk tetap tuning." >&2
  exit 2
fi

bash "$HELPER" tune-fpm --yes
bash "$HELPER" verify