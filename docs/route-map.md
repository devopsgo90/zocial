# Zocial — Route Map & Naming Conventions

All routes are Inertia web routes (`routes/web.php`) returning page components.
JSON endpoints are used only for optimistic interactions (like, follow, read-state).
Names follow `resource.action`; URIs are kebab-case, plural resources, nested children.

## Auth (guest) — prefix: /auth
| Method | URI | Name | Controller | Middleware |
|---|---|---|---|---|
| GET | /auth/login | auth.login.show | Auth\LoginController@showForm | guest |
| POST | /auth/login | auth.login | Auth\LoginController@login | guest, throttle:login |
| POST | /auth/register | auth.register | Auth\RegisteredUserController@store | guest, throttle:register |
| POST | /auth/logout | auth.logout | Auth\AuthenticatedSessionController@destroy | auth |
| GET | /auth/forgot-password | auth.password.request | Auth\PasswordResetLinkController@create | guest |
| POST | /auth/forgot-password | auth.password.email | Auth\PasswordResetLinkController@store | guest, throttle |
| GET | /auth/reset-password/{token} | auth.password.reset | Auth\NewPasswordController@create | guest |
| POST | /auth/reset-password | auth.password.update | Auth\NewPasswordController@store | guest |
| GET | /auth/email/verify/{id}/{hash} | auth.verify | Auth\EmailVerificationController@verify | signed, throttle |
| POST | /auth/email/verification-notification | auth.verification.send | resend | auth, verified, throttle |

## Feed & Posts — prefix: / (auth)
| GET | / | feed.index | FeedController@index |
| POST | /posts | posts.store | PostController@store | throttle:posts |
| GET | /posts/{post} | posts.show | PostController@show |
| PATCH | /posts/{post} | posts.update | PostController@update | policy: update |
| DELETE | /posts/{post} | posts.destroy | PostController@destroy | policy: delete |
| POST | /posts/{post}/like | posts.like | PostLikeController@store | json (toggle) |
| POST | /posts/{post}/comments | comments.store | CommentController@store |
| DELETE | /comments/{comment} | comments.destroy | CommentController@destroy | policy |
| POST | /comments/{comment}/like | comments.like | CommentLikeController@store | json |
| POST | /posts/{post}/share | posts.share | PostShareController@store |

## Users, Friends, Follow
| GET | /u/{username} | users.show | ProfileController@show |
| GET | /u/{username}/friends | users.friends | ProfileController@connections (tab=friends) |
| GET | /u/{username}/followers | users.followers | ProfileController@connections (tab=followers) |
| GET | /u/{username}/following | users.following | ProfileController@connections (tab=following) |
| POST | /friends/requests | friend-requests.store | FriendRequestController@store |
| PATCH | /friends/requests/{friendship} | friend-requests.update | accept/reject (action field) |
| DELETE | /friends/requests/{friendship} | friend-requests.destroy | sender cancel / receiver decline |
| DELETE | /friends/{user:username} | friends.destroy | unfriend |
| POST | /users/{user:username}/follow | users.follow | FollowController@store |
| DELETE | /users/{user:username}/follow | users.unfollow | FollowController@destroy |
| GET | /friends | friends.index | my friends grid (search + pagination) |
| GET | /friend-requests | friend-requests.index | received + sent pending tabs |
| GET | /suggestions | friends.suggestions | JSON: suggested friends (mutual-ranked) |

## Comments (Phase 8)
| POST | /posts/{post}/comments | comments.store | CommentController@store (parent_id = reply) |
| PATCH | /comments/{comment} | comments.update | edit own (author only) |
| DELETE | /comments/{comment} | comments.destroy | author or post author |
| POST | /comments/{comment}/like | comments.like | JSON toggle (polymorphic) |

## Search (Phase 8 people tab; posts/groups extended in Phase 10)
| GET | /search?q= | search.index | SearchController@index (users by name/username) |

## Messaging (implemented Phase 9)
| GET | /messages | messages.index | conversation list (unread badges, ?q search) |
| GET | /messages/search | messages.search | JSON people picker for compose |
| GET | /messages/new/{username} | messages.compose | start/find 1:1, redirect to thread |
| GET | /messages/{conversation} | messages.show | thread, marks incoming read |
| GET | /messages/{conversation}/history | messages.history | JSON page (before=id, scroll-up) |
| POST | /messages/conversations | conversations.store | start/find 1:1 + first message |
| POST | /messages/{conversation} | messages.store | send message |
| PATCH | /messages/{conversation}/read | messages.read | json: mark read |

## Notifications
| GET | /notifications | notifications.index |
| GET | /notifications/count | notifications.count (json, polling) |
| PATCH | /notifications/read-all | notifications.readAll |
| PATCH | /notifications/{notification}/read | notifications.read (json) |

## Groups
| GET | /groups | groups.index (discover) |
| GET | /groups/create | groups.create |
| POST | /groups | groups.store |
| GET | /g/{slug} | groups.show (feed) |
| GET | /g/{slug}/edit | groups.edit (admin) |
| PATCH | /g/{slug} | groups.update |
| DELETE | /g/{slug} | groups.destroy |
| POST | /g/{slug}/join | groups.join |
| DELETE | /g/{slug}/leave | groups.leave |
| GET | /g/{slug}/members | groups.members |
| POST | /g/{slug}/posts | group posts (posts.store w/ group_id) |
| PATCH | /g/{slug}/members/{user} | role change / approve (admin) |
| DELETE | /g/{slug}/members/{user} | remove member (admin) |

## Search
| GET | /search?q=&type=all|people|posts|groups | search.index |

## Settings — prefix: /settings (auth, verified)
| GET | /settings/account | settings.account | edit name, username, email, password |
| PATCH | /settings/account | settings.account.update |
| PATCH | /settings/password | settings.password.update |
| GET | /settings/profile | settings.profile | avatar, cover, bio |
| POST | /settings/profile/avatar | avatar upload |
| POST | /settings/profile/cover | cover upload |
| GET | /settings/privacy | settings.privacy |
| PATCH | /settings/privacy | settings.privacy.update |
| GET | /settings/notifications | settings.notifications |
| PATCH | /settings/notifications | settings.notifications.update |
| POST | /settings/deactivate | settings.deactivate |
| POST | /settings/reactivate | settings.reactivate |

## Media Serving (signed URLs, access-checked)
| GET | /media/{type}/{path} | media.show | controller checks policy, streams from storage/app/media |

## API (reserved for future mobile/desktop clients)
Same resource semantics under `/api/v1/...` in `routes/api.php` with
`auth:sanctum`; not used by the web app itself (Inertia uses session auth).

## Conventions
- Page components mirror routes: `resources/js/Pages/Feed/Index.tsx`,
  `Pages/Profile/Show.tsx`, `Pages/Groups/Show.tsx`.
- Form Requests per write endpoint: `StorePostRequest`, `UpdateProfileRequest`, ...
- Resources for JSON: `PostResource`, `UserBriefResource`, `NotificationResource`.
- Redirects after writes return to origin page with flash message.
- All ids: route-model binding on `{post}`, `{user}` uses implicit binding
  by primary key; `{username}` and `{slug}` resolve explicitly.

## Owner Admin Portal (host: ADMIN_DOMAIN, e.g. admin.zocial.live)

All routes below live in `routes/admin.php`, are name-prefixed `admin.` and
mounted on the admin host only (`EnforceHostBoundary` 404s them everywhere
else; nothing else answers on that host). Stack: `owner.session`, `web`,
`auth:owner` + `EnsureOwner` (session idle/absolute/2FA policy), `EnsureOwnerIpAllowlist`.

### Auth (guard: owner)
| Method | URI | Name | Notes |
|---|---|---|---|
| GET/POST | /login | admin.login / admin.login.attempt | throttle:admin-login; deactivates-restore N/A |
| GET/POST | /2fa/challenge | admin.2fa.challenge(.store) | TOTP/ recovery code, 5-per-10-min lock |
| GET/POST | /2fa/enroll | admin.2fa.enroll(.store) | pending session only |
| GET | /2fa/recovery-codes | admin.2fa.recovery-codes | shown once per issuance |
| POST | /2fa/recovery-codes/dismiss | admin.2fa.recovery-codes.dismiss | audited |
| POST | /2fa/recovery-codes/regenerate | admin.2fa.recovery-codes.regenerate | EnsureOwnerReauth |
| POST | /2fa/reset | admin.2fa.reset | EnsureOwnerReauth; forces re-enroll |
| POST | /logout | admin.logout | |
| GET/POST | /password/reauth | admin.password.reauth(.store) | opens 10-min reauth window |
| GET/POST | /settings/password | admin.settings.password(.update) | change password |
| GET | /ping · /__me | admin.ping / admin.me | probes |

### Dashboard & monitoring
| GET | /dashboard | admin.dashboard | Overview (live counters) |
| GET | /monitoring | admin.monitoring | charts |
| GET | /api/summary · /api/live · /api/series | admin.api.* | JSON polling |

### Moderation (ADM/MOD)
| GET | /moderation | admin.moderation.index | tabs: pending/flagged/approved/rejected/history |
| GET | /moderation/{moderation} | admin.moderation.show | lean history payload |
| POST | /moderation/{moderation}/approve·reject·remove | admin.moderation.approve/… | confirm + note; audited + notifies author |
| GET | /moderation/media/{medium} | admin.moderation.media | owner-only private stream |
| GET/POST | /moderation/settings | admin.moderation.settings(.update) | thresholds/policy; audited |

### Advertisements (ADS)
| GET | /ads | admin.ads.index | state filters |
| GET/POST | /ads/create · /ads | admin.ads.create/store | media validation |
| GET/POST | /ads/{advertisement}/edit · /ads/{advertisement} | admin.ads.edit/update | |
| POST | /ads/{advertisement}/status · /delete | admin.ads.status/destroy | soft delete + media cleanup |
| GET | /ads/{advertisement}/media | admin.ads.media | owner preview stream |
| GET | /ads/{advertisement}/performance | admin.ads.performance | impressions/clicks/CTR/day chart |

### Users (no delete — by design)
| GET | /users | admin.users.index | search/filter/sort/pagination |
| GET | /users/{user} | admin.users.show | int id, withTrashed |
| POST | /users/{user}/suspend | admin.users.suspend | confirm + reason, audited, notified |
| POST | /users/{user}/reactivate | admin.users.reactivate | confirm, audited, notified |

### Analytics, system, settings
| GET | /analytics | admin.analytics | page |
| GET | /api/analytics | admin.api.analytics | totals = metric_snapshots sums + previous-period |
| GET | /system-activity | admin.system.index | audit viewer (action/target/date filters) |
| GET | /api/system-health | admin.api.health | db/redis/queue/failed/disk/presence |
| GET/POST | /settings | admin.settings.index/update | intervals, online timeout, ad limits, IP allowlist; audited |

### User-site ad surface (routes/web.php, host zocial.live, auth)
| GET | /ads/serve | ads.serve | placement query, 422 unknown |
| GET | /ads/{advertisement}/media | ads.media | only while running |
| GET | /ads/{advertisement}/impression | ads.impression | beacon, 30-min dedupe, throttled |
| GET | /ads/{advertisement}/click | ads.click | records + 302 stored destination |

## Saved & Recent (phase S1, user host, routes/web.php — auth)

| Method | URI | Name | Notes |
|---|---|---|---|
| POST | /posts/{post}/save | posts.save | idempotent toggle; view-policy gated; JSON {saved, savers_count} for the optimistic PostCard button, back() fallback |
| GET | /saved | saved.index | bookmarks, newest-save-first (correlated subquery on post_saves.created_at); hidden posts vanish; 10/page classic pagination |
| GET | /recent | recent.index | per-user Redis zset (zocial:recent:{id}, cap 50, TTL 30 d) hydrated through visibleTo; "Viewed …" stamps; outage = empty state, never 500 |

## Events (phase S2, user host, routes/web.php — auth)

| Method | URI | Name | Notes |
|---|---|---|---|
| GET | /events | events.index | upcoming (grouped by day) + last 20 past, visibleTo-gated |
| GET | /events/create | events.create | form; member-of-group required for group events |
| POST | /events | events.store | validates title/starts_at/ends_at-after/visibility/group; enters moderation pipeline (submit) |
| GET | /events/{event} | events.show | slug-bound; policy view; owner sees pending/flagged banner |
| GET/PATCH | /events/{event}/edit · /events/{event} | events.edit/update | creator only; update resubmits to moderation |
| DELETE | /events/{event} | events.destroy | creator or group staff; soft delete |
| POST | /events/{event}/rsvp | events.rsvp | going\|interested\|none (set, idempotent); JSON counts |

Data: `events` (user_id column so ModeratedContent author-exception works;
slug unique, unscoped-slug guard; moderation_status via the trait) +
`event_attendees` (unique user+event, response). Admin: the existing
Moderation Center handles `App\Models\Event` morphs natively (tabs,
type filter "Events", approve/reject/remove all audited) and links out via
absolute `public_url`.

Data: pivot table `post_saves` (user_id, post_id unique, timestamps). No new
tables for Recent by design (disposable history lives in Redis). The sidebar
Shortcuts section links /saved + /recent with active state; Events (a
wireframe placeholder through S1) became a real feature in S2 — see below.
