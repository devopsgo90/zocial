# Zocial — Social Media Platform

## 1. Project Overview

Zocial is a modern, full-featured social media platform built as a monolithic Laravel application with an Inertia.js-powered React frontend. The platform enables users to connect with friends, share posts with text and media, participate in group discussions, exchange real-time messages, and receive live notifications — all served from a single Ubuntu VPS without containerization.

The project targets small-to-medium community deployments (up to ~10,000 concurrent users) where operational simplicity is prioritized over horizontal scaling. Every component — web server, application runtime, database, cache, and queue workers — runs on one machine, keeping infrastructure costs and DevOps complexity minimal while still delivering a responsive, real-time user experience.

### Key Goals

- Deliver a polished, responsive social media experience comparable to mainstream platforms.
- Keep the deployment footprint to a single VPS with no Docker, Kubernetes, or external SaaS dependencies.
- Use battle-tested open-source technologies (Laravel, PostgreSQL, Redis, Nginx) for reliability.
- Prioritize real-time interactivity via WebSockets (Laravel Reverb) for messaging, notifications, and feed updates.
- Maintain a clean, modern UI with consistent branding and accessibility.

---

## 2. Business Requirements

### 2.1 Target Audience

- Individuals seeking a private or semi-private social network for communities, organizations, or interest groups.
- Communities of 100–10,000 active users.

### 2.2 Business Objectives

| # | Objective | Success Metric |
|---|-----------|---------------|
| B1 | User acquisition | 500 registered users within 3 months of launch |
| B2 | User engagement | Average session duration ≥ 8 minutes |
| B3 | Content creation | ≥ 30% of active users post at least once per week |
| B4 | Retention | 60-day retention rate ≥ 40% |
| B5 | Operational cost | Total monthly infrastructure cost ≤ $50 (single VPS) |

### 2.3 Constraints

- No third-party authentication providers (OAuth with Google/GitHub/etc.) in the initial release — email/password only.
- All media stored on the local filesystem (no S3 or CDN in v1).
- Single-server deployment; no multi-region or clustering.
- No paid features or monetization in v1.
- Port 443 is already occupied by another service on the target host; Nginx must bind HTTPS on an alternative port or the existing service must be coordinated with.

---

## 3. Functional Requirements

### 3.1 Authentication & Authorization (AUTH)

| ID | Requirement |
|----|------------|
| AUTH-01 | Users register with name, email, username, and password. |
| AUTH-02 | Email verification is required before full access is granted. |
| AUTH-03 | Login via email/password; sessions managed by Laravel Sanctum (cookie-based SPA auth). |
| AUTH-04 | "Remember me" option extends session lifetime to 30 days. |
| AUTH-05 | Password reset via emailed token link. |
| AUTH-06 | Users can change their password from account settings (requires current password). |
| AUTH-07 | Users can delete their own account (soft-delete with 30-day grace period). |
| AUTH-08 | Rate-limiting on login (5 attempts per minute) and registration (3 per hour per IP). |
| AUTH-09 | CSRF protection on all state-changing requests. |

### 3.2 User Profiles

| ID | Requirement |
|----|------------|
| PROF-01 | Each user has a public profile page at `/@username`. |
| PROF-02 | Profile displays avatar, cover photo, display name, bio, location, website, and join date. |
| PROF-03 | Users can edit their own profile (avatar upload, cover photo upload, bio, location, website). |
| PROF-04 | Avatar and cover photo uploads are validated (JPEG/PNG/WebP, max 5 MB avatar / 10 MB cover). |
| PROF-05 | Profile shows the user's posts, friends count, and followers count. |
| PROF-06 | Privacy toggle: profile visibility (public / friends-only). |

### 3.3 Feed (FEED)

| ID | Requirement |
|----|------------|
| FEED-01 | Home feed displays posts from friends and followed users, reverse-chronologically. |
| FEED-02 | Posts support text content (up to 5,000 characters). |
| FEED-03 | Posts support multiple media attachments (up to 10 images per post; JPEG/PNG/WebP/GIF, max 10 MB each). |
| FEED-04 | Posts can be liked, commented on, and shared (re-posted). |
| FEED-05 | Infinite scroll pagination (cursor-based, 20 posts per page). |
| FEED-06 | Users can delete their own posts. |
| FEED-07 | Users can edit their own posts within 15 minutes of creation. |
| FEED-08 | Post visibility options: public, friends-only, only-me. |
| FEED-09 | Feed auto-updates in real time when new posts from friends arrive (via WebSocket). |
| FEED-10 | "Explore" feed shows trending/recent public posts from all users. |

### 3.4 Friends & Followers (FRIEND)

| ID | Requirement |
|----|------------|
| FRIEND-01 | Users can send friend requests to other users. |
| FRIEND-02 | Friend requests can be accepted or declined. |
| FRIEND-03 | Either party can unfriend at any time. |
| FRIEND-04 | Users can follow other users without a friend request (one-way relationship). |
| FRIEND-05 | Users can unfollow at any time. |
| FRIEND-06 | Friends list is viewable on a user's profile. |
| FRIEND-07 | "People you may know" suggestions based on mutual friends. |
| FRIEND-08 | Friend request notification in real time. |

### 3.5 Messaging (MSG)

| ID | Requirement |
|----|------------|
| MSG-01 | Users can send direct messages to friends. |
| MSG-02 | Group conversations (up to 50 participants). |
| MSG-03 | Messages support text content (up to 2,000 characters). |
| MSG-04 | Messages support image attachments (1 image per message, max 10 MB). |
| MSG-05 | Real-time message delivery via WebSocket (Laravel Reverb). |
| MSG-06 | Typing indicators in active conversations. |
| MSG-07 | Read receipts (seen status). |
| MSG-08 | Conversation list sorted by most-recent message. |
| MSG-09 | Users can delete messages (for themselves only — "delete for me"). |
| MSG-10 | Users can leave group conversations. |

### 3.6 Notifications (NOTIF)

| ID | Requirement |
|----|------------|
| NOTIF-01 | In-app notification bell with unread count badge. |
| NOTIF-02 | Real-time push via WebSocket for: friend requests, post likes, comments, shares, messages, group invitations. |
| NOTIF-03 | Notification dropdown with infinite scroll. |
| NOTIF-04 | "Mark all as read" action. |
| NOTIF-05 | Individual notification mark-as-read on click. |
| NOTIF-06 | Notification preferences in settings (per-type enable/disable). |

### 3.7 Groups (GRP)

| ID | Requirement |
|----|------------|
| GRP-01 | Users can create groups with a name, description, cover photo, and privacy setting (public/private). |
| GRP-02 | Group creator is automatically the admin. |
| GRP-03 | Admins can invite users, approve join requests (private groups), and remove members. |
| GRP-04 | Admins can promote members to admin or moderator roles. |
| GRP-05 | Members can create posts within the group. |
| GRP-06 | Group feed displays posts reverse-chronologically. |
| GRP-07 | Public groups are discoverable via search; private groups require an invitation or approved request. |
| GRP-08 | Members can leave a group at any time. |
| GRP-09 | Group member count displayed on group page. |

### 3.8 Search (SRCH)

| ID | Requirement |
|----|------------|
| SRCH-01 | Global search bar in the top navigation. |
| SRCH-02 | Search users by name or username. |
| SRCH-03 | Search posts by text content. |
| SRCH-04 | Search groups by name. |
| SRCH-05 | Search results are paginated and categorized (Users, Posts, Groups tabs). |
| SRCH-06 | Debounced search-as-you-type suggestions (top 5 results). |

### 3.9 Settings (SET)

| ID | Requirement |
|----|------------|
| SET-01 | Account settings: change email, change password, delete account. |
| SET-02 | Profile settings: edit display name, bio, location, website, avatar, cover photo. |
| SET-03 | Privacy settings: profile visibility, who can send friend requests (everyone / friends-of-friends / nobody). |
| SET-04 | Notification settings: per-type toggles for in-app notifications. |
| SET-05 | Appearance settings: dark mode / light mode toggle (persisted per user). |

---

## 4. Non-Functional Requirements

### 4.1 Performance

| ID | Requirement | Target |
|----|------------|--------|
| PERF-01 | Time to First Contentful Paint (FCP) | ≤ 1.5 s on 4G connection |
| PERF-02 | API response time (p95) for feed/list endpoints | ≤ 300 ms |
| PERF-03 | API response time (p95) for mutations (post create, like, comment) | ≤ 500 ms |
| PERF-04 | WebSocket message delivery latency | ≤ 200 ms server-to-client |
| PERF-05 | Image upload processing (resize + store) | ≤ 3 s for a 10 MB image |
| PERF-06 | Database query count per page load | ≤ 15 queries (eager loading) |
| PERF-07 | Concurrent user capacity | ≥ 500 simultaneous active sessions |

### 4.2 Security

| ID | Requirement |
|----|------------|
| SEC-01 | All traffic served over HTTPS (TLS 1.2+). |
| SEC-02 | Passwords hashed with bcrypt (cost factor 12). |
| SEC-03 | CSRF tokens on all non-GET requests. |
| SEC-04 | XSS prevention: all user input sanitized on output; React auto-escapes by default. |
| SEC-05 | SQL injection prevention via Eloquent ORM parameterized queries. |
| SEC-06 | File upload validation: MIME type checking, extension whitelisting, file size limits. |
| SEC-07 | Rate limiting on all public endpoints (throttle middleware). |
| SEC-08 | Uploaded media stored outside the web root; served via signed URLs or controller-mediated responses. |
| SEC-09 | Content-Security-Policy, X-Frame-Options, X-Content-Type-Options headers configured in Nginx. |
| SEC-10 | Session fixation protection (regenerate session ID on login). |

### 4.3 Scalability

| ID | Requirement |
|----|------------|
| SCAL-01 | Stateless application layer (sessions in Redis) to allow future horizontal scaling. |
| SCAL-02 | Database indexes on all foreign keys and frequently queried columns. |
| SCAL-03 | Cache layer (Redis) for feed queries, user profiles, notification counts. |
| SCAL-04 | Queue-based processing for media uploads, email sending, notification dispatch. |
| SCAL-05 | Cursor-based pagination on all list endpoints (no OFFSET). |

### 4.4 Availability

| ID | Requirement |
|----|------------|
| AVAIL-01 | Target uptime: 99.5% (allows ~3.6 hours downtime/month). |
| AVAIL-02 | Automated daily database backups (pg_dump) retained for 14 days. |
| AVAIL-03 | systemd service management with automatic restart on failure (Restart=on-failure). |
| AVAIL-04 | Health-check endpoint (`/api/health`) returning service status of app, database, Redis, and queue. |
| AVAIL-05 | Log rotation configured for application and Nginx logs. |

---

## 5. Technology Stack

### 5.1 Frontend

| Component | Technology | Version / Notes |
|-----------|-----------|----------------|
| UI Framework | React | 19.x with TypeScript |
| TypeScript | TypeScript | 5.x, strict mode |
| Server Bridge | Inertia.js | 2.x (React adapter) — eliminates need for a separate API layer |
| CSS Framework | Tailwind CSS | 4.x, utility-first |
| Build Tool | Vite | 6.x, dev server + production bundling |
| Icons | Lucide React | Consistent, tree-shakeable icon set |
| State Management | React Context + Inertia shared data | No Redux; Inertia handles page-level state |
| Form Handling | Inertia `useForm` hook | Built-in validation error handling |
| Real-time Client | Laravel Echo + Reverb JS client | WebSocket subscriptions |
| Date Handling | date-fns | Lightweight date formatting |

### 5.2 Backend

| Component | Technology | Version / Notes |
|-----------|-----------|----------------|
| Language | PHP | 8.5 |
| Framework | Laravel | 12.x |
| Auth | Laravel Sanctum | Cookie-based SPA authentication |
| WebSockets | Laravel Reverb | First-party WebSocket server |
| Queue | Laravel Queue | Redis driver |
| File Storage | Laravel Filesystem | Local disk driver |
| Image Processing | Intervention Image | Resize, crop, thumbnails |
| Email | Laravel Mail | SMTP driver (Mailpit for dev) |
| Testing | PHPUnit + Pest | Feature and unit tests |
| Code Style | Laravel Pint | PSR-12 enforcement |

### 5.3 Data & Infrastructure

| Component | Technology | Version / Notes |
|-----------|-----------|----------------|
| Database | PostgreSQL | 18, single instance |
| Cache / Sessions / Queues | Redis | Latest stable, single instance |
| Web Server | Nginx | Reverse proxy to PHP-FPM, static file serving, HTTPS termination |
| PHP Runtime | PHP-FPM | Pool tuned for available RAM |
| Process Manager | systemd | Manages PHP-FPM, Nginx, Redis, PostgreSQL, queue workers, Reverb |
| OS | Ubuntu | 26.04.1 LTS (Resolute) |
| SSL/TLS | Let's Encrypt / self-signed | Certbot for automated renewal |
| Node.js | Node.js | v26.15.1 (for Vite builds and Inertia SSR) |

### 5.4 Explicitly Excluded

- **Docker / containers** — not used; all services run natively on the host.
- **External object storage** (S3, GCS) — media stored on local disk.
- **CDN** — static assets served directly by Nginx.
- **Elasticsearch** — search handled by PostgreSQL full-text search (`tsvector`/`tsquery`).
- **Third-party auth** (OAuth, social login) — email/password only in v1.

---

## 6. System Architecture

### 6.1 Overview

Zocial is a **monolithic Laravel application** using the **Inertia.js** protocol to serve a React SPA without a separate API. The request lifecycle is:

```
Browser ──HTTPS──▶ Nginx ──FastCGI──▶ PHP-FPM (Laravel)
                                          │
                     ┌────────────────────┼────────────────────┐
                     ▼                    ▼                    ▼
                PostgreSQL 18         Redis               Local Disk
                (data store)      (cache/session/queue)   (media files)
                                          │
                                          ▼
                                   Queue Workers (systemd)
                                          │
                                          ▼
                                   Laravel Reverb (WebSocket server)
                                          │
                                          ▼
                                   Browser (Echo client)
```

### 6.2 Request Flow

1. **Browser** sends an HTTPS request to **Nginx** (port 443 or configured alternative).
2. **Nginx** serves static assets directly from `/public`; all other requests are proxied to **PHP-FPM**.
3. **Laravel** processes the request through middleware (auth, CSRF, rate-limiting).
4. For Inertia requests, the controller returns an `Inertia::render('PageComponent', $props)` response.
5. On the first visit, Laravel renders a full HTML page with the React app bootstrapped and the initial page data embedded as JSON. Subsequent navigations are XHR requests that return only JSON props — Inertia swaps the React component client-side without a full reload.
6. **Background jobs** (email, media processing, notifications) are dispatched to the **Redis queue** and processed by **systemd-managed queue workers**.
7. **Real-time events** (new messages, notifications, typing indicators) are broadcast via **Laravel Reverb** over WebSocket connections.

### 6.3 Inertia.js SSR

- Server-side rendering is handled by a persistent Node.js process (`php artisan inertia:start-ssr`).
- Managed by systemd as a long-running service.
- Improves initial page load performance and SEO.

### 6.4 Directory Structure (Laravel Standard)

```
zocial/
├── app/
│   ├── Http/Controllers/     # Inertia page controllers
│   ├── Models/                # Eloquent models
│   ├── Events/                # Broadcast events
│   ├── Listeners/             # Event listeners
│   ├── Jobs/                  # Queue jobs
│   ├── Notifications/         # Notification classes
│   ├── Policies/              # Authorization policies
│   └── Services/              # Business logic services
├── config/
├── database/
│   ├── migrations/
│   ├── seeders/
│   └── factories/
├── resources/
│   ├── js/
│   │   ├── Components/        # Reusable React components
│   │   ├── Layouts/           # Layout components
│   │   ├── Pages/             # Inertia page components
│   │   ├── Hooks/             # Custom React hooks
│   │   └── app.tsx            # Inertia app bootstrap
│   └── css/
│       └── app.css            # Tailwind directives
├── routes/
│   ├── web.php                # Inertia routes
│   ├── channels.php           # Broadcast channel auth
│   └── console.php            # Artisan commands
├── storage/
│   └── app/media/             # Uploaded media files
├── public/
│   └── build/                 # Vite output
├── tests/
└── vite.config.ts
```

---

## 7. Database Design

> **Implementation reconciliation (2026-12-23, Phase 5).** The implemented schema in
> `database/migrations/` refines this section in four ways, decided at build time to
> reduce joins and duplication on a single VPS:
>
> 1. **No `user_profiles` table** — profile fields (`username`, `avatar_path`,
>    `cover_photo_path`, `bio`, `location`, `website`, `birth_date`, `gender`) live
>    directly on `users` (1:1 split added a join on every feed/profile read for no
>    normalization gain).
> 2. **`friend_requests` + `friendships` unified** into one `friendships` table with a
>    `status` lifecycle (`pending` → `accepted`/`rejected`, `accepted_at`), one row per
>    ordered pair (sender < receiver enforced by unique index; no self-check constraint).
>    Acceptance = status transition; unfriending = row deletion.
> 3. **`post_likes` + `comment_likes` unified** into one polymorphic `likes` table
>    (`user_id`, `likeable_id`, `likeable_type`) with a composite unique index — one
>    code path for all like toggles, no duplicated table logic.
> 4. **`group_posts` is `posts.group_id`** (nullable FK, indexed) exactly as foreseen
>    above; `shares` keeps its own table.
>
> Everything else (tables, indexes, soft deletes, denormalized counters, `user_settings`
> booleans + `notification_prefs` JSON) matches the design below. `blocked_users` and
> `reports` were added as forward-compat tables (privacy/abuse, Phase 8/11).

All tables use `bigint` auto-incrementing primary keys (`id`), `timestamptz` for `created_at` / `updated_at`, and foreign keys with `ON DELETE CASCADE` unless otherwise noted. UUIDs are not used to keep joins and indexes efficient on a single-server setup.

### 7.1 users

Core authentication table.

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK, auto-increment | |
| name | varchar(100) | NOT NULL | Display name |
| username | varchar(30) | NOT NULL, UNIQUE | Alphanumeric + underscores |
| email | varchar(255) | NOT NULL, UNIQUE | |
| email_verified_at | timestamptz | NULLABLE | |
| password | varchar(255) | NOT NULL | bcrypt hash |
| remember_token | varchar(100) | NULLABLE | |
| is_active | boolean | DEFAULT true | Soft-disable account |
| deleted_at | timestamptz | NULLABLE | Soft-delete (30-day grace) |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `users_email_unique`, `users_username_unique`, `users_deleted_at_index`.

### 7.2 user_profiles

Extended profile information (1:1 with users).

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| user_id | bigint | FK → users.id, UNIQUE, CASCADE | |
| avatar_path | varchar(500) | NULLABLE | Relative path in storage |
| cover_photo_path | varchar(500) | NULLABLE | |
| bio | text | NULLABLE | Max 500 chars (app-level) |
| location | varchar(100) | NULLABLE | |
| website | varchar(255) | NULLABLE | |
| date_of_birth | date | NULLABLE | |
| visibility | varchar(20) | DEFAULT 'public' | 'public' or 'friends_only' |
| dark_mode | boolean | DEFAULT false | |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `user_profiles_user_id_unique`.

### 7.3 friend_requests

Pending friend requests.

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| sender_id | bigint | FK → users.id, CASCADE | |
| receiver_id | bigint | FK → users.id, CASCADE | |
| status | varchar(20) | DEFAULT 'pending' | 'pending', 'accepted', 'declined' |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `UNIQUE(sender_id, receiver_id)`, `friend_requests_receiver_id_status_index`.

### 7.4 friendships

Accepted friendships (symmetric — one row per pair, always `user_id < friend_id`).

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| user_id | bigint | FK → users.id, CASCADE | Lower ID |
| friend_id | bigint | FK → users.id, CASCADE | Higher ID |
| created_at | timestamptz | | |

**Indexes:** `UNIQUE(user_id, friend_id)`, `friendships_friend_id_index`.

### 7.5 followers

One-way follow relationships.

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| follower_id | bigint | FK → users.id, CASCADE | The user who follows |
| followed_id | bigint | FK → users.id, CASCADE | The user being followed |
| created_at | timestamptz | | |

**Indexes:** `UNIQUE(follower_id, followed_id)`, `followers_followed_id_index`.

### 7.6 posts

User-generated content.

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| user_id | bigint | FK → users.id, CASCADE | Author |
| group_id | bigint | FK → groups.id, SET NULL, NULLABLE | If posted in a group |
| content | text | NULLABLE | Up to 5,000 chars |
| visibility | varchar(20) | DEFAULT 'public' | 'public', 'friends', 'only_me' |
| is_shared | boolean | DEFAULT false | Is this a re-share? |
| original_post_id | bigint | FK → posts.id, SET NULL, NULLABLE | Original post if shared |
| edited_at | timestamptz | NULLABLE | |
| likes_count | int | DEFAULT 0 | Denormalized counter |
| comments_count | int | DEFAULT 0 | Denormalized counter |
| shares_count | int | DEFAULT 0 | Denormalized counter |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `posts_user_id_created_at_index`, `posts_group_id_created_at_index`, `posts_visibility_created_at_index`.
**Full-text search:** GIN index on `to_tsvector('english', content)`.

### 7.7 post_media

Media attachments on posts (1:N with posts).

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| post_id | bigint | FK → posts.id, CASCADE | |
| file_path | varchar(500) | NOT NULL | Relative path in storage |
| file_type | varchar(20) | NOT NULL | 'image/jpeg', 'image/png', etc. |
| file_size | int | NOT NULL | Bytes |
| width | int | NULLABLE | Pixels |
| height | int | NULLABLE | Pixels |
| sort_order | smallint | DEFAULT 0 | Display order |
| created_at | timestamptz | | |

**Indexes:** `post_media_post_id_sort_order_index`.

### 7.8 post_likes

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| post_id | bigint | FK → posts.id, CASCADE | |
| user_id | bigint | FK → users.id, CASCADE | |
| created_at | timestamptz | | |

**Indexes:** `UNIQUE(post_id, user_id)`, `post_likes_user_id_index`.

### 7.9 comments

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| post_id | bigint | FK → posts.id, CASCADE | |
| user_id | bigint | FK → users.id, CASCADE | |
| parent_id | bigint | FK → comments.id, SET NULL, NULLABLE | For threaded replies |
| content | text | NOT NULL | Up to 1,000 chars |
| likes_count | int | DEFAULT 0 | Denormalized counter |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `comments_post_id_created_at_index`, `comments_parent_id_index`, `comments_user_id_index`.

### 7.10 comment_likes

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| comment_id | bigint | FK → comments.id, CASCADE | |
| user_id | bigint | FK → users.id, CASCADE | |
| created_at | timestamptz | | |

**Indexes:** `UNIQUE(comment_id, user_id)`.

### 7.11 post_shares

Tracks who shared which post (the shared post itself is a row in `posts` with `is_shared=true`).

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| user_id | bigint | FK → users.id, CASCADE | User who shared |
| post_id | bigint | FK → posts.id, CASCADE | Original post |
| shared_post_id | bigint | FK → posts.id, CASCADE | The new share post |
| created_at | timestamptz | | |

**Indexes:** `UNIQUE(user_id, post_id)` (a user can share a post only once), `post_shares_post_id_index`.

### 7.12 groups

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| name | varchar(100) | NOT NULL | |
| slug | varchar(120) | NOT NULL, UNIQUE | URL-friendly name |
| description | text | NULLABLE | |
| cover_photo_path | varchar(500) | NULLABLE | |
| privacy | varchar(20) | DEFAULT 'public' | 'public' or 'private' |
| creator_id | bigint | FK → users.id, SET NULL | |
| members_count | int | DEFAULT 0 | Denormalized |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `groups_slug_unique`, `groups_creator_id_index`.
**Full-text search:** GIN index on `to_tsvector('english', name || ' ' || coalesce(description, ''))`.

### 7.13 group_members

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| group_id | bigint | FK → groups.id, CASCADE | |
| user_id | bigint | FK → users.id, CASCADE | |
| role | varchar(20) | DEFAULT 'member' | 'admin', 'moderator', 'member' |
| status | varchar(20) | DEFAULT 'approved' | 'pending', 'approved' (for private groups) |
| joined_at | timestamptz | | |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `UNIQUE(group_id, user_id)`, `group_members_user_id_index`.

### 7.14 group_posts

Junction table linking posts to groups (posts.group_id also stored for query convenience; this table supports additional group-specific metadata).

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| group_id | bigint | FK → groups.id, CASCADE | |
| post_id | bigint | FK → posts.id, CASCADE | |
| is_pinned | boolean | DEFAULT false | Admins can pin posts |
| created_at | timestamptz | | |

**Indexes:** `UNIQUE(group_id, post_id)`, `group_posts_post_id_index`.

### 7.15 conversations

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| type | varchar(20) | DEFAULT 'direct' | 'direct' or 'group' |
| name | varchar(100) | NULLABLE | For group conversations |
| creator_id | bigint | FK → users.id, SET NULL | |
| last_message_id | bigint | NULLABLE | FK → messages.id (denormalized for sorting) |
| last_message_at | timestamptz | NULLABLE | |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `conversations_last_message_at_index`.

### 7.16 conversation_members

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| conversation_id | bigint | FK → conversations.id, CASCADE | |
| user_id | bigint | FK → users.id, CASCADE | |
| last_read_at | timestamptz | NULLABLE | For read receipts |
| is_muted | boolean | DEFAULT false | |
| joined_at | timestamptz | | |
| left_at | timestamptz | NULLABLE | NULL = still a member |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `UNIQUE(conversation_id, user_id)`, `conversation_members_user_id_index`.

### 7.17 messages

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| conversation_id | bigint | FK → conversations.id, CASCADE | |
| sender_id | bigint | FK → users.id, SET NULL | |
| content | text | NULLABLE | Up to 2,000 chars |
| media_path | varchar(500) | NULLABLE | Single image attachment |
| media_type | varchar(20) | NULLABLE | MIME type |
| is_system | boolean | DEFAULT false | System messages (user joined/left) |
| deleted_by | jsonb | DEFAULT '[]' | Array of user IDs who deleted this message |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `messages_conversation_id_created_at_index`, `messages_sender_id_index`.

### 7.18 notifications

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | uuid | PK | Laravel's default for notifications |
| type | varchar(255) | NOT NULL | Notification class name |
| notifiable_type | varchar(255) | NOT NULL | Polymorphic (always 'App\Models\User') |
| notifiable_id | bigint | NOT NULL | User ID |
| data | jsonb | NOT NULL | Notification payload |
| read_at | timestamptz | NULLABLE | |
| created_at | timestamptz | | |

**Indexes:** `notifications_notifiable_type_notifiable_id_index`, `notifications_read_at_index`.

### 7.19 user_settings

Per-user application settings.

| Column | Type | Constraints | Notes |
|--------|------|------------|-------|
| id | bigint | PK | |
| user_id | bigint | FK → users.id, CASCADE, UNIQUE | |
| notification_friend_requests | boolean | DEFAULT true | |
| notification_post_likes | boolean | DEFAULT true | |
| notification_comments | boolean | DEFAULT true | |
| notification_shares | boolean | DEFAULT true | |
| notification_messages | boolean | DEFAULT true | |
| notification_group_invites | boolean | DEFAULT true | |
| friend_request_privacy | varchar(30) | DEFAULT 'everyone' | 'everyone', 'friends_of_friends', 'nobody' |
| created_at | timestamptz | | |
| updated_at | timestamptz | | |

**Indexes:** `user_settings_user_id_unique`.

### 7.20 Entity-Relationship Summary

```
users ──1:1──▶ user_profiles
users ──1:1──▶ user_settings
users ──1:N──▶ posts
users ──1:N──▶ friend_requests (as sender or receiver)
users ──N:M──▶ users (via friendships)
users ──N:M──▶ users (via followers)
users ──N:M──▶ posts (via post_likes)
users ──1:N──▶ comments
users ──N:M──▶ comments (via comment_likes)
users ──N:M──▶ groups (via group_members)
users ──N:M──▶ conversations (via conversation_members)
users ──1:N──▶ messages (as sender)
users ──1:N──▶ notifications (as notifiable)

posts ──1:N──▶ post_media
posts ──1:N──▶ post_likes
posts ──1:N──▶ comments
posts ──1:N──▶ post_shares
posts ──N:1──▶ groups (optional)

comments ──1:N──▶ comment_likes
comments ──N:1──▶ comments (self-referential, parent_id)

groups ──1:N──▶ group_members
groups ──1:N──▶ group_posts

conversations ──1:N──▶ conversation_members
conversations ──1:N──▶ messages
```

---

## 8. Security Requirements

### 8.1 Authentication Security

- Passwords must meet minimum complexity: ≥ 8 characters, at least one uppercase, one lowercase, one digit.
- Bcrypt hashing with cost factor 12 (adjustable via config).
- Session tokens are HttpOnly, Secure, SameSite=Lax cookies.
- Sanctum guards API routes; Inertia middleware guards web routes.
- Failed login attempts are logged with IP and timestamp.
- Account lockout after 5 consecutive failed login attempts (5-minute cooldown).

### 8.2 Data Protection

- All database connections use SSL/TLS in production.
- Sensitive configuration values stored in `.env` file (never committed to version control).
- User-uploaded files validated server-side (MIME type sniffing, not just extension).
- File names are randomized (UUID-based) to prevent enumeration.
- Private media (messages, friends-only posts) served through authenticated controller routes, not direct Nginx static file serving.

### 8.3 Application Security

- Laravel's built-in CSRF middleware enabled on all routes.
- Content-Security-Policy header restricting script sources to self.
- X-Frame-Options: DENY to prevent clickjacking.
- X-Content-Type-Options: nosniff.
- Referrer-Policy: strict-origin-when-cross-origin.
- Rate limiting: 60 requests/minute for authenticated users, 20/minute for guests.
- Input validation on every form request (Laravel Form Request classes).
- Mass assignment protection via `$fillable` on all Eloquent models.

### 8.4 Infrastructure Security

- SSH access via key-only authentication (password auth disabled).
- PostgreSQL listens only on localhost (no external connections).
- Redis listens only on localhost, `requirepass` configured.
- Nginx does not expose server version (`server_tokens off`).
- PHP-FPM runs as a dedicated `www-data` user with minimal permissions.
- Firewall (ufw) allows only SSH, HTTP, HTTPS, and the WebSocket port.

---

## 9. UI/UX Specifications

### 9.1 Brand Colors

| Token | Hex | Usage |
|-------|-----|-------|
| Primary | `#7C3AED` | Buttons, links, active states, primary actions |
| Secondary | `#6D28D9` | Hover states, secondary buttons, header accents |
| Accent | `#A78BFA` | Highlights, badges, focus rings, subtle accents |
| Background | `#FFFFFF` | Page background (light mode) |
| Surface | `#F8FAFC` | Cards, panels, sidebar backgrounds |
| Text | `#1E293B` | Primary text color |
| Text Secondary | `#64748B` | Muted text, timestamps, metadata |
| Border | `#E5E7EB` | Dividers, card borders, input borders |
| Success | `#10B981` | Success states, online indicators |
| Danger | `#EF4444` | Delete actions, error messages |
| Warning | `#F59E0B` | Warning messages |

### 9.2 Dark Mode Colors

| Token | Hex |
|-------|-----|
| Background | `#0F172A` |
| Surface | `#1E293B` |
| Text | `#F1F5F9` |
| Text Secondary | `#94A3B8` |
| Border | `#334155` |

### 9.3 Typography

- **Font Family:** Inter (Google Fonts) with system font fallback stack.
- **Base Size:** 16px (1rem).
- **Scale:** Tailwind's default type scale (xs through 4xl).
- **Line Height:** 1.5 for body text, 1.2 for headings.
- **Font Weights:** 400 (normal), 500 (medium), 600 (semibold), 700 (bold).

### 9.4 Layout Structure

#### Desktop (≥ 1024px)

```
┌──────────────────────────────────────────────────────────────┐
│  Top Navigation Bar (sticky)                                 │
│  [Logo]  [Search Bar]              [Notifications] [Avatar]  │
├────────────┬─────────────────────────┬───────────────────────┤
│            │                         │                       │
│  Left      │   Center Content        │   Right Sidebar       │
│  Sidebar   │   (Feed / Page)         │   (Contacts,          │
│  (Nav)     │                         │    Suggestions,       │
│            │                         │    Trending)          │
│  240px     │   flex-1 (max 680px)    │   300px               │
│            │                         │                       │
│  - Home    │                         │  Online Friends       │
│  - Profile │                         │  Suggested Users      │
│  - Friends │                         │  Trending Posts       │
│  - Groups  │                         │                       │
│  - Messages│                         │                       │
│  - Settings│                         │                       │
│            │                         │                       │
└────────────┴─────────────────────────┴───────────────────────┘
```

#### Tablet (768px – 1023px)

- Left sidebar collapses to icons only (60px).
- Right sidebar hidden; content accessible via dedicated pages.
- Center content expands to fill available space.

#### Mobile (< 768px)

- Top navigation simplified: logo + hamburger menu + notifications.
- Left sidebar becomes a full-screen overlay menu triggered by hamburger.
- Right sidebar content moved to dedicated pages.
- Bottom navigation bar with 5 key items: Home, Search, Create Post, Messages, Profile.
- Full-width content area.

### 9.5 Component Library

| Component | Description |
|-----------|------------|
| Button | Primary, secondary, outline, ghost, danger variants; sm/md/lg sizes |
| Input | Text, email, password, textarea with label, helper text, error state |
| Avatar | Circular, sm/md/lg/xl sizes, with optional online indicator dot |
| Card | Surface-colored container with border, padding, optional header/footer |
| Modal | Centered overlay dialog with backdrop, close button, focus trap |
| Dropdown | Click-triggered popover menu with dividers and icons |
| Badge | Small pill for counts (notifications, messages) |
| Toast | Bottom-right notification toasts for success/error/info feedback |
| Skeleton | Loading placeholders matching content shape |
| PostCard | Author header, text content, media grid, action bar (like/comment/share) |
| CommentThread | Indented replies with collapse/expand |
| MessageBubble | Left/right aligned chat bubbles with timestamps |
| UserListItem | Avatar + name + username + action button (add friend, follow) |

### 9.6 Interaction Patterns

- **Optimistic UI:** Likes, follows, and read-status updates apply instantly with rollback on failure.
- **Infinite scroll:** Feed, comments, messages, and notification lists load more on scroll.
- **Pull to refresh:** On mobile, pull down on feed to refresh.
- **Skeleton screens:** Shown during page transitions instead of spinners.
- **Transitions:** Subtle fade/slide transitions on page changes (Inertia `progress` bar + component transitions).
- **Confirmation dialogs:** Required for destructive actions (delete post, leave group, unfriend).

---

## 10. Deployment Architecture

### 10.1 Server Specification

| Property | Value |
|----------|-------|
| Provider | DigitalOcean (or equivalent) |
| Plan | DO-Regular, 4 vCPUs |
| RAM | 7.7 GB total |
| Disk | 155 GB (134 GB available) |
| OS | Ubuntu 26.04.1 LTS (Resolute) |
| Kernel | 7.0.0 |
| Node.js | v26.15.1 (pre-installed) |
| npm | 12.2.2 (pre-installed) |

### 10.2 Services and Ports

| Service | Port | Protocol | Managed By |
|---------|------|----------|-----------|
| Nginx | 80, 8443* | HTTP/HTTPS | systemd |
| PHP-FPM | unix socket | FastCGI | systemd |
| PostgreSQL 18 | 5432 (localhost) | TCP | systemd |
| Redis | 6379 (localhost) | TCP | systemd |
| Laravel Reverb | 8080 | WebSocket | systemd |
| Inertia SSR | 13714 | HTTP (internal) | systemd |

*Port 443 is occupied; Nginx HTTPS must use an alternative port (e.g., 8443) or the conflicting service must be reconfigured.

### 10.3 systemd Service Units

| Unit | Description | Restart Policy |
|------|------------|---------------|
| `nginx.service` | Web server / reverse proxy | on-failure |
| `php8.5-fpm.service` | PHP FastCGI process manager | on-failure |
| `postgresql.service` | Database server | on-failure |
| `redis-server.service` | Cache and queue broker | on-failure |
| `zocial-queue.service` | Laravel queue worker (`php artisan queue:work`) | always |
| `zocial-reverb.service` | Laravel Reverb WebSocket server | always |
| `zocial-ssr.service` | Inertia SSR Node.js process | always |
| `zocial-scheduler.timer` | Laravel scheduler (runs every minute) | — |

### 10.4 Nginx Configuration Outline

```
# Redirect HTTP to HTTPS
server {
    listen 80;
    server_name zocial.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 8443 ssl http2;
    server_name zocial.example.com;

    ssl_certificate /etc/letsencrypt/live/zocial.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/zocial.example.com/privkey.pem;

    root /home/hermes/projects/zocial/public;
    index index.php;

    # Static assets (Vite build output)
    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }

    # PHP-FPM
    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Inertia / Laravel routing
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # WebSocket proxy for Reverb
    location /app/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
    }
}
```

### 10.5 PHP-FPM Pool Tuning

```ini
[zocial]
user = www-data
group = www-data
listen = /run/php/php8.5-fpm.sock
pm = dynamic
pm.max_children = 20
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 8
pm.max_requests = 500
```

### 10.6 Backup Strategy

- **Database:** Daily `pg_dump` to `/var/backups/zocial/` via cron at 03:00 UTC.
- **Media:** Daily rsync of `storage/app/media/` to a backup directory.
- **Retention:** 14 daily backups retained; older ones pruned automatically.
- **.env and config:** Backed up alongside database dumps.

### 10.7 Deployment Process

1. SSH into the server.
2. `cd /home/hermes/projects/zocial`
3. `php artisan down` — enable maintenance mode.
4. `git pull origin main` — pull latest code.
5. `composer install --no-dev --optimize-autoloader` — install PHP dependencies.
6. `npm ci && npm run build` — build frontend assets.
7. `php artisan migrate --force` — run database migrations.
8. `php artisan config:cache && php artisan route:cache && php artisan view:cache` — cache configuration.
9. `sudo systemctl restart php8.5-fpm zocial-queue zocial-reverb zocial-ssr` — restart services.
10. `php artisan up` — disable maintenance mode.

---

## 11. Development Phases

### Phase 1: Project Architecture & Setup (Week 1)

- Initialize Laravel project with Inertia.js, React, TypeScript, Tailwind CSS, Vite.
- Configure development environment (PHP 8.5, PostgreSQL 18, Redis).
- Set up Vite with React and TypeScript.
- Configure Tailwind CSS with brand colors and design tokens.
- Set up Laravel Sanctum for SPA authentication.
- Create base layout components (AppLayout, GuestLayout).
- Configure ESLint, Prettier, Laravel Pint.
- Initialize Git repository with branching strategy.

### Phase 2: Database Schema & Models (Week 2)

- Create all migrations for the 19 tables defined in Section 7.
- Define Eloquent models with relationships, `$fillable`, casts, and scopes.
- Create model factories and database seeders.
- Write and run migration tests.
- Set up PostgreSQL full-text search indexes.

### Phase 3: Authentication System (Week 3)

- Registration page with validation.
- Login page with "remember me."
- Email verification flow.
- Password reset flow.
- Authentication middleware and route protection.
- Session management with Redis.
- CSRF configuration for Inertia.

### Phase 4: User Profiles (Week 4)

- Profile page (`/@username`) with posts, friends, followers tabs.
- Profile editing (avatar upload, cover photo, bio, location, website).
- Image upload processing (resize, thumbnail generation).
- Profile visibility settings.

### Phase 5: Post System & Feed (Weeks 5–6)

- Create post form (text + multi-image upload).
- Post display component (PostCard).
- Home feed with cursor-based infinite scroll.
- Explore feed with public posts.
- Post visibility controls.
- Post editing (within 15-minute window).
- Post deletion with confirmation.
- Like/unlike functionality with optimistic UI.
- Share/re-post functionality.

### Phase 6: Comments System (Week 7)

- Comment creation on posts.
- Threaded replies (nested comments).
- Comment likes.
- Comment editing and deletion.
- Comment count updates (denormalized).

### Phase 7: Friends & Followers (Week 8)

- Send/accept/decline friend requests.
- Unfriend functionality.
- Follow/unfollow functionality.
- Friends list page.
- Followers/following lists.
- "People you may know" suggestions (mutual friends algorithm).

### Phase 8: Real-time Features (Week 9)

- Set up Laravel Reverb WebSocket server.
- Configure Laravel Echo on the frontend.
- Real-time notifications (friend requests, likes, comments, shares).
- Real-time feed updates (new posts from friends).
- Online presence indicators.

### Phase 9: Messaging System (Weeks 10–11)

- Conversation list page.
- Direct message creation.
- Group conversation creation.
- Real-time message delivery.
- Typing indicators.
- Read receipts.
- Message deletion ("delete for me").
- Image attachments in messages.
- Leave group conversation.

### Phase 10: Groups (Week 12)

- Group creation with settings.
- Group page with member list and feed.
- Join/leave group.
- Private group: join request + admin approval.
- Admin tools: invite, remove, promote members.
- Pin posts in groups.
- Group search and discovery.

### Phase 11: Notifications & Search (Week 13)

- Notification system (database + broadcast).
- Notification bell with unread count.
- Notification dropdown with infinite scroll.
- Mark as read (individual + bulk).
- Global search (users, posts, groups) with PostgreSQL full-text search.
- Search-as-you-type suggestions (debounced).

### Phase 12: Settings, Polish & Testing (Weeks 14–15)

- Account settings page.
- Privacy settings page.
- Notification preference toggles.
- Dark mode implementation.
- Responsive design refinement (tablet + mobile).
- Accessibility audit (keyboard navigation, ARIA labels, color contrast).
- Performance optimization (lazy loading, code splitting, query optimization).
- Comprehensive test suite (feature tests for all endpoints, unit tests for services).
- Load testing with realistic data volumes.

### Phase 13: Production Deployment (Week 16)

- Install and configure all server software (Nginx, PHP-FPM, PostgreSQL, Redis).
- Configure HTTPS (Let's Encrypt or self-signed).
- Set up systemd service units for all components.
- Configure firewall (ufw).
- Deploy application code.
- Run production migrations and seeders.
- Configure automated backups.
- Set up log rotation.
- Smoke test all features in production.
- Monitor performance and error rates for 48 hours post-launch.

---

## 12. Acceptance Criteria

### 12.1 Authentication

- [ ] User can register with name, email, username, and password.
- [ ] User receives a verification email and can verify their account.
- [ ] User can log in and log out.
- [ ] User can reset their password via email.
- [ ] Unverified users have restricted access.
- [ ] Rate limiting prevents brute-force login attempts.

### 12.2 Profiles

- [ ] User can view any public profile at `/@username`.
- [ ] User can edit their own profile (avatar, cover, bio, location, website).
- [ ] Uploaded images are resized and stored correctly.
- [ ] Friends-only profiles are hidden from non-friends.

### 12.3 Posts & Feed

- [ ] User can create a text post with up to 10 image attachments.
- [ ] Home feed shows posts from friends and followed users.
- [ ] Infinite scroll loads additional posts without page reload.
- [ ] User can like, comment on, and share posts.
- [ ] User can edit their post within 15 minutes.
- [ ] User can delete their own post.
- [ ] Post visibility settings (public, friends, only-me) are enforced.

### 12.4 Comments

- [ ] User can comment on a post.
- [ ] User can reply to a comment (threaded).
- [ ] User can like a comment.
- [ ] Comment and like counts are accurate.

### 12.5 Friends & Followers

- [ ] User can send, accept, and decline friend requests.
- [ ] User can unfriend another user.
- [ ] User can follow and unfollow other users.
- [ ] "People you may know" shows users with mutual friends.

### 12.6 Messaging

- [ ] User can start a direct conversation with a friend.
- [ ] User can create a group conversation.
- [ ] Messages are delivered in real time via WebSocket.
- [ ] Typing indicators appear when the other user is typing.
- [ ] Read receipts update when a message is seen.
- [ ] User can send an image in a message.

### 12.7 Notifications

- [ ] User receives real-time notifications for friend requests, likes, comments, shares, and messages.
- [ ] Notification bell shows accurate unread count.
- [ ] User can mark notifications as read (individual and bulk).
- [ ] User can configure notification preferences.

### 12.8 Groups

- [ ] User can create a public or private group.
- [ ] User can join a public group instantly.
- [ ] User can request to join a private group; admin can approve/decline.
- [ ] Group admin can remove members and promote roles.
- [ ] Group feed displays posts created within the group.

### 12.9 Search

- [ ] Global search returns relevant users, posts, and groups.
- [ ] Search-as-you-type shows top 5 suggestions.
- [ ] Search results are paginated.

### 12.10 Settings

- [ ] User can change email and password.
- [ ] User can toggle dark mode.
- [ ] User can configure privacy settings.
- [ ] User can delete their account (soft-delete).

### 12.11 Non-Functional

- [ ] All pages load with FCP ≤ 1.5 s on a 4G connection.
- [ ] API responses return within 300 ms (p95) for read endpoints.
- [ ] Application handles 500 concurrent users without degradation.
- [ ] All traffic is served over HTTPS.
- [ ] No XSS or SQL injection vulnerabilities (verified by manual audit).
- [ ] Automated daily database backups are running and verified restorable.
- [ ] All systemd services restart automatically on failure.
- [ ] Health-check endpoint (`/api/health`) reports status of all services.

### 12.12 Deployment

- [ ] Application is running on the target Ubuntu 26.04 VPS.
- [ ] Nginx serves the application over HTTPS.
- [ ] PHP-FPM, PostgreSQL, Redis, queue workers, Reverb, and SSR are all running as systemd services.
- [ ] Media uploads are stored on local disk and served correctly.
- [ ] Log rotation is configured for application and Nginx logs.
- [ ] Firewall allows only necessary ports.

---

# PART II — OWNER ADMIN PORTAL (`admin.zocial.live`)

> Added 2026-12-25. Status: **planned, awaiting owner approval** — nothing in this
> part is implemented or deployed yet. Assessment, designs, resource estimates and
> the deployment procedure are in `docs/admin-portal-plan.md`; tasks are
> TASK-191 … TASK-270 in `tasks.id` (phases A1–A10).

## 13. Admin Portal Overview

The Owner Admin Portal ("Zocial Owner Console") is an extension of the existing
Zocial application, served from the same codebase, database, Redis, PHP-FPM pool
and nginx at `https://admin.zocial.live`. It has exactly one administrator: the
owner of the VPS. All interface text is English.

### 13.1 Stack reconciliation (measured 2026-12-25)

Section 5 predates the build. The installed stack the portal must reuse is:
PHP 8.5.4 · Laravel 13.49 · inertia-laravel 3.8 / @inertiajs/react 3.12 ·
React 19.3 · TypeScript 7.1 · Vite 8.4 · Tailwind 4.3 · PostgreSQL 18.7 ·
Redis 8.0 · nginx 1.28. Laravel Reverb and Inertia SSR listed in sections 5, 6
and 10 were never installed; real-time behaviour is HTTP polling
(`resources/js/Hooks/useRealtime.ts`). nginx serves HTTPS on 443.

### 13.2 Constraints

- No new framework, no separate database, no Docker, no new resident daemon.
- Schema changes are additive only; existing accounts and content are preserved.
- `zocial.live` must keep working throughout; its nginx file is not edited.
- No production change (code, migration, nginx, service) without explicit owner approval.
- External moderation APIs are optional and off until the owner approves one.

## 14. Admin Portal Functional Requirements

### 14.1 Access & Security (ADM)

| ID | Requirement | Priority |
|----|-------------|----------|
| ADM-01 | Exactly one administrator account; enforced by a database constraint. | P0 |
| ADM-02 | No registration, invitation, or role management UI for administrators. | P0 |
| ADM-03 | The administrator credential is separate from social `users` accounts and is created only by an interactive server-side command. | P0 |
| ADM-04 | Password + TOTP two-factor login with one-time recovery codes; 2FA enrollment forced at first login. | P0 |
| ADM-05 | Every admin route and JSON endpoint verifies owner authorization on the server. | P0 |
| ADM-06 | Admin routes answer only on the admin hostname; user-site routes do not answer there. | P0 |
| ADM-07 | Login rate limiting (5/min) with lockout; generic failure messages. | P0 |
| ADM-08 | Dedicated session cookie (host-only, Secure, HttpOnly, SameSite=Strict), 30 min idle timeout, 12 h absolute lifetime, regeneration on login. | P0 |
| ADM-09 | CSRF protection on all state-changing admin requests. | P0 |
| ADM-10 | Secure logout invalidating the session. | P0 |
| ADM-11 | Audit log entry for every administrative action and every login attempt. | P0 |
| ADM-12 | Optional IP allowlist, disabled unless the owner configures it. | P2 |
| ADM-13 | No admin credential or secret in source code, `.env.example`, or front-end bundles; admin UI code is not shipped to `zocial.live` visitors. | P0 |

### 14.2 Dashboard & Live Monitoring (MON)

| ID | Requirement | Priority |
|----|-------------|----------|
| MON-01 | User statistics: total registered, new today / this week / this month, active (24 h), online now. | P0 |
| MON-02 | Content statistics: total posts, comments, likes, shares; posts today; posts pending moderation; rejected posts. | P0 |
| MON-03 | Live activity lists: online users, recent registrations, posts, likes, comments, user activity. | P0 |
| MON-04 | All figures come from the database or recorded metrics; nothing hard-coded or simulated. | P0 |
| MON-05 | Online detection by activity heartbeat with a defined timeout (120 s), one count per user, held in Redis, no extra database write per heartbeat. | P0 |
| MON-06 | The UI distinguishes Total Registered, Online Now, and Recently Active. | P0 |
| MON-07 | Automatic refresh without page reload: online/summary 10 s, activity 15 s, intervals configurable. | P0 |
| MON-08 | Interactive time-series charts: online users (area), registrations, posts, likes (lines), comments + shares (multi-series); axes, tooltips, legend, smooth updates, responsive. | P0 |
| MON-09 | Time filters: 1 h, 6 h, 24 h, 7 d, 30 d, 90 d, custom range; bucket interval adapts (1 min, 5 min, 15 min, 1 h, 1 d, 1 d; custom ≤ 200 points). | P0 |
| MON-10 | Historical metrics stored in PostgreSQL by a scheduled job (one row per minute, rolled up to hourly after 90 days); survives restarts. Individual heartbeats are never stored. | P0 |
| MON-11 | Summary cards above the charts: current online, peak online, total registered, new registrations, posts, likes — period-based ones follow the selected range. | P0 |
| MON-12 | Peak and lowest online values with timestamps for the selected range. | P1 |
| MON-13 | Missing measurements appear as gaps, never interpolated; "Last updated" timestamp shown; stale state indicated when a refresh fails. | P0 |
| MON-14 | Cumulative totals and period activity are never mixed in one figure. | P0 |

### 14.3 Content Moderation (MOD)

| ID | Requirement | Priority |
|----|-------------|----------|
| MOD-01 | `moderation_status` on posts and comments: pending, approved, flagged, rejected, removed. | P0 |
| MOD-02 | Only `approved` content is returned by any user-facing query; enforced in the data layer for feed, profile, explore, trending, search, groups, post page, shares, likes, comments. | P0 |
| MOD-03 | Media of unpublished content is not retrievable through media URLs by anyone except its author and the owner. | P0 |
| MOD-04 | Automated analysis of post text, comment text, images, and sampled video frames. | P0 |
| MOD-05 | Configurable categories: sexual/explicit, nudity, graphic violence, hate speech, harassment/bullying, threats/abuse, spam/malicious links, dangerous/illegal, custom. | P0 |
| MOD-06 | Modular provider interface; local providers by default; external API adapter present but disabled until approved. | P0 |
| MOD-07 | Safe content is published automatically; text-only content is decided within the request. | P0 |
| MOD-08 | Fail closed: provider error, timeout, or unprocessed item is flagged for review, never published. | P0 |
| MOD-09 | Only the owner can approve or reject flagged content; rejected content stays unpublished. | P0 |
| MOD-10 | The creator is notified of pending, approved, rejected, and removed states and sees the status on their own item. Owner revision (2026-12-26): non-sensitive content that auto-approves is published silently — no notification to the creator or the admin; notifications remain for flagged/rejected/removed outcomes and human owner decisions. | P1 |
| MOD-11 | Editing published content re-submits it to moderation. | P0 |
| MOD-12 | Moderation Center: Pending Review, Flagged, Approved, Rejected, History; each item shows ID, creator, type, submitted at, categories, risk score, text and media preview, status. | P0 |
| MOD-13 | Owner actions: Approve, Reject, Remove Published Content, Review User Profile, View History; confirmation on destructive actions. | P0 |
| MOD-14 | Every automated verdict and owner decision is recorded in moderation history; owner decisions also in the audit log. | P0 |
| MOD-15 | Owner-configurable thresholds, per-category policy, custom term list, and a "hold all media for review" switch. | P1 |
| MOD-16 | Existing content remains published; an optional rescan lists hits without unpublishing. | P2 |

Known limits to be stated in the UI and owner guide: local text rules do not
understand context; the local image classifier covers nudity/sexual content only;
graphic violence and hate symbols in images or video require an external provider
or manual review; video audio is not analyzed.

### 14.4 Advertisements (ADS)

| ID | Requirement | Priority |
|----|-------------|----------|
| ADS-01 | Create, edit, activate, deactivate, schedule, delete advertisements. | P0 |
| ADS-02 | Banner ads: JPG/JPEG/PNG/WebP image, title, description, destination URL, start, end, placement, status, preview. | P0 |
| ADS-03 | Video ads: MP4/WebM, same fields, preview, duration validation. | P0 |
| ADS-04 | Upload validation by content (MIME sniffing, image decode, ffprobe), configurable size/duration/storage limits. | P0 |
| ADS-05 | Uploaded files stored outside the web root; never executable. | P0 |
| ADS-06 | Placements: Feed Banner, Feed Video, Sidebar Banner, Explore Banner. | P0 |
| ADS-07 | Ads become eligible at their start time and stop at their end time without manual action; inactive and expired ads are never served. | P0 |
| ADS-08 | `zocial.live` retrieves running ads from the backend and labels each one "Sponsored". | P0 |
| ADS-09 | Impressions and clicks recorded per ad per day; CTR derived; obvious duplicate impressions suppressed (per viewer per 30 min). | P0 |
| ADS-10 | Performance report per ad with a by-date view; impressions are not described as unique users. | P1 |
| ADS-11 | Click tracking redirects only to the stored http/https destination. | P0 |

### 14.5 User Management (USR)

| ID | Requirement | Priority |
|----|-------------|----------|
| USR-01 | Search users by name, username, or email; filter by status. | P0 |
| USR-02 | View profile, registration date, last activity, posts, account status. | P0 |
| USR-03 | Suspend (with reason) and reactivate accounts, each with confirmation. | P0 |
| USR-04 | Suspended users cannot log in and lose access on their next request. | P0 |
| USR-05 | No permanent delete action. | P0 |
| USR-06 | All actions audited. | P0 |

### 14.6 Analytics, System Activity, Settings (SYS)

| ID | Requirement | Priority |
|----|-------------|----------|
| SYS-01 | Analytics page: registration trend, daily posts, engagement, daily likes, with date filters. | P1 |
| SYS-02 | System Activity: searchable audit log; health of database, Redis, queue depth, failed jobs, disk. | P1 |
| SYS-03 | Settings: refresh intervals, online timeout, moderation policy, ad limits, IP allowlist, password change, 2FA management. | P1 |

### 14.7 UI/UX (AUI)

| ID | Requirement |
|----|-------------|
| AUI-01 | Brand "Zocial Owner Console"; primary purple `#7C3AED`, white surfaces, light gray background; existing design tokens reused. |
| AUI-02 | Sidebar: Overview, User Management, Content Moderation, Advertisements, Analytics, System Activity, Settings. Top bar with owner menu and logout. |
| AUI-03 | Overview prioritizes live statistics. |
| AUI-04 | Responsive on desktop and mobile; data tables, status badges, charts. |

## 15. Admin Portal Non-Functional Requirements

| ID | Requirement | Target |
|----|-------------|--------|
| ANF-01 | Polling endpoint response time (p95) | ≤ 150 ms |
| ANF-02 | Series endpoint payload | ≤ 200 points per series |
| ANF-03 | Additional resident processes | 0 |
| ANF-04 | Metrics sampler runtime | ≤ 1 s per minute |
| ANF-05 | User-site bundle size change from admin code | 0 |
| ANF-06 | Regression | existing PHPUnit and Vitest suites pass unchanged in behaviour |

## 16. Admin Portal Database Changes (additive)

New tables: `owner_accounts`, `admin_audit_logs`, `admin_settings`,
`metric_snapshots`, `content_moderations`, `moderation_events`, `advertisements`,
`ad_daily_stats`. New columns: `posts.moderation_status`,
`comments.moderation_status` (both NOT NULL DEFAULT `'approved'` with CHECK),
`users.suspended_at`, `users.suspension_reason`. New indexes on `created_at` for
`users`, `posts`, `comments`, `likes`. Column-level design: 
`docs/admin-portal-plan.md` §B.2. No existing table, column, or row is dropped,
renamed, or rewritten.

## 17. Admin Portal Deployment

Separate nginx server block file `zocial-admin` for `admin.zocial.live`
(ports 80 and 443, own Let's Encrypt certificate, same docroot and FPM socket).
PostgreSQL and Redis remain loopback-only. Prerequisite: DNS A record
`admin.zocial.live → 159.65.3.71` (absent on 2026-12-25). Procedure and rollback:
`docs/admin-portal-plan.md` §B.10.

## 18. Admin Portal Phases

| Phase | Content | Tasks |
|-------|---------|-------|
| A1 | Inspection, assessment, plan | TASK-191 – 198 |
| A2 | Admin authentication and owner authorization | TASK-199 – 209 |
| A3 | Dashboard and live monitoring | TASK-210 – 220 |
| A4 | Moderation engine and Moderation Center | TASK-221 – 235 |
| A5 | Advertisement management backend | TASK-236 – 242 |
| A6 | Advertisement integration in the Zocial front end | TASK-243 – 246 |
| A7 | User management | TASK-247 – 251 |
| A8 | Analytics and audit logging | TASK-252 – 256 |
| A9 | Security testing | TASK-257 – 262 |
| A10 | Production deployment | TASK-263 – 270 |

## 19. Admin Portal Acceptance Criteria

### 19.1 Admin security

- [ ] Only the provisioned owner can log in to the portal.
- [ ] Registered Zocial users cannot access any admin route.
- [ ] Unauthenticated requests cannot access any administrative resource.
- [ ] No public admin registration exists.
- [ ] Administrative actions are logged.

### 19.2 Live dashboard

- [ ] Registered user count matches the database.
- [ ] Post count matches the database.
- [ ] Like count matches the database.
- [ ] Online user count uses the defined activity timeout.
- [ ] Dashboard refresh works without a page reload.
- [ ] All requested metrics have charts; online, registration, post, and like fluctuations are visible.
- [ ] Time-range filters work.
- [ ] Historical chart data survives an application restart.
- [ ] Chart values match database or aggregated metric data.
- [ ] Chart rendering causes no excessive CPU, RAM, or database load.
- [ ] Charts work on desktop and mobile.

### 19.3 Advertisements

- [ ] Banner upload works.
- [ ] Video upload works.
- [ ] Scheduling works.
- [ ] Expired advertisements are not displayed.
- [ ] Impressions and clicks are recorded.

### 19.4 Content moderation

- [ ] Safe posts are published.
- [ ] Flagged posts remain unpublished.
- [ ] Flagged posts cannot be accessed through public endpoints or media URLs.
- [ ] Owner approval publishes the content.
- [ ] Owner rejection keeps the content unpublished.
- [ ] Moderation history is recorded.

### 19.5 User management

- [ ] Suspended users cannot use the application.
- [ ] Reactivated users regain access.
- [ ] No user is permanently deleted by the portal.

### 19.6 Production

- [ ] `zocial.live` continues working.
- [ ] `admin.zocial.live` works over HTTPS.
- [ ] No unauthorized database changes.
- [ ] No critical errors in application logs.
- [ ] VPS resource consumption remains reasonable.
