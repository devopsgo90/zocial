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
