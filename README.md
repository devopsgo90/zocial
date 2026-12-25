# Zocial

Self-hosted social media platform: posts with visibility & media, friends &
followers, messaging, notifications, groups, full-text search.

**Stack:** PHP 8.5 · Laravel 13 · Inertia.js v2 · React 19 + TypeScript ·
Tailwind CSS v4 · Vite · PostgreSQL 18 (full-text search) · Redis (cache,
queue, sessions) · Nginx · Sanctum (broadcast auth)

## Feature map

| Area | Where |
|---|---|
| Auth (register, verify, reset, deactivate) | `app/Http/Controllers/Auth` |
| Posts, feed (cursor pagination), media pipeline | `app/Http/Controllers/Post*Controller.php`, `app/Services/FeedService.php`, `MediaService.php` |
| Comments & likes | `CommentController.php`, `*LikeController.php` |
| Friends & followers | `Friend*Controller.php`, `FollowController.php`, `FriendService.php` |
| Messaging | `MessageController.php`, `Conversation` model |
| Notifications (badge polling) | `NotificationController.php`, `app/Notifications` |
| Groups (public/private, roles) | `Group*Controller.php`, `GroupService.php` |
| Search (pg full-text) & discovery | `SearchController.php`, `ExploreController.php`, `TrendingController.php` |
| Design system | `resources/js/Components/UI` |

Full endpoint reference with request rules and response shapes:
**[docs/api.md](docs/api.md)**. Architecture decisions: see the ADRs in
`docs/` (route-map, caching-strategy, realtime-strategy, security-hardening,
performance-notes, wireframes, coding-standards).

## Prerequisites

- PHP 8.5 with `pgsql`, `redis`, `gd`/`imagick`, `intl`, `bcmath`, `curl`
- Composer, Node.js ≥ 20 (developed on 26), npm
- PostgreSQL 18, Redis ≥ 7
- (Production) Nginx + PHP-FPM

## Installation

```bash
composer install
npm ci
cp .env.example .env          # then fill DB_*, REDIS_* credentials + APP_KEY
php artisan key:generate
createdb zocial && php artisan migrate --seed
npm run build                 # or: npm run dev (HMR)
php artisan serve
```

For background jobs and maintenance you also need:

```bash
php artisan queue:work redis   # media variants, notification fan-out
php artisan schedule:list      # zocial:purge-deleted, queue:prune-failed
```

## Environment

Key `.env` settings (`.env.example` documents all of them):

| Variable | Dev | Production |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `local` / `true` | `production` / `false` |
| `DB_CONNECTION` | `pgsql` (`zocial`) | `pgsql` |
| `CACHE_STORE` / `QUEUE_CONNECTION` / `SESSION_DRIVER` | `redis` | `redis` |
| `LOG_CHANNEL=stack`, `LOG_STACK=daily`, `LOG_DAILY_DAYS=14` | same | same |
| `FORCE_HTTPS` | `false` | `true` once a real certificate covers the public port |

## Tests

```bash
composer test            # PHPUnit: unit+feature against PostgreSQL zocial_test
composer test:coverage   # needs a pcov/xdebug driver ($PCOV_SO env override)
npm run test:frontend    # Vitest component tests (jsdom + Testing Library)
```

The test environment is driven by `phpunit.xml` + `.env.testing`
(DB `zocial_test`, `array` cache/session, `RefreshDatabase`).

## Production deployment

Host layout (this VPS): app under `/home/hermes/projects/zocial`, served at
**https://zocial.live** (nginx :443, Let's Encrypt via
`deploy/setup-root-certbot.sh`, auto-renew timer; :80 redirects, IP-only HTTP
fallback on the unnamed vhost). PHP 8.5-fpm pool `zocial`
(`/run/php/zocial-fpm.sock`), systemd `zocial-queue.service`, hermes crontab
for `schedule:run` + `deploy/backup.sh`. The Wazuh security dashboard runs on
`127.0.0.1:8444` (SSH tunnel: `ssh -L 8444:127.0.0.1:8444 <host>`).

```bash
sudo bash deploy/setup-root-phase13.sh   # server-side components (idempotent)
bash deploy/deploy.sh                    # snapshot → pull → migrate → caches → queue:restart
bash deploy/deploy.sh --rollback [ts]    # restore a code snapshot + redeploy
bash deploy/benchmark.sh                 # load figures (TASK-188)
bash deploy/security-probes.sh           # live hardening checks (TASK-189)
```

Backups: daily encrypted `pg_dump` + Redis RDB + media tar under
`/home/hermes/backups/zocial/` (7 daily / 4 weekly retention). Restore
procedure documented in `deploy/backup.sh` + launch checklist.
Go-live gate: **[docs/launch-checklist.md](docs/launch-checklist.md)**.
User-facing help: **[docs/user-guide.md](docs/user-guide.md)**.

## Conventions

See `AGENTS.md` and [docs/coding-standards.md](docs/coding-standards.md).
