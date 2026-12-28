# Zocial — Owner Portal Guide

Audience: the site owner. The portal lives on the admin host
(`ADMIN_DOMAIN`, production: `https://admin.zocial.live`) and is reachable
only from that hostname — every route 404s on the public site and vice
versa (`EnforceHostBoundary`). Full route inventory: `docs/route-map.md`.
Design/decisions: `docs/admin-portal-plan.md`.

## 1. First login & account recovery (artisan — SSH access required)

The portal has no self-signup. Accounts are provisioned from the server:

```sh
php artisan zocial:owner:provision --email=you@example.com --name="Your Name"
# follow the prompts; a TOTP QR/secret and 10 recovery codes are printed once
```

- If the portal is unreachable (lost 2FA device, forgotten password):
  `php artisan zocial:owner:reset-2fa --email=...` forces re-enrollment at
  the next login; `php artisan zocial:owner:reset-password --email=...`
  sets a new password from the shell.
- After enrolling 2FA, store the recovery codes offline. Regenerating them
  (Settings → Manage 2FA) requires a current TOTP code and invalidates the
  old set.

## 2. Login & 2FA

1. `/login` with email + password (5 attempts/min per email+IP; a per-account
   password lockout adds a 10-per-15-min guard).
2. TOTP code from your authenticator app. Lost device? Sign in with one of
   the recovery codes (single-use).
3. Session policy: 30 min idle, 12 h absolute (config/admin.php defaults;
   env ADMIN_IDLE_TIMEOUT / ADMIN_ABSOLUTE_LIFETIME). Cookie is
   host-only + HttpOnly + SameSite=Strict.

## 3. Dashboard & Monitoring

- **Dashboard** — live counters: online users, signups today, posts today,
  pending moderation queue, queue depth. Auto-refreshes at the configured
  cadence (Settings page).
- **Monitoring** — time-series charts (online, registrations, posts, likes,
  comments/shares) with range presets and a custom window. Data comes from
  the `metric_snapshots` sampler (1-minute resolution; hourly rollups keep
  1 year).

## 4. Moderation Center

Tabs: **Pending review, Flagged, Approved, Rejected, History**.

- The engine auto-publishes anything outside the sensitive categories
  without notifications (owner policy 2026-12-26). Only sensitive or
  failed analyses enter the queue.
- Open an item to see the creator (with a *review user profile* link),
  detected categories, risk score, text/media preview, and history.
- Actions per item: **Approve**, **Reject**, **Remove published content**.
  Destructive actions ask for confirmation; every decision is written to
  the moderation history + admin audit log in one transaction, and the
  creator is notified.
- **Moderation settings** (under Moderation): per-category thresholds,
  enabled categories, custom terms/blocked domains, hold-all-media switch,
  stale-pending window, video sampling. External providers stay disabled
  unless explicitly enabled.

## 5. Advertisements

- Create/edit banners (JPEG/PNG/WebP, re-encoded server-side) and videos
  (MP4/WebM, probed for codec + duration). Limits are runtime-configurable
  in **Settings → Advertisement limits**.
- Schedule with exact start/end; state is computed at query time
  (Scheduled → Running → Expired; Paused overrides). No cron involved.
- Placements: feed banner, feed video (inserted after every N posts),
  sidebar banner, explore banner. Cards always say **Sponsored**.
- **Preview before publishing** opens the real rendering with your media.
- **Performance** page per ad: impressions, clicks, CTR and a per-day
  chart. Impression counting is deduplicated per viewer per 30 minutes —
  read them as impressions, not unique users. Clicks redirect only to
  the stored destination URL.
- Delete = soft delete + media cleanup; expired ads stop serving within
  30 s (delivery cache TTL).

## 6. Users

- Search by name, username, or email; filter by status
  (active / suspended / deactivated); sort by registered, last seen, or
  username. Counts ignore the moderation visibility filter — owner view
  is the truth.
- User detail: profile fields, registration/last-seen, activity summary,
  their posts and comments with moderation status, past owner actions,
  and moderation case count.
- **Suspend**: reason required (shown to the user on the login screen and
  in a notification), confirmation dialog. The user is logged out on their
  next request and cannot sign in until reactivated. Self-deactivated
  accounts cannot self-restore while suspended.
- **Reactivate**: lifts the suspension; user is notified.
- There is **no delete action** for users in the portal, by design
  (route-table test enforces it). Removal from the platform is done by
  the user via Settings → Deactivate; owner suspension is reversible.
- All suspend/reactivate decisions are audited (Settings → System
  Activity shows them).

## 7. Analytics

Range presets (24h / 7d / 30d / 90d) or a custom window. Registration
trend, daily posts, daily likes, engagement (likes + comments + shares),
each with a previous-period comparison. Totals equal the sums of
`metric_snapshots` for the same window the charts draw.

## 8. System Activity

- Audit log viewer: filter by action prefix, target type/id, date range.
  Entries show who (owner/system), what, when, target and request IP.
- Health panel (auto-refresh): database, Redis, queue depth, failed jobs
  (24 h / total), disk usage, online count with the active timeout.

## 9. Settings

- **Refresh intervals** (online / activity / charts), **online timeout**,
  **advertisement limits** (sizes, video length, storage quota, impression
  dedupe window, feed ad cadence), and the **admin IP allowlist**
  (one IP per line; empty = disabled; 127.0.0.1 always allowed).
- Saved instantly to `admin_settings` and applied on the next request —
  no deploy. Every save is audited.
- Shortcuts: change password, manage 2FA (enroll/reset, regenerate
  recovery codes), moderation settings. Password and 2FA-management
  actions require re-authentication (password within the last 10 minutes).

## 10. Operational notes & known limits

- Portal code is deployed with the app; migrations are additive —
  `deploy/deploy.sh` runs them with a `pg_dump` first (`deploy/backup.sh`).
- Rollback: `deploy/deploy.sh --rollback` restores the previous release.
- IP allowlist is application-level; the nginx layer can also restrict the
  admin server block (see `deploy/setup-root-admin-portal.sh`).
- The analytics/monitoring charts read `metric_snapshots`; before the
  backfill (`php artisan zocial:metrics:backfill`) the history starts at
  the deployment date.
- Impression dedupe, moderation thresholds and all defaults are listed in
  `config/admin.php`; anything the owner changes lives in the
  `admin_settings` table.
- Owner policy: video posts from accounts in
  `admin.moderation.bypass_video_usernames` (currently `videohype`) are
  approved without automated moderation. The bypass is scoped to video posts
  and explicit usernames; each bypass still writes an approved moderation
  row/event and a log entry.
- External moderation providers and the public admin VPS DNS/TLS setup are
  documented in `docs/admin-portal-plan.md` (phases A9–A10).
