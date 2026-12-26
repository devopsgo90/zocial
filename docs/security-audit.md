# Zocial — Production Security Audit (TASK-189)

Date: 2026-12-24 · Server: production (`APP_ENV=production`, nginx :80)
Evidence layers: automated tests (`tests/Feature/SecurityHardeningTest.php`,
`ApiIntegrationTest.php`, `AuthenticationTest.php`), live probes
(`deploy/security-probes.sh`), config review.

## OWASP Top 10 walkthrough

| # | Risk | Status | Evidence |
|---|------|--------|----------|
| A01 | Broken Access Control | ✅ Mitigated | Policies for Post/Comment/Conversation/Group/User; tests: `test_strangers_cannot_edit_or_delete_others_posts`, `test_non_participant_cannot_read_thread`, `test_cannot_touch_another_users_notification`, `test_policies_reject_cross_user_actions`, `test_private_post_hidden_from_feed_of_friends_and_like_forbidden`, groups privacy suite. Live: guest JSON → 401, guest HTML → 302 to login. |
| A02 | Cryptographic Failures | ✅ Mitigated | bcrypt cost-12 (test asserts shipped config), auto-rehash on cost change, password min rules + `current_password` on change, reset tokens single-use 24 h. TLS: self-signed on :8443 (TLS 1.2/1.3, HSTS there); **follow-up:** replace with CA cert when DNS exists (443 is occupied by the pre-existing management service). |
| A03 | Injection | ✅ Mitigated | Eloquent/parameter binding everywhere; raw SQL only with bound params; tests: `test_sql_injection_payloads_are_harmless`; full-text search uses bound `plainto_tsquery`. pgsql driver + prepared statements verified live. |
| A04 | Insecure Design | ✅ Mitigated | Visibility model enforced at query level (`Post::visibleTo`, single gate per requirement), rate-limited writes per surface, 30-day deletion grace, duplicate-request/self-request guards. |
| A05 | Security Misconfiguration | ✅ Mitigated | `APP_DEBUG=false`; `.env` 600; directory-listing off; sensitive paths 403/404 live (`/.env`, `/.git`, `/vendor`, `/storage/logs`, `/_envtest.php`); X-Powered-By hidden; framework debug routes absent in prod. **Finding (fixed in phase-13 script):** `server_tokens off` to hide nginx version (currently reports `nginx/1.28.3`). |
| A06 | Vulnerable Components | ✅ Current | PHP 8.5.4, Laravel 13.x, node 26, PG 18, Redis 7.x; `composer audit`/`npm audit` clean (0 vulnerabilities at last install). Update cadence: `deploy/deploy.sh` runs the normal `composer install` path. |
| A07 | Auth & Session Failures | ✅ Mitigated | Session rotation on login/logout (tests in AuthenticationTest), login throttle 5/min/email+IP (live 6th attempt → 429 ✅), register 3/min, reset 3/min, session driver redis httpOnly `zocial-session`, `SameSite=Lax`. **Follow-up at go-live:** set `SESSION_SECURE_COOKIE=true` together with `FORCE_HTTPS=true`. |
| A08 | Software & Data Integrity | ✅ Mitigated | Upload whitelist by *detected* MIME, not client claims: tests `test_executable_disguised_as_image_is_rejected…`, `test_double_extension_php_disguise_rejected` (`evil.php.png` rejected), UUID storage names, no symlinked public storage (media streamed through auth-guarded controller). |
| A09 | Logging & Monitoring | ✅ Mitigated | Structured app logs (daily, 14 files, logrotate), nginx access/error per vhost, PHP-FPM slow log, `/health` (DB/Redis/storage/queue, booleans only — `HealthAndMaintenanceTest` asserts no internals leak), queue backlog visible via `/health` probe + systemd unit; scheduler log for maintenance. |
| A10 | SSRF / Redirect failures | ✅ Mitigated | No user-controlled outbound fetches; `redirect()->intended()` only from session (guest `/feed` Location verified same-host); CSP `default-src 'self'`, `form-action 'self'`, `base-uri 'self'`, `frame-ancestors 'none'`, script without `unsafe-eval`/`unsafe-inline` (style inline needed by Tailwind). |

## CSRF & XSS

- Every state-changing route runs `web` + `VerifyCsrfToken`: live probe
  POST without token → **419** ✅ (tests: `test_csrf_cookie_endpoint_and_meta_token_present`,
  `test_form_request_validation_surfaces_errors`).
- User content is escaped by React rendering and never re-emitted as raw
  markup: `test_user_content_never_leaks_as_raw_script_markup` covers
  `<script>`/`onerror` payloads stored → rendered.

## Rate limits (live-verified where applicable)

| Surface | Limit | Verified |
|---|---|---|
| login | 5 / min / email+IP | live 429 ✅ |
| register | 3 / min / IP | test ✅ |
| password reset | 3 / min / IP | test ✅ |
| posts | 10 / min / user | test ✅ |
| comments | 10 / min / user | test ✅ |
| messages | 30 / min / user | config ✅ |
| social writes | 30 / min / user | config ✅ |
| broadcast API | 60 / min / user | config ✅ |

## Findings from this audit (actioned)

1. **HTTPS forced without a serving certificate** — production used
   `URL::forceScheme('https')` unconditionally while :443 belongs to another
   service; guests got redirected to an unreachable https origin. Fixed:
   `config('app.force_https')` gate (default false) + CSP
   `upgrade-insecure-requests` only when enforced. Flip `FORCE_HTTPS=true`
   at go-live (launch checklist).
2. **nginx version disclosure** — `server_tokens off` added to
   `deploy/setup-root-phase13.sh`.
3. Validation/auth exceptions rendered as generic 500 when
   `APP_DEBUG=false` (fixed in phase 12: `bootstrap/app.php`), which also
   would have hidden 403 semantics from clients.

## Post-deployment re-verification (2026-12-24, after root script activation)

- `Server: nginx` — version no longer disclosed (server_tokens off live).
- TLS :8443 verified: `openssl s_client` → TLSv1.3 / TLS_AES_256_GCM_SHA380,
  HTTP/2, HSTS `max-age=31536000; includeSubDomains` (app) + nginx variant;
  `/health` answers over https; TLS1.2 floor only.
- Full probe set re-green: sensitive paths 403/404, CSRF 419, guest JSON
  401, login throttle 429 on attempt 6, same-host redirects.
- Known cosmetic: security headers arrive twice on PHP responses (app
  middleware + edge mirror from phase 11 design — identical values; edge copy
  is what static/404 responses rely on).

## Domain cutover — final state (2026-12-24, post-launch-audit)

- https://zocial.live (+ www) served by nginx :443, Let's Encrypt cert
  (auto-renew `certbot.timer` + deploy-hook reload), TLSv1.3, HSTS, HTTP/2.
  `:80` 301-redirects for the domain; `FORCE_HTTPS` + secure cookies on.
- Wazuh dashboard relocated to `127.0.0.1:8444` (loopback; SSH tunnel only),
  freeing :443 without disabling the monitoring stack.
- Full probe suite re-run over TLS: sensitive paths 403/404, CSRF 419,
  guest JSON 401, login throttle 429, https-only session cookie.
- Remaining watch items now live in `docs/launch-checklist.md` §9.

## Owner Admin Portal — A9 hardening pass (2026-12-26)

Scope: the whole admin surface added in phases A1–A8 (host
`admin.zocial.live`, guard `owner`, Inertia console). Evidence layers:
`AdminAuthorizationMatrixTest`, `AdUploadAttacksTest`,
`ModerationBypassTest`, `AdminAuditCoverageTest`, plus the new
`deploy/admin-security-probes.sh` live suite (28 checks, run against the
dev server: 28/28).

| Control | Status | Evidence |
|---|---|---|
| A01 Authorization matrix | ✅ | Every admin-host route probed as {guest, social user, owner-without-2FA, owner}; only the last column reaches the handler (217 assertions incl. entry-route bounces; `admin.users` exposes no delete verb at all — route-table test). |
| A03 Injection | ✅ | Portal queries are Eloquent/bound; audit viewer filters bind; `test_sql_injection_payloads_are_harmless` still green. |
| A05 Misconfiguration | ✅ fixed | Findings F-A9-2/F-A9-3 below (framing headers, `/up`, `robots.txt` on the admin host). |
| A07 Auth/Session | ✅ | Dedicated `zocial_owner_session` cookie (HttpOnly, SameSite=Strict, Secure over TLS, distinct name/domain so a leaked public cookie cannot replay), idle+absolute expiry, 2FA marker enforced fail-closed, login throttle live-verified (429 ≤7 attempts), reauth window for 2FA management. |
| A08 Upload integrity | ✅ | `AdUploadAttacksTest` (11 tests/76 assertions): PHP-as-jpeg/mp4 rejected at content sniff, GIF polyglot at the mimes gate, PNG+PHP trailer rejected by strict decode (control upload without trailer stores fine — proves content-driven rejection), SVG refused, oversized refused at the RUNTIME limit, >duration video refused via ffprobe probe, stored names are server-generated UUIDs under `ads/`, streams always `image/*`/`video/*` + `nosniff`. |
| Content hiding (moderation) | ✅ | `ModerationBypassTest`: hidden post indistinguishable from nonexistent (404 shape) for friends/strangers while the author keeps a marked channel; comment/like/share entry points refused with zero rows written; no leak via feed/search; approved→edited post re-enters review; group membership refusal precedes moderation logic. |
| Audit completeness | ✅ | `AdminAuditCoverageTest`: mutating-route set is locked to a reviewed matrix; every one writes an audit row. |

### Findings from this pass (actioned)

- **F-A9-1 (fixed, deployed):** a corrupted/hand-edited
  `advertisements.media_path` (e.g. `../../../…`) made both media-stream
  routes throw `League\Flysystem\PathTraversalDetected` → 500. Both
  controllers now `abort(404)` on any path outside the `ads/` prefix before
  touching the filesystem. Regression-tested.
- **F-A9-2 (fixed):** admin pages answered with `X-Frame-Options:
  SAMEORIGIN` (site default) and no `X-Robots-Tag`, contradicting ADM-13.
  `SecureHeaders` now emits `DENY` + `noindex, nofollow` whenever the
  request host is the admin domain. `deploy/setup-root-admin-vhost.sh` was
  also tightened (nginx-level DENY/noindex so static responses match) —
  **owner action: rerun `sudo bash deploy/setup-root-admin-vhost.sh`**.
- **F-A9-3 (fixed):** `/up` (framework health, previously registered
  middleware-free) and `public/robots.txt` answered on the admin host.
  `/up` is now an ordinary web-group liveness route so the host boundary
  404s it; the vhost script gained `location = /robots.txt { return 404; }`
  (same rerun as F-A9-2 covers it).
- **Harness note (not a vulnerability):** two full-suite "regressions" in
  this project were traced to two phpunit/server processes sharing
  `zocial_test` (and one Authenticate::shouldUse carry-over inside a single
  test process). Rules recorded: one test process at a time; reset the
  default guard before cross-host assertions in a single test.

### Live re-verification checklist (run after the vhost rerun)

```sh
deploy/admin-security-probes.sh          # production: expect 28/28 (no DEV flag)
```

### Production probe run (2026-12-26 06:02Z, post-A9 deploy)

`deploy/admin-security-probes.sh` against zocial.live + admin.zocial.live:
**30/31 PASS**. The one remaining FAIL is `public/robots.txt` answered by
nginx on the admin host — a static file that predates any PHP routing, so
it disappears only when the owner reruns the tightened
`deploy/setup-root-admin-vhost.sh` (adds `location = /robots.txt { return
404; }`, nginx-level XFO DENY + noindex; app-level headers already pass).

The run also surfaced a deployment gap: production `.env` lacked
`ADMIN_DOMAIN`, so `config:cache` baked the default `admin.localhost` and
the whole portal 404'd on its real hostname. Fixed by appending
`ADMIN_DOMAIN=admin.zocial.live` + rebuilding config/route/view caches.
`deploy/deploy.sh` caches config, so any future host rename needs the env
key plus a cache rebuild — noted in docs/launch-checklist.md.
