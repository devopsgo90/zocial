# Zocial — end-user API endpoint inventory

Status: **read-only assessment, 2026-12-27**. No application code, database, route cache, nginx, or deployment state was changed. 
Source: `routes/web.php`, `bootstrap/app.php`, `app/Http/Controllers`, `app/Http/Resources`, `app/Http/Requests`; route list from `php artisan route:list --json` (uses `bootstrap/cache/routes-v7.php`); return types/branches via PHP reflection.

## Scope

- End-user app host (no domain): **99 routes** — 93 controller/invokable actions + 6 closures.
- Owner admin host `admin.zocial.live`: **51 routes**, separate `owner` session guard + IP allowlist; excluded from this inventory (not end-user mobile scope).
- Total registered routes: **150**.

## TL;DR

- There is **no `routes/api.php` and no dedicated API resource surface**. The API-like behaviour is hybrid: some controllers return JSON when `Accept: application/json`, others always redirect or render Inertia.
- **30 actions already have a JSON shape** (16 JSON-only + 14 `JsonResponse|RedirectResponse` with an `expectsJson()` branch). **58 actions do not** (30 Inertia pages + 28 redirect-only mutations).
- **11 routes are non-JSON assets/closures**: media stream, ad click/media, broadcasting auth, Sanctum CSRF cookie, and 6 closures (landing, login/register forms, health/up, and two cached `/storage/{path}` routes).
- Auth for the app host is the **session guard `web`**. Sanctum 4.5 is installed and its service provider auto-registers an `auth:sanctum` guard, but **there are no token issue/refresh/logout routes**. A mobile app needs new `/api` routes with `auth:sanctum`.
- Existing reusable assets: **6 API resources** (`PostResource`, `CommentResource`, `PersonResource`, `UserBriefResource`, `GroupResource`, `PostMediumResource`), **22 form requests**, policies/services, and read controllers that already build resource-shaped payloads. The work is mostly routing/JSON shaping, not reinventing business rules.
- **Verify first:** the route cache contains `GET/PUT /storage/{path}` (`storage.local`, `storage.local.upload`) with **no middleware**, pointing at `storage/app/private`, but those routes are **not present in `routes/web.php`**. If the live cache is used, that is an unauthenticated read/upload path. Treat it as a cache inconsistency/security issue until confirmed.

## Response-shape summary (app host)

| Category | Count | What it means for mobile |
|---|---:|---|
| JSON (`JsonResponse`) | 16 | JSON exists today; still needs an API route/token guard |
| Hybrid (`JsonResponse|RedirectResponse` + `expectsJson()`) | 14 | JSON exists when requested; same caveat |
| Inertia (`Inertia\Response`) | 30 | Server-rendered page/props; need JSON reads or new controllers |
| Redirect (`RedirectResponse`) | 28 | Web POST/redirect; need JSON mutations |
| Closure | 6 | Landing/forms/health/storage; mostly not API |
| Unknown/binary | 4 | Ad media, broadcasting auth, CSRF cookie, ad click; inspect individually |
| StreamedResponse | 1 | Private media stream; needs token/signed URL |
| **Total** | **99** | |

## Endpoint tables

Legend: **JSON?** = does a JSON response shape exist for this route? **Mobile** = what the mobile phase needs. `Required` means the `auth` middleware (session guard) is applied; `Sanctum` means `auth:sanctum`.

### Auth (12)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `auth/email/verify` | `verification.notice` | `App\Http\Controllers\Auth\EmailVerificationController@notice` | Inertia | Required | No | UI form (no data) |
| GET|HEAD | `auth/email/verify/{id}/{hash}` | `verification.verify` | `App\Http\Controllers\Auth\EmailVerificationController@verify` | Redirect | Required | No | Email verification callback (deep link) |
| GET|HEAD | `auth/forgot-password` | `auth.password.request` | `App\Http\Controllers\Auth\PasswordResetLinkController@create` | Inertia | Guest (redirect if auth) | No | UI form (no data) |
| GET|HEAD | `auth/login` | `auth.login` | `Closure` | Closure | Guest (redirect if auth) | No | UI form (no data) |
| GET|HEAD | `auth/register` | `auth.register.form` | `Closure` | Closure | Guest (redirect if auth) | No | UI form (no data) |
| GET|HEAD | `auth/reset-password/{token}` | `auth.password.reset` | `App\Http\Controllers\Auth\NewPasswordController@create` | Inertia | Guest (redirect if auth) | No | UI form (no data) |
| POST | `auth/email/verification-notification` | `verification.send` | `App\Http\Controllers\Auth\EmailVerificationController@resend` | Redirect | Required | No | New API mutation |
| POST | `auth/forgot-password` | `auth.password.email` | `App\Http\Controllers\Auth\PasswordResetLinkController@store` | Hybrid (JSON|Redirect) | Guest (redirect if auth) | Yes | New API route; JSON shape exists |
| POST | `auth/login` | `auth.login.attempt` | `App\Http\Controllers\Auth\AuthenticatedSessionController@store` | Redirect | Guest (redirect if auth) | No | New API mutation |
| POST | `auth/logout` | `auth.logout` | `App\Http\Controllers\Auth\AuthenticatedSessionController@destroy` | Redirect | Required | No | New API mutation |
| POST | `auth/register` | `auth.register` | `App\Http\Controllers\Auth\RegisteredUserController@store` | Redirect | Guest (redirect if auth) | No | New API mutation |
| POST | `auth/reset-password` | `auth.password.update` | `App\Http\Controllers\Auth\NewPasswordController@store` | Redirect | Guest (redirect if auth) | No | New API mutation |

### Posts & comments (13)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| DELETE | `comments/{comment}` | `comments.destroy` | `App\Http\Controllers\CommentController@destroy` | Redirect | Required | No | New API mutation |
| DELETE | `posts/{post}` | `posts.destroy` | `App\Http\Controllers\PostController@destroy` | Redirect | Required | No | New API mutation |
| GET|HEAD | `feed` | `feed` | `App\Http\Controllers\PostController@index` | Inertia | Required | No | New API read |
| GET|HEAD | `posts/create` | `posts.create` | `App\Http\Controllers\PostController@create` | Inertia | Required | No | UI form (no data) |
| GET|HEAD | `posts/{post}` | `posts.show` | `App\Http\Controllers\PostController@show` | Inertia | Required | No | New API read |
| PATCH | `comments/{comment}` | `comments.update` | `App\Http\Controllers\CommentController@update` | Redirect | Required | No | New API mutation |
| PATCH | `posts/{post}` | `posts.update` | `App\Http\Controllers\PostController@update` | Redirect | Required | No | New API mutation |
| POST | `comments/{comment}/like` | `comments.like` | `App\Http\Controllers\CommentLikeController@store` | JSON | Required | Yes | New API route; JSON shape exists |
| POST | `posts` | `posts.store` | `App\Http\Controllers\PostController@store` | Redirect | Required | No | New API mutation |
| POST | `posts/{post}/comments` | `comments.store` | `App\Http\Controllers\CommentController@store` | Redirect | Required | No | New API mutation |
| POST | `posts/{post}/like` | `posts.like` | `App\Http\Controllers\PostLikeController@store` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| POST | `posts/{post}/save` | `posts.save` | `App\Http\Controllers\PostSaveController@store` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| POST | `posts/{post}/share` | `posts.share` | `App\Http\Controllers\PostShareController@store` | Redirect | Required | No | New API mutation |

### Social (9)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| DELETE | `friends/requests/{friendship}` | `friend-requests.destroy` | `App\Http\Controllers\FriendRequestController@destroy` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| DELETE | `friends/{user}` | `friends.destroy` | `App\Http\Controllers\FriendController@destroy` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| DELETE | `users/{user}/follow` | `users.unfollow` | `App\Http\Controllers\FollowController@destroy` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| GET|HEAD | `friend-requests` | `friend-requests.index` | `App\Http\Controllers\FriendController@requests` | Inertia | Required | No | New API read |
| GET|HEAD | `friends` | `friends.index` | `App\Http\Controllers\FriendController@index` | Inertia | Required | No | New API read |
| GET|HEAD | `suggestions` | `friends.suggestions` | `App\Http\Controllers\FriendController@suggestions` | JSON | Required | Yes | New API route; JSON shape exists |
| PATCH | `friends/requests/{friendship}` | `friend-requests.update` | `App\Http\Controllers\FriendRequestController@update` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| POST | `friends/requests` | `friend-requests.store` | `App\Http\Controllers\FriendRequestController@store` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| POST | `users/{user}/follow` | `users.follow` | `App\Http\Controllers\FollowController@store` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |

### Discovery (6)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `explore` | `explore` | `App\Http\Controllers\ExploreController` | Inertia | Required | No | New API read |
| GET|HEAD | `recent` | `recent.index` | `App\Http\Controllers\RecentPostController@index` | Inertia | Required | No | New API read |
| GET|HEAD | `saved` | `saved.index` | `App\Http\Controllers\SavedPostController@index` | Inertia | Required | No | New API read |
| GET|HEAD | `search` | `search.index` | `App\Http\Controllers\SearchController@index` | Inertia | Required | No | New API read |
| GET|HEAD | `search/suggest` | `search.suggest` | `App\Http\Controllers\SearchController@suggest` | JSON | Required | Yes | New API route; JSON shape exists |
| GET|HEAD | `trending` | `trending.index` | `App\Http\Controllers\TrendingController@index` | Inertia | Required | No | New API read |

### Messaging & notifications (12)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `messages` | `messages.index` | `App\Http\Controllers\MessageController@index` | Inertia | Required | No | New API read |
| GET|HEAD | `messages/new/{user:username}` | `messages.compose` | `App\Http\Controllers\MessageController@compose` | Redirect | Required | No | Compose redirect; use conversations endpoint |
| GET|HEAD | `messages/search` | `messages.search` | `App\Http\Controllers\MessageController@search` | JSON | Required | Yes | New API route; JSON shape exists |
| GET|HEAD | `messages/{conversation}` | `messages.show` | `App\Http\Controllers\MessageController@show` | Inertia | Required | No | New API read |
| GET|HEAD | `messages/{conversation}/history` | `messages.history` | `App\Http\Controllers\MessageController@history` | JSON | Required | Yes | New API route; JSON shape exists |
| GET|HEAD | `notifications` | `notifications.index` | `App\Http\Controllers\NotificationController@index` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| GET|HEAD | `notifications/count` | `notifications.count` | `App\Http\Controllers\NotificationController@count` | JSON | Required | Yes | New API route; JSON shape exists |
| PATCH | `messages/{conversation}/read` | `messages.read` | `App\Http\Controllers\MessageController@read` | JSON | Required | Yes | New API route; JSON shape exists |
| PATCH | `notifications/read-all` | `notifications.readAll` | `App\Http\Controllers\NotificationController@readAll` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| PATCH | `notifications/{notification}/read` | `notifications.read` | `App\Http\Controllers\NotificationController@read` | JSON | Required | Yes | New API route; JSON shape exists |
| POST | `messages/conversations` | `conversations.store` | `App\Http\Controllers\MessageController@start` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| POST | `messages/{conversation}` | `messages.store` | `App\Http\Controllers\MessageController@store` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |

### Groups (13)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| DELETE | `g/{group}` | `groups.destroy` | `App\Http\Controllers\GroupController@destroy` | Redirect | Required | No | New API mutation |
| DELETE | `g/{group}/leave` | `groups.leave` | `App\Http\Controllers\GroupController@leave` | JSON | Required | Yes | New API route; JSON shape exists |
| DELETE | `g/{group}/members/{user}` | `groups.members.destroy` | `App\Http\Controllers\GroupController@removeMember` | JSON | Required | Yes | New API route; JSON shape exists |
| GET|HEAD | `g/{group}` | `groups.show` | `App\Http\Controllers\GroupController@show` | Inertia | Required | No | New API read |
| GET|HEAD | `g/{group}/edit` | `groups.edit` | `App\Http\Controllers\GroupController@edit` | Inertia | Required | No | UI form; data from show |
| GET|HEAD | `g/{group}/members` | `groups.members` | `App\Http\Controllers\GroupController@members` | Inertia | Required | No | New API read |
| GET|HEAD | `groups/create` | `groups.create` | `App\Http\Controllers\GroupController@create` | Inertia | Required | No | UI form (no data) |
| PATCH | `g/{group}` | `groups.update` | `App\Http\Controllers\GroupController@update` | Redirect | Required | No | New API mutation |
| PATCH | `g/{group}/members/{user}` | `groups.members.update` | `App\Http\Controllers\GroupController@updateMember` | JSON | Required | Yes | New API route; JSON shape exists |
| POST | `g/{group}/invite` | `groups.invite` | `App\Http\Controllers\GroupController@invite` | JSON | Required | Yes | New API route; JSON shape exists |
| POST | `g/{group}/join` | `groups.join` | `App\Http\Controllers\GroupController@join` | JSON | Required | Yes | New API route; JSON shape exists |
| POST | `g/{group}/posts` | `group-posts.store` | `App\Http\Controllers\GroupPostController@store` | Redirect | Required | No | New API mutation |
| POST | `g/{group}/transfer` | `groups.transfer` | `App\Http\Controllers\GroupController@transfer` | JSON | Required | Yes | New API route; JSON shape exists |

### Events (10)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| DELETE | `events/{event}` | `events.destroy` | `App\Http\Controllers\EventController@destroy` | Redirect | Required | No | New API mutation |
| GET|HEAD | `events` | `events.index` | `App\Http\Controllers\EventController@index` | Inertia | Required | No | New API read |
| GET|HEAD | `events/create` | `events.create` | `App\Http\Controllers\EventController@create` | Inertia | Required | No | UI form (no data) |
| GET|HEAD | `events/{event}` | `events.show` | `App\Http\Controllers\EventController@show` | Inertia | Required | No | New API read |
| GET|HEAD | `events/{event}/edit` | `events.edit` | `App\Http\Controllers\EventController@edit` | Inertia | Required | No | UI form; data from show |
| GET|HEAD | `groups` | `groups.index` | `App\Http\Controllers\GroupController@index` | Inertia | Required | No | New API read |
| PATCH | `events/{event}` | `events.update` | `App\Http\Controllers\EventController@update` | Redirect | Required | No | New API mutation |
| POST | `events` | `events.store` | `App\Http\Controllers\EventController@store` | Redirect | Required | No | New API mutation |
| POST | `events/{event}/rsvp` | `events.rsvp` | `App\Http\Controllers\EventController@rsvp` | Hybrid (JSON|Redirect) | Required | Yes | New API route; JSON shape exists |
| POST | `groups` | `groups.store` | `App\Http\Controllers\GroupController@store` | Redirect | Required | No | New API mutation |

### Profile & settings (12)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `settings/account` | `settings.account` | `App\Http\Controllers\SettingsController@account` | Inertia | Required | No | New API read |
| GET|HEAD | `settings/profile` | `profile.edit` | `App\Http\Controllers\ProfileController@edit` | Inertia | Required | No | New API read |
| GET|HEAD | `u/{user:username}` | `profile.show` | `App\Http\Controllers\ProfileController@show` | Inertia | Required | No | New API read |
| GET|HEAD | `u/{user:username}/followers` | `users.followers` | `App\Http\Controllers\ProfileController@connections` | Inertia | Required | No | New API read |
| GET|HEAD | `u/{user:username}/following` | `users.following` | `App\Http\Controllers\ProfileController@connections` | Inertia | Required | No | New API read |
| GET|HEAD | `u/{user:username}/friends` | `users.friends` | `App\Http\Controllers\ProfileController@connections` | Inertia | Required | No | New API read |
| PATCH | `settings/account` | `settings.account.update` | `App\Http\Controllers\SettingsController@updateAccount` | Redirect | Required | No | New API mutation |
| PATCH | `settings/notifications` | `settings.notifications.update` | `App\Http\Controllers\SettingsController@updateNotifications` | Redirect | Required | No | New API mutation |
| PATCH | `settings/password` | `settings.password.update` | `App\Http\Controllers\SettingsController@updatePassword` | Redirect | Required | No | New API mutation |
| PATCH | `settings/privacy` | `settings.privacy.update` | `App\Http\Controllers\SettingsController@updatePrivacy` | Redirect | Required | No | New API mutation |
| PATCH | `settings/profile` | `profile.update` | `App\Http\Controllers\ProfileController@update` | Redirect | Required | No | New API mutation |
| POST | `settings/deactivate` | `settings.deactivate` | `App\Http\Controllers\SettingsController@deactivate` | Redirect | Required | No | New API mutation |

### Media (1)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `media/{path}` | `media.show` | `App\Http\Controllers\MediaController@show` | Streamed | Required | Binary | Binary; signed URL or token auth |

### Ads (4)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `ads/serve` | `ads.serve` | `App\Http\Controllers\Ads\AdServeController@serve` | JSON | Required | Yes | Ads/tracking; not core |
| GET|HEAD | `ads/{advertisement}/click` | `ads.click` | `App\Http\Controllers\Ads\AdTrackingController@click` | Redirect | Required | No | Ads/tracking; not core |
| GET|HEAD | `ads/{advertisement}/impression` | `ads.impression` | `App\Http\Controllers\Ads\AdTrackingController@impression` | Response | Required | Check | Ads/tracking; not core |
| GET|HEAD | `ads/{advertisement}/media` | `ads.media` | `App\Http\Controllers\Ads\AdServeController@media` | Unknown | Required | Binary | Ads/tracking; not core |

### System (4)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `health` | `health` | `App\Http\Controllers\HealthController` | JSON | Guest | Yes | New API route; JSON shape exists |
| GET|HEAD | `storage/{path}` | `storage.local` | `Closure` | Closure | None (cache anomaly) | No | Do not use; verify route cache |
| GET|HEAD | `up` | `generated::l7xmmm5hVjZedsq0` | `Closure` | Closure | Guest | No | Health probe |
| PUT | `storage/{path}` | `storage.local.upload` | `Closure` | Closure | None (cache anomaly) | No | Do not use; verify route cache |

### Platform (3)

| Method | URI | Name | Action | Response | Auth | JSON? | Mobile |
|---|---|---|---|---|---|---|---|
| GET|HEAD | `/` | `home` | `Closure` | Closure | Guest | No | Landing |
| GET|HEAD | `sanctum/csrf-cookie` | `sanctum.csrf-cookie` | `Laravel\Sanctum\Http\Controllers\CsrfCookieController@show` | Unknown | Guest | Binary | Cookie CSRF; not for bearer mobile |
| GET|POST|HEAD | `api/broadcasting/auth` | `generated::KaxTDIsXSVGMgivL` | `Illuminate\Broadcasting\BroadcastController@authenticate` | Unknown | Sanctum | Binary | Broadcasting; unused (log driver) |

## Reuse map

- API resources: `PostResource`, `CommentResource`, `PersonResource`, `UserBriefResource`, `GroupResource`, `PostMediumResource`.
- Form requests: 22 classes under `app/Http/Requests`, including auth, posts, comments, groups, messages, profile/settings, and friend requests. New API controllers can type-hint these unchanged.
- Read controllers already assemble feed/profile/group/event/search/message payloads with those resources; extracting that query/payload logic into API-visible services/controllers is the main reuse opportunity.
- Mutations have authorization policies/form requests and notifications/queue side effects; API routes must preserve them, not re-implement loosely.

## Blockers / decisions before implementation

1. **Route cache vs source**: `/storage/{path}` GET/PUT exist only in the compiled route cache, with no auth. Confirm with a clean route build in a non-production clone; if live, rotate/protect and remove from mobile scope.
2. **Auth**: add Sanctum token endpoints (login, register, logout, token refresh/revoke as needed) and move/alias mobile mutations under `api` + `auth:sanctum`. Keep web session routes for browser/Inertia.
3. **Media**: `/media/{path}` uses session `auth`, not Sanctum. Use signed temporary URLs or change the route to accept `auth:sanctum`; otherwise bearer tokens cannot read avatars/covers/photos/videos.
4. **Verification/reset**: email verification and password reset are web links. Decide deep-link/App Link handling and whether mobile users must verify before core access.
5. **Realtime/push**: no Reverb/WebSocket; notifications use a 30s poll and `notifications/count` is cached 45s. Chat has a history endpoint. Decide FCM push vs polling; video uploads/processing need a separate mobile/media policy.
