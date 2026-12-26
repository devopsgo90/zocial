<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * TASK-273 (S1): "Recently viewed" as a per-user Redis ordered set.
 *
 * Deliberately no database table: the list is disposable personal history,
 * capped at RECENT_LIMIT members with a RECENT_TTL expiry, so it must never
 * grow a table or require cleanup jobs. A viewer re-reading the same post
 * only bumps its score (no duplicate rows) — the "own posts not repeated
 * per view" criterion is the set's natural key semantics.
 *
 * Every call swallows Redis errors: browsing the site must not break when
 * the cache layer is down (degrade to "no history recorded").
 */
class RecentViewService
{
    private const KEY_PREFIX = 'zocial:recent:';

    public const RECENT_LIMIT = 50;

    public const RECENT_TTL = 2_592_000; // 30 days, seconds

    public function record(?User $user, Post $post): void
    {
        if ($user === null) {
            return;
        }

        try {
            $key = $this->key($user);
            // phpredis argument order (key, score, member) — same as PresenceTracker.
            Redis::zadd($key, now()->timestamp, (string) $post->id);
            Redis::zremrangebyrank($key, 0, -(self::RECENT_LIMIT + 1));
            Redis::expire($key, self::RECENT_TTL);
        } catch (Throwable) {
            // Cache outage is not a page error.
        }
    }

    /**
     * Most-recent ids first. Returns [] when nothing is tracked.
     *
     * @return list<int>
     */
    public function recentIds(User $user, int $limit = 24): array
    {
        try {
            $ids = Redis::zrevrange($this->key($user), 0, $limit - 1);
        } catch (Throwable) {
            return [];
        }

        return array_values(array_map('intval', (array) $ids));
    }

    /**
     * Hydrate the tracked ids into visible posts, preserving most-recent
     * order. Posts the viewer can no longer see (hidden by moderation,
     * soft-deleted, privacy changed) simply drop out — and their ids are
     * pruned so the set converges on real content.
     *
     * @return list<Post>
     */
    public function visible(User $user, int $limit = 24): array
    {
        $ids = $this->recentIds($user, $limit);

        if ($ids === []) {
            return [];
        }

        $posts = Post::query()
            ->visibleTo($user)
            ->with(['user', 'media', 'group', 'sharedPost.user'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $ordered = [];
        $kept = [];

        foreach ($ids as $id) {
            $post = $posts->get($id);

            if ($post !== null) {
                $ordered[] = $post;
                $kept[] = $id;
            }
        }

        $pruned = array_values(array_diff($ids, $kept));

        if ($pruned !== []) {
            try {
                Redis::zrem($this->key($user), ...$pruned);
            } catch (Throwable) {
                // best effort
            }
        }

        return $ordered;
    }

    /** Timestamp per tracked id (score). phpredis returns member => score. */
    public function viewedAt(User $user): array
    {
        try {
            $pairs = Redis::zrevrange($this->key($user), 0, -1, ['withscores' => true]);
        } catch (Throwable) {
            return [];
        }

        $out = [];

        foreach ((array) $pairs as $member => $score) {
            $out[(int) $member] = (int) $score;
        }

        return $out;
    }

    public function forget(User $user, Post $post): void
    {
        try {
            Redis::zrem($this->key($user), $post->id);
        } catch (Throwable) {
            // no-op
        }
    }

    private function key(User $user): string
    {
        return self::KEY_PREFIX.$user->id;
    }
}
