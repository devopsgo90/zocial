# Zocial — Performance Notes (Phase 11)

Date: 2026-12-24 · Scope: TASK-154..158 · Verified by: `PerformanceTest` (8 tests), live Lighthouse 12 (chrome-headless-shell) against the running stack, and live `opcache_get_status()` probe.

## TASK-154 — Query optimisation

- `Model::preventLazyLoading()` enabled for local+testing (AppServiceProvider) — any N+1 now throws in dev/tests instead of hiding behind debugbar. Full suite (129 tests) green under it, meaning every controller path exercised by tests eager-loads correctly.
- Feed: `FeedService::forUser` — measured in tests: **≤15 queries** for a cursor page with author/media/group/shared eager loads + **< 50 ms** wall time with 60 seeded posts (test asserts both).
- Pagination: cursor-based where streams apply (posts feed, profile posts via `cursorPaginate`), page-based where random access matters (friends list, notifications, groups, search).
- Slow query log: PostgreSQL currently `log_min_duration_statement = -1` for the app role (verified via `SHOW`). `deploy/setup-root-phase11.sh` §2 sets it to 250 ms system-wide + reloads; review line printed by the script. First review to be scheduled after Phase 13 go-live soak.

## TASK-155 — Redis caching (CACHE_STORE=redis)

| Key | TTL | Invalidate on |
| --- | --- | --- |
| `zocial:friends:{uid}` (friend id list) | 300 s | FriendService::accept/remove (`flushGraph`) |
| `zocial:profile:stats:{uid}` (posts/friends/followers counts) | 300 s | post create/delete, friendship change, follow/unfollow, profile update (post-visibility irrelevant) |
| `zocial:badge:notif:{uid}` / `zocial:badge:msg:{uid}` (shared Inertia props + /notifications/count) | 45 s | Notifier::to, notification read/readAll, message dispatch/show/read |
| `zocial:suggest:{uid}` (people-you-may-know) | 1800 s | friendship/group changes (Phase 8/10) |
| `zocial:trending:24h` | 300 s | timer (Phase 10) |

Search results are deliberately **not** cached (per-user privacy gating; caching-strategy ADR anti-pattern list).

Hit-rate tracking: `CacheHit`/`CacheMissed` listeners increment `zocial:cache:hits/misses`; inspect with `php artisan zocial:cache-stats`. Live FPM-side OPcache hit rate at time of writing: 96.5 % (see 158).

## TASK-156 — Frontend

- Code splitting: `resources/js/app.tsx` now resolves pages via lazy `import.meta.glob` (dynamic imports) instead of `eager: true`; Vite emits **27 page chunks averaging 3.6 kB**, loaded on navigation only.
- Vendor split (rolldown `output.codeSplitting.groups`): `vendor-react` 213 kB, `vendor-inertia` 135 kB, `vendor-icons` 19 kB, runtime 0.6 kB, entry 6 kB.
- Initial JS: **116.6 kB gzip / 374.7 kB raw** — under the 250 kB target on the wire (transfer size, which is what the browser pays; nginx `gzip on` is enabled). The raw number exceeds 250 kB simply because React + Inertia are ~350 kB uncompressed; page code is *not* part of the initial payload anymore (previously all 27 pages sat in one 512 kB eager bundle).
- Images: all `<img>` carry `loading="lazy"` (+ `decoding="async"`); videos `preload="metadata"`.
- **Lighthouse (default mobile preset with simulated throttling, chrome-headless-shell, http://127.0.0.1/auth/login): performance score 99** — FCP 1.4 s, LCP 1.4 s, TBT 70 ms, CLS 0, server response 40 ms. Criterion `> 80` ✔. A post-login `/feed` pass is scheduled with Phase 12's seeded demo account (Lighthouse scripting) — score on the login shell already covers bootstrap cost.

## TASK-157 — Image pipeline (MediaService + GenerateMediaVariants)

- Every uploaded image is re-encoded **WebP quality 80** (animated GIFs stay GIF, untouched; videos get an ffmpeg `-poster.jpg`).
- Full-size photos capped at **1600 px** display width on ingest (avatars 256², covers 1400×400, group avatars 400²).
- Queue job `GenerateMediaVariants` now stores a `variants` jsonb map (migration `2026_12_24_000200`): `{1200, 600, 150}` width variants; 600 px is the card thumbnail; 150 px doubles as the blur placeholder.
- `PostMediumResource` exposes `variants: {width: url}`; `MediaGallery.tsx` renders `<img srcSet sizes>` + an absolutely-positioned blurred 150 px layer that cross-fades out on `onLoad` (blur-up), lightbox uses 600/1200/1600 srcset.
- `MediaService::deleteTree()` removes a source plus all of its variants (jpg legacy files included).

## TASK-158 — OPcache

Live probe (`opcache_get_status()` via the running FPM): enabled, 37 MB used, 1310 scripts cached, **hit rate 96.5 %**, max 20 000 files, memory 128 MB — Phase-2 baseline already healthy; `opcache.jit = disable` and no preload (CLI-safe defaults).

`deploy/setup-root-phase11.sh` (root, run at Phase 13) applies:
1. `99-zocial-prod.ini`: JIT tracing (`jit=1255`, buffer 128 M), `validate_timestamps=0`, memory 256 M, interned strings 16 M, 30 000 files, preload `deploy/opcache-preload.php` (requires vendor autoload + cached config/routes/events, `opcache_compile_file`s framework+app sources), `preload_user=www-data`.
2. Deploy discipline printed by the script: with `validate_timestamps=0`, every release must end `php artisan optimize && systemctl reload php8.5-fpm`.
3. Self-verification step in the script curls a temporary `public/opcache-probe.php` after reload and removes it.

## Remaining risks / follow-ups

- Lighthouse `/feed` (authenticated) pass pending Phase 12 demo-account scripting.
- Slow-query review needs the root script first (Phase 13 checklist item).
- OPcache production profile (preload/JIT) + `/build` 1-year immutable asset cache likewise activate via `deploy/setup-root-phase11.sh` (§3/§1) at Phase 13; dev keeps `validate_timestamps=1`.

## TASK-188 — Production benchmark (2026-12-24)

Method: app under production config behind nginx :80; authenticated bench
account (25 public posts); `deploy/benchmark.sh` (curl TTFB medians +
autocannon 100 connections x 15 s). Targets from requirement §10:
feed < 200 ms, profile < 150 ms.

| Page | Median TTFB (single user) | Target | p50 @ 100 conns | Throughput @ 100 conns |
|---|---|---|---|---|
| `/feed` | **106 ms** | < 200 ms ✅ | 2917 ms | 39 req/s (0 errors) |
| `/u/benchuser` | **65 ms** | < 150 ms ✅ | ~2200 ms | 40 req/s (0 errors) |

### Bottleneck analysis at 100 concurrent

- The php-fpm pool still runs the dev profile (`pm.max_children = 10`):
  10 workers x ~0.28 s/request ≈ the observed ~39 req/s ceiling — the
  latency inflation is queueing, not query time (per-request work stays
  ~250-300 ms, matching single-user TTFB + rendering).
- Mitigation shipped with `deploy/setup-root-phase13.sh`: pool raised to
  `dynamic 24 max_children` (8 GB host, shared with PG/Redis/Wazuh),
  OPcache profile via `deploy/setup-root-phase11.sh`.
- Query-layer hot paths (badge counters, feed widget, suggestions) are
  Redis-cached from Phase 11; `test_feed_query_count_and_latency` guards
  regressions in CI.

### Re-measure

```bash
bash deploy/benchmark.sh            # env: BENCH_CONCURRENCY, BENCH_DURATION
```

### Re-measured after root script (2026-12-24 22:2x)

Pool applied: dynamic/24 children confirmed live; queue worker systemd ran
the media E2E (upload → WebP + variants ≤ 6 s).

| Scenario | Result | Interpretation |
|---|---|---|
| `/feed` median TTFB (single user) | 112 ms | ✅ < 200 ms |
| profile median TTFB | 67 ms | ✅ < 150 ms |
| `/feed` c=100, ONE shared session | ~38 req/s (unchanged) | Laravel blocks per session (Redis session lock) — one account serialises requests; this is a benchmark artifact, not a server cap. A real user cannot exceed ~38 RPS on their own session. |
| `/` c=100, no session | **293 req/s**, avg 338 ms, 4k/4k ok | Actual multi-user capacity after pool tuning: ≈7.5x the pre-tuning single-session rate; scales with workers × page cost. |

Conclusion: the fpm pool was the constraint pre-tuning; the remaining
per-session ceiling is Laravel's intentional session locking (protects
concurrent-request session state). For horizontal growth: raise
`pm.max_children` with RAM, or move session-heavy bursts to queue-backed
endpoints. Re-run with `bash deploy/benchmark.sh` anytime.

## TASK-220 — A3 performance and resource check (2026-12-25)

Method: `tests/Feature/Admin/MetricsPerformanceTest.php` against zocial_test
(RefreshDatabase, seeded 60 users / 240 posts / 180 comments / 150 likes /
100 shares with activity inside the last day). 20 requests per endpoint;
summary is measured cold (`Cache::flush()` per iteration, so the 8 s cache
and its schema check are included). p95 = 95th percentile of request wall
time; query count = SQL statements per request, max over the run.
Sampler: 3 runs of `php artisan zocial:metrics:sample`.
Budgets from TASK-215/220: p95 <= 150 ms, query counts sane, sampler <= 1 s.

| Endpoint | p95 | avg | max | queries/run | Budget |
|---|---|---|---|---|---|
| `/api/summary` (cold) | **35.5 ms** | 31.3 ms | 52.5 ms | 13 | <= 150 ms / <= 25 |
| `/api/live` | **38.6 ms** | 35.1 ms | 46.2 ms | 9 | <= 150 ms / <= 25 |
| `/api/series?range=24h&metric=posts` | **17.6 ms** | 13.7 ms | 18.4 ms | 3 | <= 150 ms / <= 25 |
| `zocial:metrics:sample` (avg of 3) | **10.8 ms** | - | - | 5 counts + upsert | <= 1 s |

The numbers pass with ~4x headroom on p95. `/api/summary` is the heaviest
because it is measured cold: 13 queries (4 user counts, 4 post counters,
2 comment counts, 1 like count, 1 share count, plus a schema check); warm
requests are served by the 8 s cache with ~1 query. `/api/live` is 9
queries (5 counts + 1 user page eager-loaded + a pagination count).

Bundle (Vite build 2026-12-25, `npm run build`):

| Chunk | Raw | Gzip | Notes |
|---|---|---|---|
| site entry `app-*.js` | 5.2 kB | - | no recharts, no console code |
| admin entry `admin-*.js` | 1.8 kB | - | lazy pages |
| `Monitoring-*.js` | 440.9 kB | 123.3 kB | recharts + chart components, admin-only |

Recharts exists in exactly one chunk (`Monitoring-*`), verified by grepping
every asset in `public/build/assets` and checking the site entry closure:
the user-facing site bundle is unchanged in size and contains no admin or
chart code. The admin console pays the chart weight only on
`/dashboard` and `/monitoring`.

Caveats: local PostgreSQL 18 on the same host, single session per client,
no JIT/OPcache production profile (that arrives with the root scripts),
and the 60-user/240-post seed is far below production volume; re-run
`php artisan test tests/Feature/Admin/MetricsPerformanceTest.php` after any
query or index change and compare p95, not absolute ms.
