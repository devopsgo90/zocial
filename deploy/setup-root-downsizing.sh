#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — helper downsizing Wazuh / PHP-FPM (WAJIB dijalankan sebagai root)
#
# Ini bukan alat resize droplet. Resize dilakukan di control panel DigitalOcean
# atau lewat doctl (lihat docs/downsizing-runbook.md).
#
#   sudo bash deploy/setup-root-downsizing.sh preflight
#   sudo bash deploy/setup-root-downsizing.sh backup
#   sudo bash deploy/setup-root-downsizing.sh stop-wazuh --yes
#   sudo bash deploy/setup-root-downsizing.sh tune-fpm --yes
#   sudo bash deploy/setup-root-downsizing.sh verify
#   sudo bash deploy/setup-root-downsizing.sh start-wazuh --yes
#   sudo bash deploy/setup-root-downsizing.sh tune-fpm-rollback --yes
# =============================================================================
set -euo pipefail

CMD="${1:-}"
case "$CMD" in
  -h|--help)
    sed -n '2,18p' "$0"
    exit 0
    ;;
esac

if [ "$(id -u)" -ne 0 ]; then
  echo "Jalankan sebagai root: sudo bash $0 <command>" >&2
  exit 1
fi

shift || true
ASSUME_YES=0
for arg in "$@"; do
  case "$arg" in
    --yes) ASSUME_YES=1 ;;
    *) echo "Opsi tidak dikenal: $arg" >&2; exit 2 ;;
  esac
done

TS="$(date -u +%Y%m%d-%H%M%S)"
BACKUP_ROOT="/root/backups/wazuh-downsizing"
FPM_CONF="/etc/php/8.5/fpm/pool.d/zocial.conf"

log() { printf '[%s] %s\n' "$(date -u +%FT%TZ)" "$*"; }
die() { log "ERROR: $*"; exit 1; }
need_yes() { [ "$ASSUME_YES" = "1" ] || die "Perintah ini mengubah layanan. Ulangi dengan --yes."; }

require_manager_active() {
  systemctl is-active --quiet wazuh-manager || die "wazuh-manager tidak active; tidak aman lanjut."
}

cmd_preflight() {
  log "== preflight read-only =="
  echo
  echo "-- RAM/disk/load --"
  free -m
  df -h /
  uptime
  echo
  echo "-- layanan Wazuh --"
  systemctl is-active wazuh-manager wazuh-indexer wazuh-dashboard || true
  systemctl is-enabled wazuh-manager wazuh-indexer wazuh-dashboard || true
  echo
  echo "-- listener --"
  ss -lntp | grep -E ':(9200|8444|55000|1514|1515|1516|1517)\b' || echo "tidak ada listener yang diharapkan"
  echo
  echo "-- proses terbesar --"
  ps -eo pid,user,rss,comm,args --sort=-rss | head -20
  echo
  echo "-- docker --"
  docker system df || true
  echo
  echo "-- pool FPM --"
  grep -E '^(pm|pm\.max_children|pm\.start_servers|pm\.min_spare_servers|pm\.max_spare_servers)' "$FPM_CONF" || true
  echo
  echo "-- logrotate Wazuh --"
  ls /etc/logrotate.d 2>/dev/null | grep -i wazuh || echo "belum ada entri logrotate Wazuh"
  echo
  echo "-- daftar agent --"
  /var/ossec/bin/agent_control -l 2>&1 | head -80 || true
  echo
  echo "-- config manager (baris relevan) --"
  grep -nE '<indexer>|<dashboard>|<logall>|<alerts_log>|<remote>|<integration>|<cluster>' \
    /var/ossec/etc/ossec.conf 2>&1 | head -120 || true
  echo
  echo "-- koneksi aktif agent (1514/1515) --"
  ss -tn state established | grep -E ':1514|:1515' | head -40 || echo "tidak ada koneksi aktif"
  echo
  local used_gb
  used_gb="$(df --output=used -B1G / | tail -1)"
  log "pemakaian disk: ${used_gb}G (target 80G; perhatikan batas ~70G)"
  if [ "$used_gb" -ge 70 ]; then
    log "WARNING: pemakaian disk mendekati batas plan 80G."
  fi
  log "Selesai; tidak ada perubahan."
}

cmd_backup() {
  log "== backup config/log Wazuh =="
  mkdir -p "$BACKUP_ROOT/$TS"
  local out="$BACKUP_ROOT/$TS"
  if ! tar czf "$out/configs-and-logs.tar.gz" \
      /var/ossec/etc \
      /var/ossec/logs \
      /etc/wazuh-manager \
      /etc/wazuh-indexer \
      /etc/wazuh-dashboard \
      /etc/nginx/sites-available/zocial \
      "$FPM_CONF" \
      /etc/fstab 2>&1; then
    log "WARNING: tar mengembalikan non-zero; verifikasi isi arsip."
  fi
  chmod 600 "$out/configs-and-logs.tar.gz" 2>/dev/null || true
  tar tzf "$out/configs-and-logs.tar.gz" >/dev/null 2>&1 || die "arsip tidak terbaca: $out/configs-and-logs.tar.gz"
  ls -lh "$out"
  log "Catatan: /var/lib/wazuh-indexer TIDAK ikut arsip ini."
  log "Ambil snapshot DO sebelum stop agar riwayat indexer ikut tersimpan."
  log "Lokasi: $out/configs-and-logs.tar.gz"
}

cmd_stop_wazuh() {
  need_yes
  require_manager_active
  log "== matikan dashboard + indexer; pertahankan manager =="
  log "Pastikan snapshot DO dan backup config sudah dibuat sebelum lanjut."
  systemctl stop wazuh-dashboard || die "gagal stop wazuh-dashboard"
  systemctl stop wazuh-indexer || die "gagal stop wazuh-indexer"
  systemctl disable wazuh-dashboard wazuh-indexer || log "WARNING: gagal disable salah satu layanan"
  sleep 3

  systemctl is-active --quiet wazuh-manager || die "manager mati; rollback: systemctl start wazuh-indexer wazuh-dashboard"
  if systemctl is-active --quiet wazuh-indexer; then die "indexer masih active"; fi
  if systemctl is-active --quiet wazuh-dashboard; then die "dashboard masih active"; fi
  if ss -lnt | grep -qE ':9200\b'; then die "port 9200 masih listening"; fi
  if ss -lnt | grep -qE ':8444\b'; then die "port 8444 masih listening"; fi

  log "OK: dashboard/indexer mati dan disabled; manager active."
  if [ -f /var/ossec/logs/alerts/alerts.json ]; then
    ls -l /var/ossec/logs/alerts/alerts.json
  else
    log "catatan: /var/ossec/logs/alerts/alerts.json belum ada/permissions"
  fi
  log "Pantau 24-48 jam sebelum resize."
  log "Rollback: sudo bash $0 start-wazuh --yes"
}

cmd_start_wazuh() {
  need_yes
  log "== aktifkan kembali dashboard + indexer =="
  systemctl enable --now wazuh-indexer wazuh-dashboard || die "gagal start layanan"
  sleep 10
  systemctl is-active --quiet wazuh-indexer || die "indexer tidak active"
  systemctl is-active --quiet wazuh-dashboard || die "dashboard tidak active"
  ss -lnt | grep -E ':9200\b|:8444\b' || log "WARNING: port 9200/8444 tidak terlihat"
  log "Jika vhost nginx wazuh.zocial.live diubah, restore konfigurasi dan reload nginx."
}

cmd_tune_fpm() {
  need_yes
  [ -f "$FPM_CONF" ] || die "$FPM_CONF tidak ada"
  local bak="${FPM_CONF}.bak-downsizing-${TS}"
  cp -a "$FPM_CONF" "$bak"
  log "backup FPM: $bak"

  sed -i -E \
    -e 's/^pm\.max_children =.*/pm.max_children = 12/' \
    -e 's/^pm\.start_servers =.*/pm.start_servers = 4/' \
    -e 's/^pm\.min_spare_servers =.*/pm.min_spare_servers = 2/' \
    -e 's/^pm\.max_spare_servers =.*/pm.max_spare_servers = 6/' \
    "$FPM_CONF"

  php-fpm8.5 -t || die "konfigurasi FPM tidak valid; restore: cp $bak $FPM_CONF"
  systemctl reload php8.5-fpm || die "gagal reload php8.5-fpm"
  sleep 2
  systemctl is-active --quiet php8.5-fpm || die "php8.5-fpm tidak active"

  log "FPM: max_children=12 start=4 min_spare=2 max_spare=6"
  ps -o rss= -C php-fpm8.5 | awk '{s+=$1} END {printf "Total RSS php-fpm: %.0f MB\n", s/1024}'
  log "Rollback: sudo bash $0 tune-fpm-rollback --yes"
}

cmd_tune_fpm_rollback() {
  need_yes
  local bak
  bak="$(ls -1t "${FPM_CONF}.bak-downsizing-"* 2>/dev/null | head -1 || true)"
  [ -n "$bak" ] || die "tidak ada backup FPM"
  cp -a "$bak" "$FPM_CONF"
  php-fpm8.5 -t || die "konfigurasi setelah restore tidak valid"
  systemctl reload php8.5-fpm || die "gagal reload php8.5-fpm"
  log "FPM dipulihkan dari $bak"
}

cmd_verify() {
  log "== verify =="
  free -m
  df -h /
  echo
  systemctl is-active wazuh-manager wazuh-indexer wazuh-dashboard || true
  systemctl is-enabled wazuh-manager wazuh-indexer wazuh-dashboard || true
  echo
  systemctl --failed --no-pager || true
  echo
  ss -lntp | grep -E ':(9200|8444|55000|1514|1515)\b' || echo "tidak ada listener penting"
  echo
  echo "-- FPM status --"
  curl -fsS -m 5 'http://127.0.0.1/fpm-status?json' 2>/dev/null | head -c 1000 || echo "fpm-status tidak terjangkau"
  echo
  echo "-- app health --"
  curl -fsS -m 5 -o /dev/null -w 'zocial.live/health HTTP %{http_code}\n' https://zocial.live/health 2>/dev/null \
    || echo "app health perlu dicek manual"
  echo
  echo "-- Wazuh alert file --"
  stat -c '%y %s bytes %n' /var/ossec/logs/alerts/alerts.json 2>/dev/null || echo "alerts.json tidak ada"
  echo
  echo "-- docker --"
  docker ps --format 'table {{.Names}}\t{{.Status}}' || true
}

case "$CMD" in
  preflight) cmd_preflight ;;
  backup) cmd_backup ;;
  stop-wazuh) cmd_stop_wazuh ;;
  start-wazuh) cmd_start_wazuh ;;
  tune-fpm) cmd_tune_fpm ;;
  tune-fpm-rollback) cmd_tune_fpm_rollback ;;
  verify) cmd_verify ;;
  *)
    echo "Perintah tidak dikenal: ${CMD:-<kosong>}" >&2
    sed -n '2,18p' "$0" >&2
    exit 2
    ;;
esac