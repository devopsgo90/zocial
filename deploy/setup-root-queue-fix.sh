#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — root fix for finding F1 (queue worker never restarts)
# Run as: sudo bash /home/hermes/projects/zocial/deploy/setup-root-queue-fix.sh
#
# The zocial-queue unit exits cleanly every hour (--max-time=3600) and
# Restart=on-failure ignores clean exits, so the worker has been dead since
# 2026-12-24. Media moderation (ModerateContent) and media variants need a
# live worker, so make the unit restart on ANY exit.
# =============================================================================
set -euo pipefail
UNIT=/etc/systemd/system/zocial-queue.service

[ "$(id -u)" = 0 ] || { echo "run with sudo"; exit 1; }
[ -f "$UNIT" ] || { echo "unit not found: $UNIT"; exit 1; }

cp -f "$UNIT" "$UNIT.bak.$(date -u +%Y%m%d-%H%M%S)"

sed -i 's/^Restart=on-failure$/Restart=always/' "$UNIT"

systemctl daemon-reload
systemctl restart zocial-queue
systemctl --no-pager status zocial-queue | head -6

echo "queue-fix done — worker must now survive its hourly clean exit."
