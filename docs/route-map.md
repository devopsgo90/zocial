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
