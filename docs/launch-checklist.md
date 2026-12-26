# Zocial — Production Launch Checklist (TASK-190)

Gate for go-live. Run top-to-bottom; every section has an objective check.
Status column at the bottom records the launch.

## 0. Prerequisites / access

- [ ] SSH as `hermes`; `sudo -i` available for root steps
- [ ] `.deploy-creds` (600) + `~/.zocial-backup-key` (600) present on host
- [ ] `sudo bash deploy/setup-root-phase13.sh` executed cleanly
- [ ] `sudo bash deploy/setup-root-phase11.sh` executed (OPcache JIT/preload,
      PG slow-query log, edge security headers)

## 1. DNS & TLS

- [x] Domain A record → host IP — `zocial.live` + `www` → 159.65.3.71 (verified 2026-12-24)
- [x] Let's Encrypt issued via `deploy/setup-root-certbot.sh` (webroot): CN=zocial.live,
      issuer Let's Encrypt, valid to 2027-03-24, auto-renew `certbot.timer` + nginx reload hook
- [x] App owns :443 (nginx, LE cert, HTTP/2, HSTS); :80 → :443 301 for the
      domain (IP-only HTTP remains as fallback). Wazuh dashboard relocated to
      `127.0.0.1:8444` — tunnel: `ssh -L 8444:127.0.0.1:8444 <host>` →
      `https://localhost:8444`
- [x] TLS probe: TLSv1.3 / TLS_AES_256_GCM_SHA380, HSTS header confirmed live
- [x] `.env` set: `APP_URL=https://zocial.live`, `FORCE_HTTPS=true`,
      `SESSION_SECURE_COOKIE=true` + config/route/view/event caches rebuilt;
      `zocial-session` cookie verified `Secure=TRUE`, guest redirects https
- [x] Smoke: full login→feed→JSON flow over https green (curl jar);
      183 PHPUnit + 25 Vitest green post-cutover. (Devtools mixed-content pass:
      quick browser check recommended during 48h watch — assets are same-origin CSP `self`)

## 2. Environment configuration

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` set, `APP_URL` correct
- [ ] `chmod 600 .env`
- [ ] `php artisan about` — no red flags, correct env
- [ ] `php artisan migrate --force` reports nothing pending

## 3. Caches

- [ ] `php artisan optimize` (config+route+view) done after last code change
- [ ] `php artisan event:cache` done
- [ ] With `validate_timestamps=0`: any deploy ends with
      `systemctl reload php8.5-fpm` (deploy.sh does this)

## 4. Queue & scheduler

- [ ] `systemctl status zocial-queue` — active (running), user hermes
- [ ] `php artisan queue:monitor default 100` exits 0 (backlog below max)
- [ ] Media pipeline E2E: upload a photo as a test user →
      `post_media.variants` JSON populated, `/media/posts/photos/…webp` serves
- [ ] crontab (`crontab -l`): `* * * * * flock … schedule:run …` present,
      `storage/logs/scheduler.log` grows once/minute
- [ ] `php artisan schedule:list` shows `zocial:purge-deleted` + `queue:prune-failed`

## 5. Backups & recovery

- [ ] `bash deploy/backup.sh` runs; three artefacts land in
      `/home/hermes/backups/zocial/daily/` (db .enc, redis .rdb.enc, media .tar.gz.enc)
- [ ] Cron `0 3 * * * …backup.sh…` installed; `~/backups/backup.log` shows success
- [ ] **Restore drill (quarterly):** decrypt newest dump,
      `pg_restore --clean --if-exists -d zocial_restoretest < dump` into the
      spare DB (never into production or zocial_test), then
      `psql -d zocial_restoretest -c 'select count(*) from users'` > 0
- [ ] Off-box copy: `rclone`/`rsync` of `~/backups/zocial/weekly/` to remote
      (object storage) — the VPS is not a backup location

## 6. Monitoring & error tracking

- [ ] `curl -s http://127.0.0.1/health` → `{"status":"ok"…}`, all checks true
- [ ] `curl -s http://127.0.0.1:8080/nginx-status` (loopback) responds
- [ ] `curl -s "http://127.0.0.1/fpm-status?full"` (loopback) responds
- [ ] External uptime check hitting `/health` every 60 s (UptimeRobot/etc.)
- [ ] Error tracking choice: log-based (`tail -f storage/logs/laravel-*.log`
      alerts on ERROR) or push to Sentry/Honeybadger + DSN in `.env`
- [ ] Disk watchdog: `df -h` alert at 80% (logs/backups growth)
- [ ] `logrotate -d /etc/logrotate.d/zocial` validates

## 7. Rollback plan

1. `bash deploy/deploy.sh --rollback` → restores latest code snapshot,
   rebuilds, migrates only forward-safe, `php artisan up`
2. DB rollback: decrypt daily dump → restore into a maintenance DB, inspect,
   or (destructive, last resort) `pg_restore --clean` into production during
   `php artisan down --secret=…`
3. Verification after any rollback: `composer test` + `deploy/security-probes.sh`
   + `/health` green

## 8. Final security pass

- [ ] `bash deploy/security-probes.sh` — 403/404s, 419 CSRF, 429 login throttle,
      401 guest JSON all reproduce
- [ ] `bash deploy/benchmark.sh` — feed < 200 ms, profile < 150 ms medians
- [ ] `composer test` + `npm run test:frontend` green
- [ ] Docs current: `docs/security-audit.md`, `docs/api.md`, `README.md`

## 9. Go-live & watch (first 48 h — requirement §10)

- [ ] Register real admin account, verify email — NOTE 2026-12-24: email
      verification gate is OFF (`REQUIRE_EMAIL_VERIFICATION=false`, SMTP not
      yet configured); re-enable the flag right after SMTP ships (checklist §5)
- [ ] Watch `/health`, error log tail, `queue:monitor`, nginx 4xx/5xx rates
      at hours 1, 6, 24, 48
- [ ] First scheduled backup fires (03:00 UTC) and verifies

| | |
|---|---|
| Launched by | ____ |
| Date/time | ____ |
| Snapshot id used | ____ |
| Notes | ____ |

## Admin portal host configuration (added 2026-12-26, A9/A10)

- Production `.env` must define `ADMIN_DOMAIN=admin.zocial.live`; admin
  routes bind to that hostname and `config:cache` bakes it — a missing key
  silently 404s the entire portal (hit during A9 prod probes; fixed).
- After any change to that key: `php artisan config:cache route:cache
  view:cache` (or a full `deploy/deploy.sh`).
- Owner root step: rerun `sudo bash
  deploy/setup-root-admin-vhost.sh` (tightened in A9: nginx-level
  X-Frame-Options DENY, X-Robots-Tag noindex, `location = /robots.txt
  return 404`, `location = /up return 404`).
- Verify: `deploy/admin-security-probes.sh` -> expect 31/31 PASS
  (30/31 before the vhost rerun).
