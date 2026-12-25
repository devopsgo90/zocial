# Zocial Owner Admin Portal — Technical Assessment & Implementation Plan

Status: **PLAN — awaiting owner approval. No production change has been made.**
Date: 2026-12-25 · Target: `https://admin.zocial.live` · Scope: extension of the existing Zocial app.

Everything in Part A was read from the running system on 2026-12-25 (source tree,
`php artisan migrate:status`, read-only SQL, nginx/systemd/FPM config, DNS, live HTTP).
Nothing was written to the database, nginx, systemd or the application code.

---

## Part A — Assessment of the existing system

### A.1 Architecture

Single Laravel monolith serving a React SPA through Inertia; one code tree, one
PostgreSQL database, one Redis, one PHP-FPM pool, one nginx.

```
Browser ─HTTPS:443─▶ nginx 1.28 ─FastCGI─▶ php8.5-fpm pool "zocial" (user hermes, 24 children)
                                              │
                        ┌─────────────────────┼──────────────────────┐
                        ▼                     ▼                      ▼
                 PostgreSQL 18.7        Redis 8.0.5            storage/app/media
                 db "zocial" (14 MB)    cache+session+queue    (private disk, 8.4 MB)
                                        512 MB, allkeys-lru
                                              │
                               zocial-queue.service (queue:work redis)
                               cron: schedule:run every minute, backup 03:00
```

- The repository directory `/home/hermes/projects/zocial` **is** the production
  docroot. OPcache has `validate_timestamps=1, revalidate_freq=2`, so any file
  edited there is live within ~2 seconds. Config and routes are cached
  (`bootstrap/cache/config.php`, `routes-v7.php`).
- No WebSocket server: `BROADCAST_CONNECTION=log`, `laravel/reverb` is not
  installed. The "real-time" layer is `useRealtime.ts`, a 30 s poll of
  `/notifications/count`. No Inertia SSR process either.

### A.2 Technology stack (installed versions)

| Layer | Installed | Note |
|---|---|---|
| PHP | 8.5.4 (FPM + CLI) | ext: gd, imagick, redis, pdo_pgsql, intl, sodium, FFI, pcntl, exif, opcache |
| Laravel | 13.49.0 | `requirement.md` §5 still says 12.x — stale |
| Inertia | inertia-laravel 3.8.0 / @inertiajs/react 3.12.0 | §5 says 2.x — stale |
| Auth | session guard `web` + Sanctum 4.5.0 (broadcast auth only) | no Fortify/Breeze/Jetstream |
| React / TS | 19.3.1 / 7.1.2 | |
| Vite / Tailwind | 8.4.5 / 4.3.5 (`@theme` tokens, primary `#7c3aed`) | |
| Icons | lucide-react 1.96.0 | |
| Images | intervention/image 4.4.4 (GD driver) | |
| Tests | PHPUnit 12.5.50 (185 tests), Vitest 5.1.2 | tests use DB `zocial_test` |
| PostgreSQL / Redis / nginx | 18.7 / 8.0.5 / 1.28.3 | all loopback-only except nginx |
| Tools | ffmpeg + ffprobe present; Node 26.15.1; npm 12.2.2 | |
| Not present | Reverb, SSR, chart library, 2FA library, any moderation code | |

### A.3 Database (24 migrations, all ran)

Live row counts: users 55 (0 trashed, 0 inactive, 52 verified) · posts 588
(text 319 / photo 169 / video 100) · comments 1,900 · likes 7,251 (3,528 post +
3,723 comment) · shares 0 · post_media 269 · reports 0 · groups 12 · messages 134.

Models relevant to the portal:

| Concept | Table / model | Notes |
|---|---|---|
| User | `users` / `User` | `is_active` bool, `last_seen_at`, soft deletes; route key = `username` |
| Post | `posts` / `Post` | `type`, `visibility` (public/friends/private), `group_id`, `shared_post_id`, counters, soft deletes |
| Comment | `comments` / `Comment` | `body`, `parent_id`, soft deletes |
| Like | `likes` / `Like` | polymorphic (`likeable_type` = Post or Comment); rows are **deleted** on unlike |
| Share | `shares` / `Share` | plus a repost row in `posts` (`shared_post_id`) |
| Media | `post_media` / `PostMedium` | files on private `media` disk, streamed by `MediaController` |
| Report | `reports` / `Report` | forward-compat table, no UI, 0 rows |

There is **no** moderation status, no admin/role column, no ads table, no audit
table, no metrics history. No index leads with `created_at` on `users`, `likes`,
`posts` or `comments`.

The visibility gate is `Post::scopeVisibleTo()` / `Post::isVisibleTo()`. Post read
paths: `FeedService`, `ExploreController`, `SearchController`, `TrendingService`,
`GroupController@show`, `PostController@show` (policy), `ProfileController@show`
(own query, does not use the scope), `PostResource.shared_post`, `MediaController`.

### A.4 Authentication

- One guard (`web`, session driver, Redis sessions, 120 min, host-only cookie —
  `SESSION_DOMAIN=null`, `Secure`, `HttpOnly`, `SameSite=lax`).
- Login: `AuthenticatedSessionController@store`, `Auth::attempt` with
  `is_active => true`, session regenerate, `throttle:login` (5/min per
  email+IP and per IP). Logout invalidates session + regenerates token.
- Public registration exists (`/auth/register`); email verification is switched
  off (`REQUIRE_EMAIL_VERIFICATION=false`); `MAIL_MAILER=log` — **no email leaves
  this server**, so e-mail based 2FA or e-mail password reset is not usable.
- No MFA, no roles, no admin concept. Authorization is via Policies
  (`$this->authorize()`), CSRF via the standard web middleware.
- `is_active` is only checked at login and in user lookups; a user who is
  deactivated while logged in keeps a working session.

### A.5 Deployment

- nginx: one file `/etc/nginx/sites-available/zocial` with five `server` blocks
  (`:80 default_server`, `:8443 ssl`, `127.0.0.1:8080` stub_status, `:443 ssl`
  for `zocial.live www.zocial.live`, `:80` redirect). Let's Encrypt cert for
  `zocial.live` (webroot mode, `certbot.timer` active). Wazuh dashboard was moved
  to `127.0.0.1:8444`; nginx owns 443.
- `client_max_body_size 110M`; PHP `upload_max_filesize=100M`, `post_max_size=110M`.
- User `hermes` has no sudo: root-level changes go through `deploy/setup-root-*.sh`
  scripts that the owner runs.
- DNS: `zocial.live`, `www.zocial.live` → 159.65.3.71. **`admin.zocial.live` has no
  DNS record.**
- Live check: `https://zocial.live/health` → 200.

### A.6 Resources

4 vCPU · 7.9 GB RAM (2.4 GB available, 744 MB swap in use; Wazuh's JVM holds
~3 GB) · disk 155 GB (130 GB free) · load 0.46 · Redis 1.1 MB of 512 MB.
RAM is the scarce resource: the design must not add resident daemons.

### A.7 Findings that affect this project

| # | Finding | Evidence | Consequence |
|---|---|---|---|
| F1 | **Queue worker is not running.** | `zocial-queue.service` inactive since 2026-12-24 23:01 UTC, exit 0; unit has `--max-time=3600` with `Restart=on-failure`, so a clean hourly exit is never restarted. 2 `GenerateMediaVariants` jobs are waiting; 0 of 269 media rows have variants or thumbnails. | Automated moderation of media runs on the queue. Unit needs `Restart=always` (root). |
| F2 | **Media authorization bug.** | `MediaController@show` builds `file_path = ? OR (thumbnail_path = ? AND EXISTS visible post)` (SQL dumped). The visibility check is skipped for every original file. 101 media rows belong to friends/private posts. | Any logged-in user holding a file path can fetch it. Must be fixed for "flagged content not reachable through media URLs". |
| F3 | Editing files in the production tree goes live in ~2 s; running the test suite with a cached config would point `RefreshDatabase` at production. | OPcache settings; `composer test` clears the config cache first for that reason. | Development must happen in a separate working copy. |
| F4 | Suspension is not enforced on existing sessions. | A.4 | Needs request-time middleware. |
| F5 | Self-deactivation is a soft delete that the user can undo by logging in. | `SettingsController@deactivate`, login controller restore path | Owner suspension needs its own column, not `is_active`/`deleted_at`. |
| F6 | No outbound mail. | `MAIL_MAILER=log` | 2FA must be TOTP; owner password recovery must be a server-side command. |
| F7 | Routes without a domain constraint answer on every hostname. | `routes/web.php` | The admin host would serve the social app and vice versa unless a host boundary is enforced in code. |
| F8 | Unlikes delete rows. | `PostLikeController` | "Likes over time" from the `likes` table undercounts past activity; history must be sampled as it happens. |

---

## Part B — Implementation plan

### B.1 Guiding rules

1. Same codebase, same database, same Redis, same FPM pool, same nginx. No new
   framework, no new daemon, no Docker.
2. Additive schema only: new tables, new nullable/defaulted columns, new indexes.
   No drop, rename or type change. Existing rows keep their meaning.
3. Development in an isolated clone (`~/projects/zocial-dev`, branch
   `feature/admin-portal`, own `.env` bound to `zocial_test`); the production tree
   is touched only in Phase A10, after a backup, through `deploy/deploy.sh`.
4. Every admin route is authorized on the server; the UI is never the control.
5. Fail closed for moderation; fail open for nothing.

### B.2 Database changes (all additive)

New tables:

| Table | Purpose | Key columns |
|---|---|---|
| `owner_accounts` | The single administrator credential | `id` (CHECK `id = 1`), `name`, `email` unique, `password`, `two_factor_secret` (encrypted), `two_factor_recovery_codes` (encrypted), `two_factor_confirmed_at`, `last_login_at`, `last_login_ip` |
| `admin_audit_logs` | Append-only trail | `action`, `target_type`, `target_id`, `metadata` jsonb, `ip`, `user_agent`, `created_at`; index (`action`,`created_at`), (`target_type`,`target_id`) |
| `admin_settings` | Owner-tunable config | `key` PK, `value` jsonb, `updated_at` |
| `metric_snapshots` | Chart history | `bucket_at` timestamptz, `resolution` (`1m`/`1h`), `online_users` (nullable), `online_peak`, `registrations`, `posts`, `likes`, `comments`, `shares`; PK (`resolution`,`bucket_at`) |
| `content_moderations` | Current verdict per item | morph `moderatable`, `status`, `categories` jsonb, `risk_score` numeric(4,3), `provider`, `decided_by_owner`, `decision_note`, timestamps; unique morph |
| `moderation_events` | Full history | `content_moderation_id` FK, `event` (submitted/auto_safe/auto_flagged/error/approved/rejected/removed), `payload` jsonb, `created_at` |
| `advertisements` | Ads | `title`, `description`, `format` (banner/video), `placement`, `media_path`, `mime_type`, `file_size`, `width`, `height`, `duration_seconds`, `destination_url`, `starts_at`, `ends_at`, `is_active`, soft deletes; index (`placement`,`is_active`,`starts_at`,`ends_at`) |
| `ad_daily_stats` | Ad analytics | `advertisement_id` FK, `date`, `impressions`, `clicks`; unique (`advertisement_id`,`date`) |

New columns on existing tables:

| Table | Column | Default | Effect on existing rows |
|---|---|---|---|
| `posts` | `moderation_status` varchar(20) NOT NULL + CHECK, indexed | `'approved'` | All 588 stay published. Constant default = metadata-only change in PG 18. |
| `comments` | `moderation_status` (same) | `'approved'` | All 1,900 stay published. |
| `users` | `suspended_at` timestamptz NULL, `suspension_reason` text NULL | NULL | Nobody suspended. |

New indexes: btree on `created_at` for `users`, `posts`, `comments`, `likes`
(sampler and range charts). Tables are a few thousand rows; creation is instant.

Per-row impression/click tables are deliberately not created: daily counters
hold the same reportable facts at a fraction of the storage.

### B.3 Admin authorization design

**Identity.** The owner is a row in `owner_accounts`, not a row in `users`.
A social account can therefore never become an administrator through a mass
assignment bug, a profile edit or a SQL slip on a role flag, and the CHECK
constraint makes a second administrator impossible at the database level.
A second session guard `owner` (same Laravel session machinery, provider =
`OwnerAccount` model) authenticates it.

**Provisioning.** `php artisan zocial:owner:provision` — interactive, hidden
password input, refuses to run if a row exists. Companion commands
`zocial:owner:reset-password` and `zocial:owner:reset-2fa` are the only recovery
path (server shell access = proof of ownership). No registration, invitation or
role UI exists anywhere; no credential is ever in source, `.env` or JS.

**Host boundary.** Admin routes live in `routes/admin.php` under
`Route::domain(config('admin.domain'))`, names prefixed `admin.`. A small
`EnforceHostBoundary` middleware returns 404 for any non-admin route requested on
the admin host and for any admin route on another host. The admin host uses its
own session cookie (`zocial_owner_session`, host-only, `Secure`, `HttpOnly`,
`SameSite=Strict`), so a `zocial.live` session is never sent to it.

**Per-request checks** (middleware stack on every admin route and JSON endpoint):
`EnforceHostBoundary` → optional IP allowlist (`admin_settings` / env, off by
default) → `auth:owner` → `EnsureTwoFactorConfirmed` → idle timeout (30 min) and
absolute lifetime (12 h) → CSRF. Mutating actions additionally re-check through
a Gate so a missing middleware cannot silently open a route; an automated test
walks the route table and asserts every `admin.*` route carries the stack.

**Login.** Password (bcrypt 12) then TOTP (RFC 6238) or a one-time recovery code.
Rate limit 5/min per IP plus progressive lockout; generic error text; session ID
regenerated on login and after 2FA; logout invalidates the session. 2FA
enrollment is forced on first login. Sensitive actions (2FA reset, password
change, allowlist edit) require password re-entry.

**Audit.** `AuditLogger::record()` is called inside the same DB transaction as
each mutation, plus login success/failure, logout, 2FA events and setting
changes. The application has no code path that updates or deletes audit rows.

New dependencies: `pragmarx/google2fa` (TOTP) and `bacon/bacon-qr-code`
(server-rendered SVG QR). Both pure PHP, no daemon. Fortify is not used: it would
register public auth routes on the user site.

### B.4 Live monitoring design

**Transport: AJAX polling.** Reverb is not installed; adding it means a new
resident process and nginx upgrade rules for one viewer. Polling endpoints are
Redis-cached, so cost is bounded regardless of open tabs.

| Data | Interval (configurable) | Source |
|---|---|---|
| Online users + summary cards | 10 s | Redis ZSET + cached counts |
| Live activity lists | 15 s | indexed `ORDER BY created_at DESC LIMIT 10` |
| Charts | on filter change, then every 60 s | `metric_snapshots` |

Polling pauses while the tab is hidden; responses carry `generated_at`, shown as
"Last updated"; a failed poll keeps the previous data and shows a stale badge.

**Three separate definitions** (labelled as such in the UI):

- *Total Registered Users* — `count(users)` excluding soft-deleted.
- *Online now* — distinct user IDs seen in the last **120 s**.
- *Recently active* — `last_seen_at` within 24 h (and 7 d / 30 d variants).

**Presence.** `TouchLastSeen` gains one `ZADD zocial:presence <now> <userId>`
per authenticated request. The user site already polls every 30 s, which acts as
the heartbeat for idle open tabs. Online = `ZCOUNT` over the last 120 s; a user
with five tabs is one member, so there is no double counting; stale members are
trimmed by the sampler. No extra database write (the existing once-per-minute
`last_seen_at` update is unchanged).

**History.** `zocial:metrics:sample` runs every minute from the existing
scheduler cron and writes one `1m` row: online users at that instant, plus rows
created in that minute for registrations, posts, likes, comments and shares.
Heartbeats are never stored individually. Minute rows older than 90 days are
rolled into `1h` rows (sum for activity, max and average for online), then
deleted. History therefore survives Redis flushes, restarts and deploys.

A one-off backfill fills past buckets for registrations, posts, comments and
likes from real `created_at` values. `online_users` for the time before
deployment stays `NULL` — it was never measured and is not invented.

**Series API.** Range → interval mapping: 1 h → 1 min · 6 h → 5 min · 24 h →
15 min · 7 d → 1 h · 30 d → 1 d · 90 d → 1 d · custom → smallest interval that
yields ≤ 200 points. Aggregation is `date_bin()` in PostgreSQL. Empty buckets are
returned as `null` and drawn as gaps. Peak and lowest online values are computed
from the same series and reported with their timestamps.

**Charts.** Recharts 3.x (peer range includes React 19; SVG output, works under
the existing `script-src 'self'` CSP). Online users = purple area; registrations
= purple line; posts = blue-violet line; likes = pink-purple line; comments and
shares = two-series chart. Tooltips, legend, responsive containers, animated
dataset updates without remount. The admin UI is a separate Vite entry
(`resources/js/admin.tsx`), so no admin code or chart library ships to
`zocial.live` visitors.

**Accuracy notes shown in the UI.** Cumulative totals and period activity are
separate cards. "Likes over time" counts like events sampled each minute; a like
removed within the same minute it was given is not counted.

### B.5 Content moderation architecture

**Status field.** `moderation_status` on `posts` and `comments`:
`pending` → `approved` | `flagged` → `approved` | `rejected`; `approved` →
`removed`. Mapping to the requested lifecycle: DRAFT = unsent composer state
(Zocial has no stored drafts and none are added) · SUBMITTED = `pending` ·
SAFE = `approved` · FLAGGED = `flagged` · REJECTED = `rejected` · Remove
Published Content = `removed`.

**Enforcement.** An Eloquent global scope on `Post` and `Comment` limits every
query to `approved` rows, plus the viewer's own rows (so authors see a status
badge on their own item). Because it is a global scope, any query written in
future is filtered by default. Admin code opts out explicitly. In addition:

- `MediaController`: rewritten gate (fixes F2) — a file is served only when it
  belongs to a post the viewer may see **and** that post is published, or the
  viewer is its author. Covers originals, thumbnails and width variants.
- Route-model binding inherits the scope: liking, commenting on, sharing or
  opening an unpublished post returns 404 for everyone but the author.
- `PostResource` tolerates a hidden `shared_post`.
- `comments_count` and notifications to other users are applied at publish time,
  not at submission.
- Editing an approved post or comment re-submits it.
- A test enumerates every read path in A.3 with a flagged fixture.

**Pipeline** (modular, provider interface `ModerationProvider::analyze()`
returning per-category scores 0–1):

| Stage | Runs | Detects |
|---|---|---|
| Text rules (local) | in-request, < 5 ms | sexual/explicit, hate speech, harassment, threats, dangerous/illegal, custom terms. English + Indonesian lexicons, normalization (case, leetspeak, repeated letters, separators), word-boundary matching to limit false positives |
| Spam/link rules (local) | in-request | link count, shorteners, blocklisted domains, repeated identical posts, mention floods |
| Image classifier (local) | queue job | nudity / sexual content |
| Video | queue job | ffmpeg samples frames (1 per 3 s, max 12) → image classifier |
| External provider | queue job, **off unless the owner enables it** | whatever the provider covers |

Decision per item: any category ≥ its *flag* threshold → `flagged`; otherwise
`approved`. Thresholds, per-category on/off and custom terms are editable in
Settings and stored in `admin_settings`.

**Latency.** Text-only posts and comments are decided inside the request, so
safe text publishes immediately. ~~Posts with media stay `pending` (visible to
the author with a "Being reviewed" badge) until the job finishes.~~
**Amended by owner decision 2026-12-25:** media posts also publish in-request
when text rules find nothing sensitive — only SENSITIVE categories (sexual,
online gambling, violence, hate, threats, dangerous, custom terms) ever reach
the review queue. Media is held pending only when an analysis backend exists
to check it (image model configured, external provider enabled) or when the
owner explicitly turns on the strict `hold_all_media` toggle. The gambling
and violence lexicons (ID + EN) landed with this amendment.

**Fail closed.** Provider exception, timeout, missing model, unreadable file or
a job that exhausts its retries → `flagged` with category `moderation_error`.
A scheduler sweep flags anything `pending` for more than 10 minutes. Nothing is
published by default.

**Honest limits.**

- Word lists catch explicit vocabulary, not context, sarcasm or coded language.
  Expect both misses and false positives; thresholds and the review queue are
  the remedy.
- The local image model covers nudity/sexual content only. I know of no small,
  reliable local model for graphic violence or hate symbols in images. Those
  categories for images/video need either an external provider or the strict
  policy "hold all media for owner review" (available as a setting).
- Video audio is not analyzed. Frame sampling can miss short segments.
- The local image classifier is a **spike task** before commitment: run an
  open NSFW ONNX model through PHP FFI (`ankane/onnxruntime`) inside the queue
  worker, measure RSS and latency against the unit's 512 MB cap. If it does not
  fit, fall back to a short-lived subprocess; if that fails too, media defaults
  to hold-for-review. The outcome will be reported before Phase A4 proceeds.

**Moderation Center.** Tabs: Pending Review · Flagged · Approved · Rejected ·
History. Each item: content ID, creator username, type, submitted at, detected
categories, risk score, text preview, media preview (owner-only media route),
status. Actions: Approve, Reject, Remove Published Content, Review User Profile,
View History; destructive actions ask for confirmation; each decision writes
`moderation_events` + `admin_audit_logs` in one transaction and notifies the
creator through the existing notification system.

**Existing content.** The 588 posts and 1,900 comments stay `approved`. An
optional `zocial:moderation:rescan` command can run the text rules over them and
list hits for review without unpublishing anything.

### B.6 Advertisement management architecture

- **Storage.** Files go to the private `media` disk under `ads/`, outside the web
  root, UUID names, extension derived from detected content. nginx only executes
  `.php` under `public/`, so an upload can never run as code.
- **Validation.** Banner: `finfo` MIME must be JPEG/PNG/WebP, the file must decode
  as an image, and it is re-encoded (strips payloads appended to image data).
  Video: `finfo` MIME MP4/WebM, then `ffprobe` must report a video stream, an
  allowed codec and a duration within the configured maximum. Limits (defaults:
  banner 5 MB, video 50 MB, 60 s; total ad storage cap 5 GB) live in settings.
- **Scheduling.** No cron flips a flag. "Active" is evaluated at query time:
  `is_active AND starts_at <= now() AND (ends_at IS NULL OR ends_at > now())`.
  Start and end are therefore exact to the second and cannot be missed by a
  stalled scheduler. The admin list shows the derived state: Scheduled, Running,
  Expired, Paused.
- **Placements.** `feed_banner`, `feed_video` (inserted after every N posts in
  the feed), `sidebar_banner` (right column), `explore_banner`.
- **Delivery.** `GET /ads/serve?placement=` returns eligible ads (Redis-cached
  30 s). Media is streamed by an ad media route that serves a file only while its
  ad is running (owner preview goes through the admin host). Every ad card is
  labelled **Sponsored**.
- **Tracking.** Impression = card ≥ 50 % visible for 1 s, reported by a beacon;
  deduplicated per ad + viewer per 30 minutes with a Redis `SET NX`. Click =
  `GET /ads/{id}/click`, which records the click and 302-redirects to the stored
  destination (http/https only, validated at save time, never taken from the
  query string — no open redirect). Both increment `ad_daily_stats` with an
  upsert. Both are rate limited.
- **Reporting.** Impressions, clicks, CTR, status and a per-day chart per ad.
  Labelled "impressions", not "unique users".

### B.7 User management

Search (name / username / email), filters (active, suspended, deactivated), sort.
Detail page: profile, registration date, last seen, counts, recent posts with
moderation status, recent activity. Suspend (reason required) and Reactivate
with confirmation; both audited and notified. Enforcement: login refuses a
suspended account with a clear message, and an `EnsureNotSuspended` middleware on
the user site logs out a suspended user on their next request (fixes F4). No
delete action exists in the portal.

### B.8 Security considerations

| Risk | Control |
|---|---|
| Non-owner reaches admin | separate credential table + guard, host boundary, per-route stack, route-table test |
| Credential stuffing | 5/min throttle, lockout, TOTP, optional IP allowlist (app layer; nginx `allow/deny` available in the root script) |
| Session theft | host-only `Secure` `HttpOnly` `SameSite=Strict` cookie, idle + absolute timeout, regeneration |
| CSRF | standard Laravel token on every mutating admin route; verified live (419) |
| Clickjacking / indexing | `X-Frame-Options: DENY`, `frame-ancestors 'none'`, `X-Robots-Tag: noindex` on the admin host |
| Malicious upload | content sniffing, decode/re-encode, ffprobe, private disk, size and duration caps |
| Open redirect via ads | destination stored server-side, scheme allowlist |
| Stored XSS in admin views | React escaping; user content is never rendered as HTML |
| Moderation bypass | global scope, media gate, re-submission on edit, fail-closed, tests per read path |
| Data loss | additive migrations, pre-deploy `pg_dump`, `deploy.sh --rollback` |
| Leaking admin surface to users | separate Vite entry; admin bundles are only referenced by the admin host |

### B.9 VPS resource impact (estimates, to be measured in A3/A4/A10)

| Item | Cost |
|---|---|
| New resident processes | none |
| FPM | about 10 requests/min while the console is open, Redis-cached |
| Scheduler | one extra command per minute: 5 indexed range counts + 1 insert |
| PostgreSQL | `metric_snapshots` ≈ 130k minute rows (90 d) ≈ 10 MB, then ~9k hourly rows/year; audit and moderation tables grow with activity |
| Redis | presence ZSET ≈ tens of bytes per online user; ad dedupe keys with 30 min TTL |
| Queue worker | image classification is CPU-bound for a fraction of a second per image; memory to be measured in the spike against the 512 MB unit cap; ffmpeg frame extraction a few CPU-seconds per video at `Nice=5` |
| Disk | ad media, capped (default 5 GB of 130 GB free) |
| Front end | Recharts only in admin chunks; user-site bundle size unchanged |

### B.10 Deployment plan (Phase A10 — only after explicit approval)

Owner prerequisite: DNS `A admin.zocial.live → 159.65.3.71`.

1. Backup: `deploy/backup.sh` (pg_dump + media), note the snapshot ID.
2. Root script `deploy/setup-root-admin-portal.sh` (owner runs with sudo):
   - `certbot certonly --webroot -w public -d admin.zocial.live`;
   - write a **new** file `/etc/nginx/sites-available/zocial-admin` (`:80` ACME +
     redirect, `:443 ssl http2`, same root and FPM socket, stricter headers,
     optional `allow/deny`), symlink it; the existing `zocial` file is not edited;
   - set `Restart=always` on `zocial-queue.service` (fix F1);
   - `nginx -t`, then `systemctl reload nginx` (reload, not restart);
     `systemctl daemon-reload && systemctl start zocial-queue`.
3. `deploy/deploy.sh`: snapshot → pull → composer/npm → short maintenance window →
   `migrate --force` (additive only) → build → cache → `queue:restart` → up.
4. `php artisan zocial:owner:provision`, then first login and 2FA enrollment.
5. `php artisan zocial:metrics:backfill`.
6. Smoke: `zocial.live` login/feed/post/like/comment/media; `admin.zocial.live`
   over HTTPS; non-owner and guest probes; `storage/logs` clean.
7. 24 h watch: RAM, load, Redis memory, queue depth, slow log.

Rollback: `deploy.sh --rollback <snapshot>`; disable the admin site by removing
the nginx symlink and reloading. New tables and columns can stay in place — the
old code ignores them.

---

## Part C — Owner decisions

> **Decided 2026-12-25:** the owner approved the plan and accepted every
> recommendation below (D1–D9) with "lanjutkan". Implementation of Phase A2 is
> authorized in the development clone; production changes still wait for A10.

| # | Decision | Recommendation |
|---|---|---|
| D1 | Owner identity: separate `owner_accounts` credential, or a flag on an existing `users` row | Separate credential |
| D2 | 2FA: TOTP authenticator app + recovery codes (adds 2 small PHP packages) | Yes |
| D3 | Chart library: Recharts 3.x | Yes |
| D4 | Image/video moderation: (a) local nudity classifier + text rules; (b) (a) plus an external API; (c) hold all media for manual approval | (a), with (c) as the automatic fallback if the spike fails |
| D5 | External moderation API | Off; adapter built, not connected |
| D6 | Existing 588 posts / 1,900 comments | Stay published; optional rescan that only lists hits |
| D7 | Fix F1 (queue unit) and F2 (media gate) as part of this work | Yes — both are prerequisites |
| D8 | Develop in a separate clone and leave the production tree untouched until A10 | Yes |
| D9 | DNS record for `admin.zocial.live` | Owner action, needed before A10 |
