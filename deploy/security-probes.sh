#!/usr/bin/env bash
# TASK-189 live security probes (read-only; run against production nginx)
BASE=${1:-https://zocial.live}

echo "== response headers =="
curl -sI "$BASE/" | grep -iE '^(server|x-powered|x-frame|x-content|referrer|permissions|content-security|cache-control)' || true

echo "== sensitive-path probes =="
for p in /.env /storage/logs/laravel.log /.git/config /_envtest.php /vendor/autoload.php /artisan; do
  code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE$p")
  echo "$p -> $code"
done

echo "== CSRF enforcement =="
curl -s -o /dev/null -w 'POST /auth/login without token -> %{http_code}\n' \
  -X POST "$BASE/auth/login" --data-urlencode 'email=x@x.x' --data-urlencode 'password=y'

echo "== guest JSON auth =="
curl -s -o /dev/null -w 'GET /notifications/count (json, guest) -> %{http_code}\n' \
  -H 'Accept: application/json' "$BASE/notifications/count"

echo "== login rate limit (expect 429 after 5) =="
TOKEN=$(curl -s -c /tmp/secaudit-jar.txt "$BASE/auth/login" | grep -o 'name="csrf-token" content="[^"]*"' | cut -d'"' -f4)
for i in 1 2 3 4 5 6; do
  code=$(curl -s -b /tmp/secaudit-jar.txt -c /tmp/secaudit-jar.txt -o /dev/null -w '%{http_code}' \
    -X POST "$BASE/auth/login" -d "_token=$TOKEN&email=nope@zocial.local&password=wrongpass1")
  echo "attempt $i -> $code"
  TOKEN=$(curl -s -b /tmp/secaudit-jar.txt -c /tmp/secaudit-jar.txt "$BASE/auth/login" | grep -o 'name="csrf-token" content="[^"]*"' | cut -d'"' -f4)
done
rm -f /tmp/secaudit-jar.txt

echo "== redirect targets (no open redirect) =="
curl -s -o /dev/null -w 'guest /feed Location: %{redirect_url}\n' "$BASE/feed"
