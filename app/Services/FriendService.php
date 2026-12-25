<?php

namespace App\Services;

use App\Models\Friendship;
use App\Models\User;
use App\Notifications\FriendRequestAccepted;
use App\Notifications\FriendRequestReceived;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Full friendship lifecycle: send → accept/reject/cancel → unfriend,
 * plus mutual-friends math and suggestion ranking (TASK-103..113).
 *
 * A Friendship row is unique per (sender_id, receiver_id); rejected rows
 * are reused (reset to pending) on re-request to honour that constraint.
 */
class FriendService
{
    /* ------------------------------------------------------------------
     |  Queries
     |------------------------------------------------------------------ */

    public function areFriends(User $a, User $b): bool
    {
        return $a->isFriendsWith($b);
    }

    /** Pending request between the two users in either direction. */
    public function pendingBetween(User $a, User $b): ?Friendship
    {
        return Friendship::pendingBetween($a, $b);
    }

    /**
     * Friend ids of $user (both directions, accepted only).
     *
     * @return array<int, int>
     */
    public function friendIdsOf(User $user): array
    {
        return $user->friendIds();
    }

    /** @return array<int, int> mutual friend ids of $a and $b */
    public function mutualFriendIds(User $a, User $b): array
    {
        return array_values(array_intersect($this->friendIdsOf($a), $this->friendIdsOf($b)));
    }

    /**
     * Batch mutual-friend counts for a list of users.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int> userId => mutual count
     */
    public function mutualCounts(User $me, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $mine = array_flip($this->friendIdsOf($me));
        $counts = array_fill_keys(array_map('intval', $userIds), 0);

        $rows = Friendship::query()
            ->where('status', Friendship::STATUS_ACCEPTED)
            ->where(fn ($q) => $q->whereIn('sender_id', $userIds)->orWhereIn('receiver_id', $userIds))
            ->get(['sender_id', 'receiver_id']);

        foreach ($rows as $r) {
            // (target <-> x) accepted and x is also my friend => x is mutual.
            if (isset($mine[$r->sender_id]) && isset($counts[$r->receiver_id])) {
                $counts[$r->receiver_id]++;
            }
            if (isset($mine[$r->receiver_id]) && isset($counts[$r->sender_id])) {
                $counts[$r->sender_id]++;
            }
        }

        return $counts;
    }

    /**
     * Relationship status of each target user from $me's point of view.
     * Batch-loaded: friends, pending both ways, blocks, following.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{friend: bool, pending_sent: bool, pending_received: bool, is_following: bool, friendship_id: int|null}>
     */
    public function statusMap(User $me, array $userIds): array
    {
        $map = [];
        foreach ($userIds as $id) {
            $map[$id] = [
                'friend' => false,
                'pending_sent' => false,
                'pending_received' => false,
                'is_following' => false,
                'friendship_id' => null,
            ];
        }
        if ($userIds === []) {
            return $map;
        }

        $rows = Friendship::query()
            ->where(fn ($q) => $q->where('sender_id', $me->id)->orWhere('receiver_id', $me->id))
            ->where(fn ($q) => $q->whereIn('sender_id', $userIds)->orWhereIn('receiver_id', $userIds))
            ->get();

        foreach ($rows as $f) {
            $other = $f->sender_id === $me->id ? $f->receiver_id : $f->sender_id;
            if (! isset($map[$other])) {
                continue;
            }
            if ($f->status === Friendship::STATUS_ACCEPTED) {
                $map[$other]['friend'] = true;
            } elseif ($f->status === Friendship::STATUS_PENDING) {
                if ($f->sender_id === $me->id) {
                    $map[$other]['pending_sent'] = true;
                } else {
                    $map[$other]['pending_received'] = true;
                }
            }
            $map[$other]['friendship_id'] = $f->id;
        }

        $following = DB::table('followers')
            ->where('follower_id', $me->id)
            ->whereIn('following_id', $userIds)
            ->pluck('following_id')
            ->all();
        foreach ($following as $id) {
            $map[$id]['is_following'] = true;
        }

        return $map;
    }

    /* ------------------------------------------------------------------
     |  Lifecycle
     |------------------------------------------------------------------ */

    /**
     * Send (or re-send) a friend request.
     *
     * @return array{status: string, friendship?: Friendship}
     *                                                        status: created | already_friends | already_sent | pending_from_them | invalid
     */
    public function send(User $from, User $to): array
    {
        if ($from->id === $to->id || ! $to->is_active) {
            return ['status' => 'invalid'];
        }
        if ($this->blockedEitherWay($from, $to)) {
            return ['status' => 'invalid'];
        }
        if ($from->isFriendsWith($to)) {
            return ['status' => 'already_friends'];
        }

        $existing = Friendship::pendingBetween($from, $to);
        if ($existing) {
            return $existing->sender_id === $from->id
                ? ['status' => 'already_sent', 'friendship' => $existing]
                : ['status' => 'pending_from_them', 'friendship' => $existing];
        }

        // Reuse a rejected row from a previous cycle (unique sender+receiver).
        $rejected = Friendship::query()
            ->where('sender_id', $from->id)->where('receiver_id', $to->id)
            ->where('status', Friendship::STATUS_REJECTED)
            ->first();

        $friendship = $rejected
            ? tap($rejected)->update(['status' => Friendship::STATUS_PENDING])
            : Friendship::create([
                'sender_id' => $from->id,
                'receiver_id' => $to->id,
                'status' => Friendship::STATUS_PENDING,
            ]);

        Notifier::to($to, new FriendRequestReceived($from, $friendship));

        return ['status' => 'created', 'friendship' => $friendship];
    }

    /** Accept a received request; creates the friendship + mutual follows. */
    public function accept(User $me, Friendship $friendship): void
    {
        $sender = $friendship->sender;

        $friendship->forceFill([
            'status' => Friendship::STATUS_ACCEPTED,
            'accepted_at' => now(),
        ])->save();

        $this->mutualFollow($sender, $me);

        // The pending-request notification on the sender is now stale.
        $sender->notifications()
            ->where('type', FriendRequestReceived::class)
            ->where('data->subject_id', (string) $friendship->id)
            ->delete();

        Notifier::to($sender, new FriendRequestAccepted($me, $friendship));

        // TASK-144/155: graph changed — suggestions + friend lists + profile stats are stale.
        $this->flushGraph($me, $sender);
    }

    /** Receiver rejects: status → rejected, notification cleared. */
    public function reject(User $me, Friendship $friendship): void
    {
        $friendship->forceFill(['status' => Friendship::STATUS_REJECTED])->save();

        $friendship->sender->notifications()
            ->where('type', FriendRequestReceived::class)
            ->where('data->subject_id', (string) $friendship->id)
            ->delete();
    }

    /** Sender cancels a pending request: row deleted, receiver notified-cleared. */
    public function cancel(User $me, Friendship $friendship): void
    {
        $friendship->receiver->notifications()
            ->where('type', FriendRequestReceived::class)
            ->where('data->subject_id', (string) $friendship->id)
            ->delete();

        $friendship->delete();
    }

    /** Unfriend in either direction. */
    public function remove(User $a, User $b): void
    {
        Friendship::remove($a, $b);

        $this->flushGraph($a, $b);
    }

    /** TASK-155: drop every cached per-user graph slice for the given users. */
    private function flushGraph(User ...$users): void
    {
        foreach ($users as $u) {
            Cache::forget("zocial:suggest:{$u->id}");
            Cache::forget("zocial:friends:{$u->id}");
            Cache::forget("zocial:profile:stats:{$u->id}");
            Cache::forget("zocial:badge:msg:{$u->id}");
            Cache::forget("zocial:badge:notif:{$u->id}");
        }
    }

    /* ------------------------------------------------------------------
     |  Suggestions (TASK-112)
     |------------------------------------------------------------------ */

    /**
     * People you may know (TASK-112 → TASK-144), ranked by combined
     * mutual-friends / mutual-groups / location signals. Cached per user
     * under zocial:suggest:{userId} (1800 s, dropped on friendship or group
     * membership changes). Excludes: self, existing/rejected friendships,
     * blocks (either way), deactivated users. Pads with recent active users
     * so the widget is never blank on fresh accounts.
     *
     * @return array<int, array{user: User, mutual: int, mutual_groups: int, same_location: bool}>
     */
    public function suggestions(User $me, int $limit = 5, array $dismissedIds = []): array
    {
        $rows = Cache::remember("zocial:suggest:{$me->id}", 1800,
            fn () => $this->computeSuggestions($me, max($limit * 4, 20)));

        $dismissed = array_map('intval', $dismissedIds);
        $rows = array_values(array_filter($rows, fn (array $r) => ! in_array($r['user']->id, $dismissed, true)));

        if (count($rows) < $limit) {
            $extra = array_filter(
                $this->computeSuggestions($me, $limit, forcePad: true),
                fn (array $r) => ! in_array($r['user']->id, $dismissed, true),
            );
            $rows = array_values(array_merge($rows, $extra));
        }

        return array_slice($rows, 0, $limit);
    }

    /** @return array<int, array{user: User, mutual: int, mutual_groups: int, same_location: bool, score: int}> */
    private function computeSuggestions(User $me, int $fetch, bool $forcePad = false): array
    {
        $excludeIds = array_values(array_unique(array_merge($this->excludedIds($me), [$me->id])));

        $mutual = [];
        $friendsOfMe = $this->friendIdsOf($me);
        if ($friendsOfMe !== []) {
            // friends-of-friends ranked by shared friend count
            $rows = Friendship::query()
                ->where('status', Friendship::STATUS_ACCEPTED)
                ->whereIn('sender_id', $friendsOfMe)
                ->whereNotIn('receiver_id', $excludeIds)
                ->select('receiver_id as uid', DB::raw('count(*) as mutual'))
                ->groupBy('receiver_id')
                ->get();

            // also reverse direction (friend was receiver)
            $rowsRev = Friendship::query()
                ->where('status', Friendship::STATUS_ACCEPTED)
                ->whereIn('receiver_id', $friendsOfMe)
                ->whereNotIn('sender_id', $excludeIds)
                ->select('sender_id as uid', DB::raw('count(*) as mutual'))
                ->groupBy('sender_id')
                ->get();

            // plain all()-merge: Eloquent Collection::merge() rebuilds by model
            // key, which our aggregated rows (uid/mutual only) do not have.
            foreach (array_merge($rows->all(), $rowsRev->all()) as $r) {
                $mutual[(int) $r->uid] = ($mutual[(int) $r->uid] ?? 0) + (int) $r->mutual;
            }
        }

        // TASK-144: shared-group signal
        $sharedGroups = [];
        $myGroupIds = $me->groups()->pluck('groups.id')->all();
        if ($myGroupIds !== []) {
            $grows = DB::table('group_members')
                ->whereIn('group_id', $myGroupIds)
                ->where('status', 'approved')
                ->whereNotIn('user_id', $excludeIds)
                ->groupBy('user_id')
                ->select('user_id', DB::raw('count(*) as g'))
                ->get();
            foreach ($grows as $r) {
                $sharedGroups[(int) $r->user_id] = (int) $r->g;
            }
        }

        $uids = array_keys($mutual + $sharedGroups);
        $candidates = [];
        if ($uids !== []) {
            $users = User::query()->whereIn('id', $uids)->where('is_active', true)->get();
            foreach ($users as $u) {
                $m = $mutual[$u->id] ?? 0;
                $g = $sharedGroups[$u->id] ?? 0;
                $sameLoc = $me->location !== null && $u->location !== null
                    && mb_strtolower($me->location) === mb_strtolower($u->location);
                $candidates[] = [
                    'user' => $u,
                    'mutual' => $m,
                    'mutual_groups' => $g,
                    'same_location' => $sameLoc,
                    'score' => $m * 3 + $g * 2 + ($sameLoc ? 1 : 0),
                ];
            }
            usort($candidates, fn (array $a, array $b) => [$b['score'], $b['mutual']] <=> [$a['score'], $a['mutual']] ?: strcmp($a['user']->name, $b['user']->name));
        }

        // TASK-144: location-only candidates (no graph overlap, same city)
        if ($me->location !== null && count($candidates) < $fetch) {
            $seen = array_map(fn (array $c) => $c['user']->id, $candidates);
            $near = User::query()
                ->where('is_active', true)
                ->whereNotIn('id', array_values(array_unique(array_merge($excludeIds, $seen))))
                ->whereRaw('lower(location) = ?', [mb_strtolower($me->location)])
                ->limit($fetch - count($candidates))
                ->get();
            foreach ($near as $u) {
                $candidates[] = ['user' => $u, 'mutual' => 0, 'mutual_groups' => 0, 'same_location' => true, 'score' => 1];
            }
        }

        if ($forcePad || count($candidates) < $fetch) {
            $padExclude = array_merge($excludeIds, array_map(fn (User $u) => $u->id, array_column($candidates, 'user')));
            $pad = User::query()
                ->where('is_active', true)
                ->whereNotIn('id', array_values(array_unique($padExclude)))
                ->latest('created_at')
                ->limit($fetch - count($candidates))
                ->get();
            foreach ($pad as $u) {
                $candidates[] = ['user' => $u, 'mutual' => 0, 'mutual_groups' => 0, 'same_location' => false, 'score' => -1];
            }
        }

        return array_slice($candidates, 0, $fetch);
    }

    /**
     * Ids that must never appear in friend UX: accepted/rejected/pending
     * partners and blocks in both directions.
     *
     * @return array<int, int>
     */
    public function excludedIds(User $me): array
    {
        $partners = Friendship::query()
            ->where(fn ($q) => $q->where('sender_id', $me->id)->orWhere('receiver_id', $me->id))
            ->get(['sender_id', 'receiver_id'])
            ->map(fn (Friendship $f) => $f->sender_id === $me->id ? $f->receiver_id : $f->sender_id)
            ->all();

        $blocking = DB::table('blocked_users')->where('blocker_id', $me->id)->pluck('blocked_id')->all();
        $blockedMe = DB::table('blocked_users')->where('blocked_id', $me->id)->pluck('blocker_id')->all();

        return array_values(array_unique(array_merge(
            array_map('intval', $partners),
            array_map('intval', $blocking),
            array_map('intval', $blockedMe),
        )));
    }

    public function blockedEitherWay(User $a, User $b): bool
    {
        return DB::table('blocked_users')
            ->where(fn ($q) => $q
                ->where(['blocker_id' => $a->id, 'blocked_id' => $b->id])
                ->orWhere(['blocker_id' => $b->id, 'blocked_id' => $a->id]))
            ->exists();
    }

    /* ------------------------------------------------------------------
     |  Follow sync helpers (used on accept; TASK-105)
     |------------------------------------------------------------------ */

    /** Following records in both directions (idempotent). */
    public function mutualFollow(User $a, User $b): void
    {
        $now = now();
        $pairs = [
            ['follower_id' => $a->id, 'following_id' => $b->id],
            ['follower_id' => $b->id, 'following_id' => $a->id],
        ];
        foreach ($pairs as $p) {
            DB::table('followers')->updateOrInsert($p, ['created_at' => $now, 'updated_at' => $now]);
        }
    }
}
