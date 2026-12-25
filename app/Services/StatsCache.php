<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * TASK-155: profile hot-data cache (5 min TTL) + explicit invalidation.
 * Kept as a tiny service so every write path (posts, follows, friendships)
 * flushes the same key without importing controllers into each other.
 */
class StatsCache
{
    /** @return array{posts_count: int, friends_count: int, followers_count: int} */
    public static function forUser(User $user): array
    {
        return Cache::remember("zocial:profile:stats:{$user->id}", 300, fn () => [
            'posts_count' => $user->posts()->count(),
            'friends_count' => count($user->friendIds()),
            'followers_count' => $user->followers()->count(),
        ]);
    }

    public static function forget(User|int $user): void
    {
        $id = $user instanceof User ? $user->id : $user;
        Cache::forget("zocial:profile:stats:{$id}");
    }
}
