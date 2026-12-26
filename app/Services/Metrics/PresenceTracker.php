<?php

namespace App\Services\Metrics;

use Illuminate\Support\Facades\Redis;
use App\Services\AdminRuntimeSettings;
use Throwable;

/**
 * TASK-210: live presence in Redis.
 *
 * A ZSET keyed by user id means one member per human no matter how many
 * tabs are open, and the score is the last heartbeat timestamp. Online is a
 * ZCOUNT over the configured timeout, so stale members cost nothing to
 * ignore and are pruned by the sampler.
 *
 * Fail-open: a Redis outage must never take down the site. Presence is
 * observability data, not authorization.
 */
final class PresenceTracker
{
    public function touch(int|string $userId): void
    {
        Redis::zadd($this->key(), now()->timestamp, (string) $userId);
    }

    public function online(): int
    {
        $timeout = AdminRuntimeSettings::onlineTimeout();
        $now = now()->timestamp;

        return (int) Redis::zcount($this->key(), $now - $timeout, $now);
    }

    /**
     * Drop members that have not heartbeat for $maxAge seconds.
     *
     * @return number of members removed
     */
    public function prune(int $maxAge = 3600): int
    {
        return (int) Redis::zremrangebyscore($this->key(), '-inf', now()->timestamp - max(1, $maxAge));
    }

    public function key(): string
    {
        return (string) config('admin.presence_key', 'zocial:presence');
    }
}