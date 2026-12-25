# Zocial — Caching Strategy & Cache Key Schema (ADR)

## Principles
1. Cache-aside everywhere; Laravel `Cache::remember`.
2. Everything namespaced `zocial:` — safe `--tag` or prefix flush.
3. Redis DB 0, maxmemory 200mb, `allkeys-lru` (cache survives restarts
   poorly — acceptable; DB is truth).
4. Never cache authorization decisions; cache data AFTER policy check.
5. Counters are NOT cached — they live as atomic DB columns, incremented
   transactionally (source of truth in Postgres).

## Key schema
| Key pattern | Content | TTL | Invalidation trigger |
|---|---|---|---|
| `zocial:feed:{userId}:p{cursor}` | serialized page of PostResource | 60s | new post/comment/like by author's friends (coarse: rely on TTL) |
| `zocial:profile:{userId}` | profile payload + counts | 300s | profile update, avatar/cover upload |
| `zocial:user:brief:{userId}` | id, name, username, avatar | 600s | profile update |
| `zocial:post:{postId}` | full post resource | 120s | post edited/deleted |
| `zocial:comments:{postId}:p{n}` | comment page | 60s | new comment/reply |
| `zocial:unread:notif:{userId}` | count | 15s | on read/mark-all (forget key) |
| `zocial:unread:msgs:{userId}` | count | 15s | on conversation read (forget) |
| `zocial:online:{userId}` | heartbeat flag (Redis SETEX) | 60s | TTL expiry |
| `zocial:trending:24h` | trending posts/terms | 300s | scheduled refresh (cron) |
| `zocial:search:u:{hash}` | user search page | 120s | TTL only |
| `zocial:ratelimit:*` | Laravel rate limiter | native | native |
| `zocial:suggest:{userId}` | friend suggestions | 1800s | friendship accepted/removed |

## Rules
- Pagination caches keyed by cursor, not page number, to survive inserts.
- Profile/feed fragments also served via Inertia partial reload — same
  cache entries reused by `*_fragment` routes.
- `rememberForever` is banned; every key has a TTL so Redis LRU eviction
  stays graceful.
- Media variants: thumbnails generated once by queue job; existence
  checked at file level (stat), no cache needed.
- Config/route/view caches: `php artisan optimize` in deployment; cleared
  on every release.

## Anti-patterns (explicit)
- No cache in front of visibility-sensitive listing without per-user key
  (prevents cross-user leakage).
- No caching of session or Sanctum tokens (Laravel handles).
- No `Cache::put` of full objects with closures; only array/JSON-serializable
  resources.
