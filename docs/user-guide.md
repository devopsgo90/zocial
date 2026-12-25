# Zocial — User Guide

A tour of what Zocial does, written from the actual product screens
(`/…` paths refer to this deployment's URL).

## 1. Joining & signing in

- **Register** at `/auth/register`: pick a display name (2–100 chars), a
  lowercase username (3–30 chars, `a–z 0–9 _ .`, reserved names blocked),
  an email and a password of at least 8 characters. You are logged in
  immediately.
- **Verify your email** — click the link in the verification email. You can
  resend it from the notice bar at the top of the app.
- **Sign in** at `/auth/login`. After 5 wrong attempts for an email you'll
  be asked to wait ~1 minute ("Too many attempts").
- **Remember me** extends your session to 30 days.
- **Forgot password?** `/auth/forgot-password` emails a reset link
  (valid 24 h). Resetting also signs you in and logs out other devices.

## 2. Your profile & settings (`/settings/*`)

- `/settings/profile` — avatar, cover photo, name, username (checked for
  uniqueness), bio, location, website, birth date (13+ required), gender.
- `/settings/account` — email & username changes with password confirmation.
- `/settings/password` — requires your current password.
- `/settings/privacy` — who can see your posts by default, who can message
  you, and whether your profile appears in search/suggestions.
- `/settings/notifications` — per-type toggles (likes, comments, friend
  requests, messages, groups). Muted types never create badges.
- **Deactivate** (`/settings/deactivate`) — your account disappears but is
  permanently purged only after 30 days; logging in during the window
  restores everything.

## 3. Posting (`/feed`, composer at top)

- Text, up to 10 photos (jpg/png/webp/gif, ≤10 MB each — auto-converted to
  responsive WebP variants) or one video (mp4/webm/mov ≤100 MB).
- **Visibility** per post: Public · Friends · Only me.
- Editing (✎) keeps an "edited" marker; deleting removes media, comments
  and likes with it.
- Feed is infinite scroll (cursor pagination), newest first, and includes
  public posts of people you follow.
- **Share** reposts a public (or friend-of-friend-visible) post into your
  feed with an optional quote comment.

## 4. Interacting

- **Like** posts and comments — counters update instantly; unlike restores
  the count. The author is notified once per person per item (re-like
  quickly does not spam).
- **Comments** support one level of replies; deeper threads are flattened.
  You can edit or delete your own comments; a post's author can moderate
  (delete) comments on their posts.

## 5. Friends & followers

- Send a **friend request** from a profile (`/u/username`). The other side
  accepts or rejects from `/friend-requests`; accepting makes you mutual
  friends and auto-follows each other.
- **Follow** anyone without friendship — their public posts appear in your
  feed. `/u/username/followers` and `/following` list the graphs.
- **Suggestions** (sidebar + `/suggestions`) rank friends-of-friends,
  shared groups and same-city people.
- **Unfriend** keeps followers intact; **block** removes the friendship,
  blocks requests/messages/follows both ways and hides profiles.

## 6. Messaging (`/messages`)

- "Message" button on any profile (unless blocked / privacy-restricted)
  opens or creates a 1:1 thread.
- Inbox sorts by recent activity with unread badges; opening a thread marks
  incoming messages read. Scroll up for history.
- The compose box searches people by name or username.

## 7. Notifications (bell icon)

- Two badges: notifications and unread messages; both update live-ish
  (polling) and clear with "mark all read".
- Kinds: likes, comments & replies, comment likes, friend requests &
  accepts, follows, shares, group activity (posts, joins, mentions of
  your role changes).

## 8. Groups (`/groups`)

- Create a group (owner), **public** (anyone joins instantly, discoverable)
  or **private** (join = request, admins approve from `/g/slug/members`).
- Roles: Owner · Admin (settings, members, invites) · Moderator (approve,
  remove posts) · Member. Owner can transfer ownership; can't leave until
  transferred. Disbanding removes group posts (members' feeds stay).
- Group posts appear in your main feed tagged with the group.

## 9. Finding people & content

- `/search?q=…` — unified search across people, posts and groups with
  tabs (`type=people|posts|groups`); results respect every item's privacy.
- Type-ahead suggestions (max 5) appear in the top-nav search box.
- `/explore` — trending posts (weighted recent engagement), suggested
  groups and people.

## 10. Etiquette & safety notes

- Report buttons on posts/comments open a report form reviewed by the
  platform operators.
- Uploaded media is re-encoded; originals with hostile filenames or
  executable content are rejected.
- All list views are paginated; very long threads (50+ likes) use
  debounced notifications so authors aren't spammed.
