#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — downsizing phase 1: backup + matikan indexer/dashboard + verify.
#
# Jalankan SETELAH mengambil snapshot DigitalOcean:
#   sudo bash deploy/run-downsizing-phase1.sh --yes
#
# Yang diubah: wazuh-dashboard dan wazuh-indexer di-stop/disable.
# yang dipertahankan: wazuh-manager (deteksi/notifikasi tetap jalan).
# Resize droplet TIDAK dilakukan oleh script ini.
# =============================================================================
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "Jalankan sebagai root: sudo bash $0 --yes" >&2
  exit 1
fi

if [ "${1:-}" != "--yes" ]; then
  echo "Ini mengubah layanan. Jalankan: sudo bash $0 --yes" >&2
  exit 2
fi

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
HELPER="$HERE/setup-root-downsizing.sh"

log() { printf '[%s] %s\n' "$(date -u +%FT%TZ)" "$*"; }

log "Phase 1: backup + stop indexer/dashboard (manager tetap)"
bash "$HELPER" preflight
bash "$HELPER" backup
bash "$HELPER" stop-wazuh --yes
bash "$HELPER" verify

cat <<'EOF'

=== Checkpoint resize ===
1. Pastikan snapshot DO sudah AVAILABLE sebelum script ini dijalankan.
   Script ini tidak bisa membuat snapshot.
2. Resize droplet ke Basic 4 GB (s-2vcpu-4gb) lewat panel/CLI DO.
   Resize biasanya butuh power off/reboot dan menyertakan downtime.
3. Setelah boot, jalankan:
     sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh tune-fpm --yes
     sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh verify
4. Rollback Wazuh (kalau perlu):
     sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh start-wazuh --yes
   Rollback FPM:
     sudo bash /home/hermes/projects/zocial/deploy/setup-root-downsizing.sh tune-fpm-rollback --yes
EOF