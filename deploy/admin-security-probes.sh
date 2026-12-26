#!/usr/bin/env bash
# TASK-258 — live security probes for the admin portal (ADM-13 gate).
#
# Read-mostly curl suite against a RUNNING target; every probe asserts a
# specific control (host boundary, auth walls, CSRF, headers, cookie flags,
# login throttle, IDOR-shaped ids, traversal-shaped paths, robots/leak).
# The only writes are failed login attempts on a reserved probe email —
# no data changes. Exit 0 = all checks passed.
#
# Usage:
#   deploy/admin-security-probes.sh                     # production
#   BASE=https://zocial.live ADMIN_BASE=https://admin.zocial.live \
#     deploy/admin-security-probes.sh
#   HSTS_REQUIRED=0 deploy/admin-security-probes.sh     # for http-only dev
#
# Notes:
#  - The throttle probe intentionally trips 429s; it uses PROBE_EMAIL so it
#    can never lock a real account (lockouts are keyed per email+IP).
#  - Run after deploy/deploy.sh --rollback? No: this script only observes.
set -uo pipefail

BASE="${BASE:-https://zocial.live}"
ADMIN_BASE="${ADMIN_BASE:-https://admin.zocial.live}"
PROBE_EMAIL="${PROBE_EMAIL:-security-probe@invalid.example}"
HSTS_REQUIRED="${HSTS_REQUIRED:-1}"
EXTRA_CURL="${EXTRA_CURL:-}"   # e.g. --resolve admin.localhost:8100:127.0.0.1 for dev
PASS=0; FAIL=0
JAR=$(mktemp); TMP=$(mktemp); trap 'rm -f "$JAR" "$TMP"' EXIT

ok()   { PASS=$((PASS+1)); printf 'PASS  %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); printf 'FAIL  %s  (%s)\n' "$1" "$2"; }
check(){ if [ "$2" = "$3" ]; then ok "$1"; else bad "$1" "got '$2' want '$3'"; fi; }
code() { # code URL [curl args...]
    local url="$1"; shift
    curl -s -o "$TMP" -w '%{http_code}' $EXTRA_CURL "$@" "$url" 2>/dev/null
}
hdr()  { local url="$1" name="$2"; shift 2
    curl -sI -o "$TMP" $EXTRA_CURL "$@" "$url" 2>/dev/null
    grep -im1 "^${name}:" "$TMP" | tr -d '\r' | cut -d' ' -f2- || true; }

echo "== Host boundary =="
c=$(code "$BASE/login");            [ "$c" = "404" ] && ok "public host does not serve /login (admin path)" || bad "public host /login" "code $c want 404"
c=$(code "$ADMIN_BASE/feed");       [ "$c" = "404" ] && ok "admin host does not serve /feed" || bad "admin /feed" "code $c want 404"
c=$(code "$ADMIN_BASE/api/posts");  [ "$c" = "404" ] && ok "admin host does not serve user APIs" || bad "admin api/posts" "code $c want 404"
c=$(code "$BASE/moderation");       [ "$c" = "404" ] && ok "public host does not serve /moderation" || bad "public /moderation" "code $c want 404"

echo "== Auth walls (unauthenticated) =="
for p in /dashboard /ads /users /analytics /system-activity /settings /monitoring; do
    c=$(code "$ADMIN_BASE$p" -c "$JAR" -b "$JAR"); case "$c" in 302|401) ok "guest $p -> $c";; *) bad "guest $p" "code $c not a denial";; esac
done
c=$(code "$ADMIN_BASE/api/live");   [ "$c" = "401" ] && ok "guest /api/live -> 401 JSON" || bad "guest /api/live" "code $c want 401"
c=$(code "$ADMIN_BASE/users/1/suspend" -X POST); case "$c" in 302|419) ok "guest POST suspend bounced ($c)";; *) bad "guest POST suspend" "code $c";; esac
c=$(code "$ADMIN_BASE/ads/999999/media");        [ "$c" = "302" ] && ok "guest media stream bounced (before IDOR even matters)" || bad "guest media" "code $c want 302"

echo "== CSRF =="
c=$(code "$ADMIN_BASE/login" -c "$JAR" -b "$JAR" -X POST -d "email=$PROBE_EMAIL&password=x")
[ "$c" = "419" ] && ok "login POST without _token -> 419" || bad "CSRF" "code $c want 419"

echo "== Security headers (admin host) =="
xf=$(hdr "$ADMIN_BASE/login" "x-frame-options"); check "X-Frame-Options DENY" "$xf" "DENY"
xr=$(hdr "$ADMIN_BASE/login" "x-robots-tag");    case "$xr" in *noindex*) ok "X-Robots-Tag noindex ($xr)";; *) bad "X-Robots-Tag" "got '$xr'";; esac
xt=$(hdr "$ADMIN_BASE/login" "x-content-type-options"); check "X-Content-Type-Options" "$xt" "nosniff"
if [ "$HSTS_REQUIRED" = "1" ]; then
    hs=$(hdr "$ADMIN_BASE/login" "strict-transport-security"); [ -n "$hs" ] && ok "HSTS present ($hs)" || bad "HSTS" "missing on https admin"
fi
cp=$(hdr "$ADMIN_BASE/login" "content-security-policy"); case "$cp" in *frame-ancestors*) ok "CSP frame-ancestors set";; *) bad "CSP" "frame-ancestors missing: '$cp'";; esac

echo "== Cookie flags =="
# Read the raw Set-Cookie header (the Netscape jar does not record SameSite).
sc=$(curl -s $EXTRA_CURL -D - -o /dev/null "$ADMIN_BASE/login" | grep -i '^set-cookie:.*zocial_owner_session' | tr -d '\r' | head -1)
if [ -n "$sc" ]; then
    echo "$sc" | grep -qi 'httponly' && ok "owner cookie HttpOnly" || bad "cookie HttpOnly" "$sc"
    echo "$sc" | grep -qi 'samesite=strict' && ok "owner cookie SameSite=Strict" || bad "cookie SameSite" "$sc"
    case "$ADMIN_BASE" in
        https://) : ;;
    esac
    if echo "$ADMIN_BASE" | grep -q '^https'; then
        echo "$sc" | grep -qi 'secure' && ok "owner cookie Secure (https)" || bad "cookie Secure" "$sc"
    else
        ok "cookie Secure skipped (http dev target)"
    fi
else
    bad "owner session cookie name" "no zocial_owner_session Set-Cookie on admin host"
fi

echo "== Login throttle (reserved probe email only) =="
rm -f "$JAR"
tok=$(curl -s -c "$JAR" $EXTRA_CURL "$ADMIN_BASE/login" | grep -o 'name="csrf-token" content="[^"]*"' | cut -d'"' -f4)
hit429=0
for i in $(seq 1 7); do
    c=$(code "$ADMIN_BASE/login" -b "$JAR" -c "$JAR" -X POST \
        -d "_token=$tok&email=$PROBE_EMAIL&password=wrongpass-$i")
    [ "$c" = "429" ] && hit429=1 && break
done
[ "$hit429" = "1" ] && ok "admin-login throttle fires (429 after <=7 attempts)" || bad "throttle" "no 429 in 7 attempts"

echo "== IDOR-shaped & traversal probes (guest) =="
c=$(code "$ADMIN_BASE/moderation/../../etc/passwd" --path-as-is); case "$c" in 400|404|302) ok "traversal path refused ($c)";; *) bad "traversal path" "code $c";; esac
c=$(code "$ADMIN_BASE/users/../../config" --path-as-is);          case "$c" in 400|404|302) ok "nested traversal refused ($c)";; *) bad "nested traversal" "code $c";; esac

echo "== Leak checks =="
# DEV=1 skips static-file probes: `php artisan serve` serves public/* itself,
# bypassing Laravel — those two checks are meaningful on the nginx target.
if [ "${DEV:-0}" = "1" ]; then
    printf 'SKIP  admin robots.txt (static file — nginx-level, see setup-root-admin-vhost.sh)\n'
    printf 'SKIP  public robots admin-path grep (dev)\n'
else
    c=$(code "$ADMIN_BASE/robots.txt"); [ "$c" = "404" ] && ok "no robots file on admin host" || bad "admin robots.txt" "code $c want 404"
    rb=$(curl -s $EXTRA_CURL "$BASE/robots.txt"); echo "$rb" | grep -qi 'admin\|/dashboard' && bad "public robots leaks admin paths" "$rb" || ok "public robots free of admin paths"
fi
body=$(curl -s $EXTRA_CURL "$ADMIN_BASE/login"); echo "$body" | grep -qi 'owner_accounts\|two_factor_secret\|DB_PASSWORD' && bad "login page content leak" "secrets-like strings found" || ok "login page free of secret markers"
c=$(code "$ADMIN_BASE/up"); [ "$c" = "404" ] && ok "no /up health endpoint on admin host" || bad "admin /up" "code $c want 404"
c=$(code "$ADMIN_BASE/_debugbar/open"); [ "$c" != "200" ] && ok "no debugbar" || bad "debugbar exposed" "$c"

echo
echo "RESULT: $PASS passed, $FAIL failed"
[ "$FAIL" = "0" ]
