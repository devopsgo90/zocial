#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — TASK-180/181: encrypted automated backups (DB + Redis RDB + media)
#
# Runs as the hermes user (no root needed). Intended schedule (cron):
#   0 3 * * * /home/hermes/projects/zocial/deploy/backup.sh >> /home/hermes/backups/backup.log 2>&1
#
# Outputs under $BACKUP_ROOT (default /home/hermes/backups/zocial):
#   daily/    — last 7 days, one snapshot per day
#   weekly/   — last 4 weeks (Sunday copies)
# Each snapshot = pg_dump (custom format, gzip) + redis --rdb + media tar,
# every artefact AES-256-CBC encrypted with the keyfile passphrase.
# Plaintext never persists: encrypted files replace temp files immediately.
# =============================================================================
set -euo pipefail

APP=/home/hermes/projects/zocial
CREDS=$APP/.deploy-creds
BACKUP_ROOT=${BACKUP_ROOT:-/home/hermes/backups/zocial}
KEYFILE=${KEYFILE:-$HOME/.zocial-backup-key}
STAMP=$(date -u +%Y%m%d-%H%M)
DAY=$(date -u +%u)   # 7 = Sunday

[ -f "$CREDS" ] || { echo "missing $CREDS"; exit 1; }
[ -f "$KEYFILE" ] || { echo "missing keyfile $KEYFILE (create: openssl rand -base64 32 > ~/.zocial-backup-key && chmod 600 ~/.zocial-backup-key)"; exit 1; }

# shellcheck disable=SC1090
source "$CREDS"
export PGPASSWORD="$PG_PASSWORD"
RDARGS=(-a "$REDIS_PASSWORD" --no-auth-warning)

mkdir -p "$BACKUP_ROOT/daily" "$BACKUP_ROOT/weekly" "$BACKUP_ROOT/tmp"
cd "$BACKUP_ROOT/tmp"
umask 077

enc() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -in "$1" -pass "file:$KEYFILE"; }

echo "[$(date -u +%FT%TZ)] backup $STAMP start"

# 1) PostgreSQL ---------------------------------------------------------------
pg_dump -h "$PG_HOST" -p "$PG_PORT" -U "$PG_USER" -Fc "$PG_DB" > db.dump
gzip -9 db.dump
enc db.dump.gz > "db-$STAMP.dump.gz.enc" && rm -f db.dump.gz

# 2) Redis (RDB snapshot via replication protocol; works over TCP+auth) -------
redis-cli "${RDARGS[@]}" --rdb redis-$STAMP.rdb >/dev/null
if [ -s "redis-$STAMP.rdb" ]; then
    gzip -9 "redis-$STAMP.rdb"
    enc "redis-$STAMP.rdb.gz" > "redis-$STAMP.rdb.gz.enc" && rm -f "redis-$STAMP.rdb.gz"
fi

# 3) Media disk (rsync into snapshot dir, then tar+encrypt) -------------------
MEDIA_SRC=$APP/storage/app/media
if [ -d "$MEDIA_SRC" ]; then
    mkdir -p media-$STAMP
    rsync -a "$MEDIA_SRC/" "media-$STAMP/"
    tar czf media-$STAMP.tar.gz -C "media-$STAMP" .
    enc media-$STAMP.tar.gz > "media-$STAMP.tar.gz.enc" && rm -f media-$STAMP.tar.gz
    rm -rf "media-$STAMP"
fi

mv -f *.enc "$BACKUP_ROOT/daily/"
rmdir "$BACKUP_ROOT/tmp" 2>/dev/null || rm -rf "$BACKUP_ROOT/tmp"

# 4) Rotation: keep 7 daily, 4 weekly ------------------------------------------
if [ "$DAY" = "7" ]; then
    cp -f "$BACKUP_ROOT/daily/db-$STAMP.dump.gz.enc" "$BACKUP_ROOT/weekly/"
    [ -f "$BACKUP_ROOT/daily/redis-$STAMP.rdb.gz.enc" ] && cp -f "$BACKUP_ROOT/daily/redis-$STAMP.rdb.gz.enc" "$BACKUP_ROOT/weekly/"
    [ -f "$BACKUP_ROOT/daily/media-$STAMP.tar.gz.enc" ] && cp -f "$BACKUP_ROOT/daily/media-$STAMP.tar.gz.enc" "$BACKUP_ROOT/weekly/"
    # keep the 28 most recent weekly artefacts (4 weeks x up to 3 files)
    ls -1t "$BACKUP_ROOT/weekly" | tail -n +29 | while read -r f; do rm -f "$BACKUP_ROOT/weekly/$f"; done
fi
ls -1t "$BACKUP_ROOT/daily" | tail -n +22 | while read -r f; do rm -f "$BACKUP_ROOT/daily/$f"; done

echo "[$(date -u +%FT%TZ)] backup $STAMP done"
ls -la "$BACKUP_ROOT/daily" | tail -4
