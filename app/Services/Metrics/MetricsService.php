<?php

namespace App\Services\Metrics;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-213: current totals and period counts for the overview page.
 *
 * Definitions (kept explicit because they differ):
 *  - Total registered users: non-trashed users.
 *  - Active 24h: last_seen_at within the last 24h (heartbeat column, not presence).
 *  - Online: distinct users in the Redis presence ZSET within the timeout.
 *  - Pending/rejected: moderation_status counts once TASK-221 adds the column;
 *    before that they report 0 rather than guessing from the reports table.
 *
 * The payload is cached 8s (admin.poll.online is 10s) so five open tabs
 * share one set of aggregates.
 */
final class MetricsService
{
    public function __construct(private readonly PresenceTracker $presence)
    {
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function summary(): array
    {
        return Cache::remember('admin:metrics:summary', 8, fn (): array => $this->buildSummary());
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function buildSummary(): array
    {
        // Carbon mutators mutate in place: copy once and derive every
        // boundary from its own copy, otherwise later ranges shift.
        $now = now();
        $startOfDay = $now->copy()->startOfDay();
        $startOfWeek = $now->copy()->startOfWeek();
        $startOfMonth = $now->copy()->startOfMonth();
        $last24h = $now->copy()->subHours(24);

        return [
            'users' => [
                'total' => User::count(),
                'new_today' => User::where('created_at', '>=', $startOfDay)->count(),
                'new_week' => User::where('created_at', '>=', $startOfWeek)->count(),
                'new_month' => User::where('created_at', '>=', $startOfMonth)->count(),
                'active_24h' => User::where('last_seen_at', '>=', $last24h)->count(),
                'online' => $this->presence->online(),
            ],
            'posts' => [
                'total' => Post::count(),
                'today' => Post::where('created_at', '>=', $startOfDay)->count(),
                'pending' => $this->moderationCount('pending'),
                'rejected' => $this->moderationCount('rejected'),
            ],
            'comments' => [
                'total' => Comment::count(),
                'today' => Comment::where('created_at', '>=', $startOfDay)->count(),
            ],
            'likes' => [
                'total' => Like::count(),
            ],
            'shares' => [
                'total' => Share::count(),
            ],
        ];
    }

    private function moderationCount(string $status): int
    {
        // TASK-221 adds moderation_status; until then there is no pending or
        // rejected content, and 0 is the honest answer.
        if (! Schema::hasColumn('posts', 'moderation_status')) {
            return 0;
        }

        return Post::where('moderation_status', $status)->count();
    }
}