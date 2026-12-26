# Zocial API & Route Reference (TASK-184)

Generated from the live route table (`php deploy/dump-api.php`) and the
application's FormRequests. Last regenerated: 2026-12-24.

## Conventions

- **Auth model:** first-party session cookie (`zocial-session`, httpOnly,
  SameSite=Lax) + CSRF token (`XSRF-TOKEN` cookie mirrored for the
  `X-CSRF-TOKEN` header; every mutating route runs `web` middleware).
  Sanctum guards the broadcast channel auth (`POST /api/broadcasting/auth`).
- **Two response dialects per route:** browser flows get Inertia pages or
  302 redirects with flash messages; when the client sends
  `Accept: application/json` (or `X-Inertia`), the same routes answer with
  the JSON shapes documented below. Validation failures are `302 + error bag`
  (HTML) or `422 {"message","errors":{field:[…]}}` (JSON).
- **Guests:** HTML redirects to `/auth/login`; JSON gets `401 {"message"}`.
- **Pagination:** Inertia pages carry cursor pages (`next_cursor`) for the
  feed and `current_page/last_page/total/data[]` for lists.
- **Rate limits (per minute unless noted):** login 5/email, register 3/IP,
  password reset 3/IP, posts 10/user, comments 10/user, messages 30/user,
  social write endpoints 30/user, api broadcast surface 60/user.

> CSRF: `POST`/`PATCH`/`DELETE` without a valid token return `419`.


## System

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| GET | `/up` | public | Liveness probe (now a web-group route so the host boundary blocks it on the admin host, TASK-258). 200 `OK`. |
| GET | `/health` | public | Monitoring probe (public). 200 {"status":"ok","checks":{"database":true,"redis":true,"storage":true,"queue":true},"time":"…"}; 503 when any check fails. Booleans only — never leaks credentials/paths. |
| GET | `/sanctum/csrf-cookie` | public | 204; sets XSRF-TOKEN cookie for SPA/Sanctum clients. |
| — | GET / | — | (not found — regenerate) |

## Authentication & account

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| — | GET /auth/login | — | (not found — regenerate) |
| POST | `/auth/login` | public · throttle:login | 201/302 intended profile on success; soft-deleted accounts are reactivated on correct credentials. 422 (email field) on bad credentials. Throttle: 5/min per email+IP. |
| POST | `/auth/logout` | auth | 302 to /; invalidates session. |
| — | GET /auth/register | — | (not found — regenerate) |
| POST | `/auth/register` | public · throttle:register | 302 auto-login on success. Throttle: 3/min per IP. |
| POST | `/auth/forgot-password` | public · throttle:reset | 302 with status flash; JSON clients get {"status":"…"} (200) or 422 with email error. Throttle: 3/min per IP. |
| GET | `/auth/reset-password/{token}` | public | Reset form (Inertia). |
| POST | `/auth/reset-password` | public · throttle:reset | 302 + auto-login; invalid tokens 422. |
| POST | `/auth/email/verification-notification` | auth · throttle:6,1 | Resend verification (throttled 6/h). |
| GET | `/auth/email/verify/{id}/{hash}` | auth · throttle:6,1 | Signed verification link; verifies + 302. |
| PATCH | `/settings/password` | auth | Password change (current_password required). |

## Posts & feed

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| GET | `/feed` | auth+verified | Inertia Feed/Index. Cursor-paginated posts (10/page): posts.data[], posts.next_cursor. |
| POST | `/posts` | auth+verified · throttle:posts | Create post (multipart allowed). 302 with success flash. Throttle: 10/min. |
| GET | `/posts/{post}` | auth | Permalink Post/Show (403 unless visible). |
| PATCH | `/posts/{post}` | auth+verified | Author only (403 otherwise). |
| DELETE | `/posts/{post}` | auth+verified | Author or moderator (403 otherwise). |
| POST | `/posts/{post}/like` | auth+verified | Toggle. HTML: 302 back. JSON: {"liked":bool,"likes_count":int}. |
| POST | `/posts/{post}/share` | auth+verified | Repost wrapper. 302. 403 if not shareable, 422 invalid visibility. |

## Comments & likes

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| POST | `/posts/{post}/comments` | auth+verified · throttle:comments | Add comment. 302. Throttle: 10/min. |
| PATCH | `/comments/{comment}` | auth+verified | Comment author only (403). |
| DELETE | `/comments/{comment}` | auth+verified | Author or post author (moderation). |
| POST | `/comments/{comment}/like` | auth+verified | JSON: {"liked":bool,"likes_count":int}. |

## Friends & followers

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| POST | `/friends/requests` | auth+verified · throttle:social | Send request. JSON: {"status":"created|already_friends|already_sent|pending_from_them|invalid","message":"…"}. Throttle: 30/min. |
| PATCH | `/friends/requests/{friendship}` | auth+verified · throttle:social | Receiver accepts/rejects. JSON: {'status':'accept|reject'}; 404 if not pending; 403 for wrong actor. |
| DELETE | `/friends/requests/{friendship}` | auth+verified · throttle:social | Cancel (sender) or withdraw (receiver). JSON: {"status":"removed"}. |
| DELETE | `/friends/{user}` | auth+verified | Unfriend. JSON: {"status":"unfriended"} or 302. |
| POST | `/users/{user}/follow` | auth+verified · throttle:social | Follow (user bound by username). JSON: {"is_following":true,"followers_count":int}; 403 self. |
| DELETE | `/users/{user}/follow` | auth+verified | Unfollow. |
| GET | `/suggestions` | auth+verified | JSON person-suggestions (Friend-of-friend ranked): {"data":[…]}; ?exclude[]=id caps at 50 ids. |
| GET | `/friends` | auth+verified | Friends list page. |
| GET | `/friend-requests` | auth+verified | Requests inbox page. |

## Messaging

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| GET | `/messages` | auth+verified | Inbox page. |
| GET | `/messages/search` | auth+verified | JSON compose-picker {"data":[{id,name,username,avatar_url,online}]}. |
| — | GET /messages/new/{user:username} | — | (not found — regenerate) |
| POST | `/messages/conversations` | auth+verified · throttle:social | Start thread + first message. JSON: {"message":{id,conversation_id,sender_id,body,is_me,created_at,read_at},"conversation_id":int}. Throttle: 30/min. |
| POST | `/messages/{conversation}` | auth+verified · throttle:messages | Send message. JSON same payload shape. Throttle: 30/min. |
| GET | `/messages/{conversation}` | auth+verified | Thread page; marks incoming read. |
| GET | `/messages/{conversation}/history` | auth+verified | JSON scroll-up page: {"data":[…],"oldest_id":int|null,"has_more":bool}. |
| PATCH | `/messages/{conversation}/read` | auth+verified | JSON {"marked":int}; incoming only. |

## Notifications

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| GET | `/notifications` | auth+verified | JSON (Accept: application/json): {"data":[{id,type,actor,subject_type,subject_id,excerpt,url,read_at,created_at}],"current_page","last_page","unread"}. |
| GET | `/notifications/count` | auth+verified | JSON badge counters {"notifications":int,"messages":int} (cached 45s). |
| PATCH | `/notifications/{notification}/read` | auth+verified | Mark one read (or action=unread). JSON {'id','read_at','unread'}; 403 foreign. |
| PATCH | `/notifications/read-all` | auth+verified | JSON {'marked':int} or 302 with flash. |

## Groups

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| GET | `/groups` | auth+verified | Discover public groups. |
| POST | `/groups` | auth+verified · throttle:social | Create group (creator becomes owner). |
| GET | `/g/{group}` | auth+verified | Group page (private groups: members only). |
| POST | `/g/{group}/join` | auth+verified · throttle:social | JSON {"status":"joined|requested","members_count":int}. |
| DELETE | `/g/{group}/leave` | auth+verified | JSON {"status":"left","members_count":int}; owner must transfer first. |
| POST | `/g/{group}/invite` | auth+verified · throttle:social | Admin: instant membership. JSON {"status":"invited",…}. |
| POST | `/g/{group}/transfer` | auth+verified | Owner: {"status":"transferred"}. |
| PATCH | `/g/{group}/members/{user}` | auth+verified | Approve/decline/promote/demote: JSON {'status':'ok','role':'…'}. |
| DELETE | `/g/{group}/members/{user}` | auth+verified | Remove/approve-decline. JSON {"status":"removed","members_count":int}. |

## Search & discovery

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| GET | `/search` | auth+verified | Unified search page; sections {people,posts,groups} paginated. |
| GET | `/search/suggest` | auth+verified | JSON top-5 autocomplete {"items":[{type,label,sub,href}]}. |
| GET | `/explore` | auth+verified | Explore page sections. |
| GET | `/trending` | auth+verified | Trending posts page. |

## Profile & settings

| Method | Path | Auth / Throttle | Notes |
|---|---|---|---|
| GET | `/settings/account` | auth | Account settings page. |
| PATCH | `/settings/account` | auth | Update account. |
| PATCH | `/settings/privacy` | auth | Privacy toggles. |
| PATCH | `/settings/notifications` | auth | Notification preferences. |
| POST | `/settings/deactivate` | auth | Soft-delete account (30-day grace; login restores). |
| GET | `/settings/profile` | auth | Profile edit page. |
| PATCH | `/settings/profile` | auth | Profile update (name/username/bio/location/website/birth_date/gender/avatar/cover). |
| — | GET /u/{user:username} | — | (not found — regenerate) |
| — | GET /u/{user:username}/followers | — | (not found — regenerate) |
| — | GET /u/{user:username}/following | — | (not found — regenerate) |
| GET | `/media/{path}` | auth | Streamed private media (auth required; path prefix whitelist avatars|covers|posts|groups; visibility enforced; 404 otherwise). |

## Remaining routes

| Method | Path | Notes |
|---|---|---|
| POST | `/g/{group}/posts` | Member-only post into group (multipart, same media rules as /posts). 302. Throttle: 10/min. |
| PATCH | `/g/{group}` | Admin group settings update (name/description/category/privacy, 403 otherwise). |
| DELETE | `/g/{group}` | Owner disbands group (403 for non-owners). |
| GET | `/g/{group}/edit` | Group settings form (admins). |
| GET | `/g/{group}/members` | Member list page (public groups: anyone; private: members). |
| GET | `/groups/create` | Create-group form. |
| GET | `/api/broadcasting/auth` | Sanctum-guarded channel authorization for the private channels `user.{id}` (badge/poller events), `conversation.{id}` (messages) and `App.Models.User.{id}` (Laravel default presence); 200 signed auth payload for authorized members, 403 otherwise. |
| GET | `/auth/email/verify` | Verification notice screen. |
| GET | `/auth/forgot-password` | Request-reset form (Inertia). |
| GET | `/messages/new/{user}` | Compose redirect (same as `/messages/new/{user:username}`). |
| GET | `/u/{user}` | Profile shorthand (binds by username). |
| GET | `/u/{user}/followers` | Followers list page. |
| GET | `/u/{user}/following` | Following list page. |
| GET | `/u/{user}/friends` | Mutual friends page (privacy-gated). |
