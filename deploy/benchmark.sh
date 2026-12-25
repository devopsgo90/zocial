#!/usr/bin/env bash
# =============================================================================
# ZOCIAL — TASK-188: repeatable performance benchmark against the live server.
# Usage: bash deploy/benchmark.sh [BASE_URL]   (default http://127.0.0.1)
#
# Needs an authenticated session cookie for /feed and profile pages; the
# script logs in as $BENCH_EMAIL (created by deploy/benchmark-setup.php steps
# documented in docs/performance-notes.md) with curl.
# =============================================================================
set -euo pipefail
BASE=${1:-http://127.0.0.1}
BENCH_EMAIL=${BENCH_EMAIL:-bench@zocial.local}
BENCH_PASS=${BENCH_PASS:-Bench#Pass123}
DURATION=${BENCH_DURATION:-15}
CONCURRENCY=${BENCH_CONCURRENCY:-100}
JAR=$(mktemp)
trap 'rm -f "$JAR"' EXIT

login() {
    local token
    token=$(curl -s -c "$JAR" "$BASE/auth/login" | grep -o 'name="csrf-token" content="[^"]*"' | cut -d'"' -f4)
    curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "$BASE/auth/login" \
        -d "_token=$token&email=$BENCH_EMAIL&password=$BENCH_PASS"
    grep -q "zocial-session" "$JAR" || { echo "bench login failed"; exit 1; }
}

ttfb() { # median of N single requests, ms
    local path=$1 n=${2:-20} vals
    vals=$(for _ in $(seq "$n"); do curl -s -b "$JAR" -o /dev/null -w '%{time_starttransfer}\n' "$BASE$path"; done | sort -n | awk 'NR==int('"$n"'/2)+1{print $1*1000}')
    echo "$vals"
}

login
# warm both opcache and query caches first
curl -s -b "$JAR" -o /dev/null "$BASE/feed"; curl -s -b "$JAR" -o /dev/null "$BASE/u/benchuser"

echo "== single-user median TTFB =="
printf "feed:   %s ms\n" "$(ttfb /feed)"
printf "profile: %s ms\n" "$(ttfb /u/benchuser)"

echo "== ${CONCURRENCY}-concurrent sustained load (${DURATION}s) =="
SESSION=$(awk '/zocial-session/ {print $7}' "$JAR")
run() {
    echo "--- GET $1"
    npx --yes autocannon -c "$CONCURRENCY" -d "$DURATION" \
        -H "Cookie: zocial-session=$SESSION" "$BASE$1" \
        | grep -E "Req/|Latency|2xx|non-2xx|Error" | head -6
}
run /feed
run /u/benchuser
