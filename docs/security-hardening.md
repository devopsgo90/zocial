# Zocial — Security Hardening (Phase 11)

Date: 2026-12-24 · Scope: TASK-146..153, 159 · Verified by: `SecurityHardeningTest` (11 tests) + live curl against the running nginx/FPM stack.

## TASK-146 — CSRF

| Check | Result |
| --- | --- |
| `VerifyCsrfToken` on all state-changing web routes | framework default in the `web` group; routes define POST/PUT/PATCH/DELETE only inside `auth` web groups |
| Token available to SPA | `resources/views/app.blade.php` `<meta name="csrf-token">`; `Utils/api.ts` sends `X-CSRF-TOKEN`; Inertia sends `X-XSRF-TOKEN` from the cookie |
| Sanctum CSRF cookie endpoint | live: `GET /sanctum/csrf-cookie` → 204 + `XSRF-TOKEN` cookie (used by the broadcast/Sanctum surface) |
| Enforcement (live server) | `POST /posts` without token → **419** (curl, 127.0.0.1) |
| Unit caveat | `VerifyCsrfToken::runningUnitTests()` skips checks under phpunit — enforcement is proven live, plumbing in tests |

## TASK-147 — XSS & CSP

- Zero `dangerouslySetInnerHTML` / `innerHTML` in `resources/js` (grep-verified; test asserts).
- React JSX escapes all rendered user content; Blade `@json` hex-encodes `<`, `>`, quotes in the Inertia page blob — test `test_user_content_never_leaks_as_raw_script_markup` posts `<script>`/`onerror` payloads and asserts no raw markup in the HTML body while the data survives inert (`\u003Cscript`).
- New `App\Http\Middleware\SecureHeaders` (appended to `web`, runs for HTML + JSON): full CSP (see below).

CSP: `default-src 'self'; script-src 'self'[dev: 'unsafe-eval' + vite host]; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'[dev: vite ws]; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'` — production additionally sends `upgrade-insecure-requests` + HSTS.

## TASK-148 — SQL injection audit

Every raw expression in `app/` was reviewed (`grep DB::raw|whereRaw|orderByRaw|selectRaw`):

| Site | Verdict |
| --- | --- |
| Search FTS (`SearchController`, `GroupController` `applyTextSearch`) | SQL fragment (`to_tsvector(...)`) is a hardcoded constant; user term arrives only via bound `?` params to `plainto_tsquery` ✔ |
| `lower(name) like ?` searches (friends, messages, groups, users) | constant SQL, bound LIKE pattern ✔ |
| `orderByRaw('lower(name)')`, `coalesce(last_message_at, conversations.created_at) desc`, friends-first `case when` (bound 4 params) | constant SQL ✔ |
| `DB::table(...)` counter/exists queries | array where-operators, no interpolation ✔ |
| Aggregates in Trending/Friend services | `count(*)` constants ✔ |

No string concatenation of user input into SQL exists. Injection payloads (`'; DROP TABLE users; --`, `' OR '1'='1`, `" OR 1=1 /*`) run green through search/messages/friends/login: table intact, no bypass, 422 not 500.

## TASK-149 — Rate limits (AppServiceProvider, named limiters)

| Endpoint | Limiter | Spec |
| --- | --- | --- |
| POST /auth/login | `login` 5/min (email+IP **and** IP) | 5/min ✔ |
| POST /auth/register | `register` 3/min + 10/hr (IP) | 3/min ✔ (was 10/hr) |
| POST /auth/forgot-password, /auth/reset-password | `reset` 3/min (IP) + 6/min (email+IP) | 3/min ✔ (was 6/min) |
| api middleware group (Sanctum/broadcast endpoints) | `api` 60/min | ✔ (new; appended in bootstrap/app.php) |
| POST /posts, /g/{group}/posts | `posts` 10/min | ✔ (was 20) |
| POST /messages/{conversation} | `messages` 30/min | ✔ (new named limiter) |
| social writes (friend/follow/join/invite) | `social` 30/min | retained |
| comments | `comments` 10/min | retained |

Tests: 4th register → 429, 4th reset → 429, 11th post → 429.

## TASK-150 — Uploads (MediaService rewrite)

- Filenames: server-generated `Str::UUID` under `{kind}/YYYY/MM/`, client filename never used (regex test).
- Extension & stored type from **detected content** (`$file->getMimeType()` → fileinfo), hard whitelists: images jpeg/png/webp/gif → stored WebP; videos mp4/webm/mov. Anything else throws.
- Executable disguised as `shell.jpg` rejected by `image` rule (test asserts 422 on `photos.0`).
- Storage on the `media` disk = `storage/app/media` — outside the web root (public/ contains no media); files are streamed only through `GET /media/{path}` whose route pattern restricts to `avatars|covers|posts|groups` directories, `isServable()` blocks `..`/`//` traversal, posts/groups paths additionally gated by post visibility, response sets deterministic `Content-Type` (path-derived, TASK-157) + `nosniff` + private cache headers.
- Server-side size caps: 5–10 MB images, 100 MB video (validation rules) — client caps mirrored server-side.

## TASK-151 — Policies

Complete set: `PostPolicy`, `CommentPolicy`, `GroupPolicy` (existing) + new `FriendshipPolicy` (handle/cancel/remove), `MessagePolicy` (view/send; bound via `Gate::policy(Conversation::class, MessagePolicy::class)`), `UserPolicy` (start/unfriend — user-target actions).

Wired: FriendRequestController (handle/remove), FriendController::destroy (unfriend requires real friendship), MessageController (view/send/start — replaces inline asserts), plus existing Post/Comment/Group/Media authorizations. 403s render the styled `Errors/Generic` Inertia page for HTML, JSON for fetch calls (bootstrap exception renderer). Tests cover cross-user attempts on all five policy surfaces.

## TASK-152 — Input validation

Store/update actions now all use FormRequests: Auth (`LoginRequest`, `RegisterRequest`, `PasswordEmailRequest`, `PasswordResetRequest`), `StorePostRequest`, `UpdatePostRequest`*, `SharePostRequest`*, `StoreGroupPostRequest`*, `StoreCommentRequest`, `UpdateCommentRequest`, `Store/UpdateGroupRequest`, `ProfileUpdateRequest`, `Send/HandleFriendRequestRequest`, `StoreMessageRequest`*, `StartConversationRequest`*, `UpdateAccount/Password/Privacy/NotificationPreferencesRequest`* (* = converted this phase from inline `$request->validate`).

Remaining inline validation is limited to scalar action params (`updateMember` action enum, invite username) — documented deviation; rules are equally strict. Errors surface via the shared `errors` Inertia prop / 422 JSON — tested.

## TASK-153 — HTTP headers

Live `curl -D-` on the running server confirms on every response: CSP, X-XSS-Protection: 0, X-Content-Type-Options, X-Frame-Options SAMEORIGIN, Referrer-Policy strict-origin-when-cross-origin, Permissions-Policy (all feature'd off). HSTS `max-age=31536000; includeSubDomains` is emitted only in production over TLS. nginx already adds XFO/XCTO/Referrer with identical values (harmless duplicates; middleware is now the source of truth — `deploy/setup-root-phase11.sh` §3 explains why we do not extend nginx).

## TASK-159 — Password hashing

- `config/hashing.php` published: driver bcrypt, **cost 12** (`BCRYPT_ROUNDS` env override for fast tests), Argon2id block ready, `rehash_on_login => true`.
- Eloquent `password => 'hashed'` cast + framework `rehashOnLogin` (SessionGuard default true) → transparent upgrade path: a cost-5 bcrypt hash re-logged via `/auth/login` is rewritten at cost 12 (test asserts with rounds=4 in CI env — algorithm-agnostic proof).
- No plaintext anywhere: cast, `Auth` log events excluded, password never in resources/`toArray` (test asserts hash absent from rendered HTML and `password` key not serialised).
