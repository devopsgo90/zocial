# Zocial — Real-time Communication Strategy (ADR)

## Decision
Phase 9 implements real-time delivery with **Laravel Reverb** (self-hosted
WebSocket) on the same VPS, falling back to **short polling** where
simpler. No external SaaS (Pusher) to keep zero-dependency hosting.

## Why Reverb
- First-party Laravel package, uses existing Redis pub/sub.
- Single resident Node process (~80–150 MB RAM) — acceptable in budget.
- Same-origin via Nginx `/app/ws` upgrade on 443; no extra open port
  (Reverb binds 127.0.0.1:8080, proxied by Nginx).

## Fallback / hybrid policy
| Concern               | Mechanism                         |
|-----------------------|-----------------------------------|
| New messages          | Reverb (presence of conversation) |
| Notification counter  | Reverb; fallback 30s poll on /notifications/count |
| Online/offline status | Last-heartbeat via middleware (60s Redis TTL keys); no dedicated socket traffic |
| Feed updates          | Explicit: Inertia partial reload on focus/visibility — no push |

If Reverb becomes a memory liability, everything degrades to polling:
client code abstracts transport behind `useRealtime()` hook so swapping
channels→polling is one file.

## Channel structure
- `private-user.{userId}` — notifications, message previews, friend events.
- `private-conversation.{conversationId}` — typing indicators, new message.
- No global channels (limits fan-out cost).

## Events dispatched
MessageSent, MessageRead, NotificationCreated, FriendRequestReceived,
TypingStarted (throttled ≥3s). All implement `ShouldBroadcast` and are
queued; authorization closures check membership in `broadcast()`
(ConversationMember lookup), never trusting client claims.

## Resource guardrails
- Reverb systemd unit with MemoryMax=256M, Restart=always.
- Nginx: `proxy_read_timeout 3600s` only on /app/ws location.
- Max 1 socket per session token; server-side close on stale auth.
- Online-status keys: Redis `SETEX online:{userId} 60 1` written at most
  once per minute per user (middleware throttle).

## Phase placement
- Phase 9: notifications + messages via polling first (works), then flip
  to Reverb once unit is proven.
- Phase 11: load-check both paths; keep polling as permanent fallback.
