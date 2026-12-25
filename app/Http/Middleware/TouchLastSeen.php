<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Metrics\PresenceTracker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * TASK-124/210: presence without socket traffic.
 *
 * - ZADD zocial:presence <now> <userId> on every authenticated request
 *   (multi-tab users stay a single ZSET member; no extra database write).
 * - last_seen_at is still bumped at most once per minute, as before.
 *
 * Presence writes are best-effort: if Redis is unavailable the request
 * proceeds and the metric simply goes stale for that request.
 */
class TouchLastSeen
{
    public function __construct(private readonly PresenceTracker $presence)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            try {
                $this->presence->touch($user->getKey());
            } catch (Throwable $e) {
                report($e);
            }

            $ok = Cache::add('last-seen-throttle:'.$user->id, true, 60);
            if ($ok) {
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();
            }
        }

        return $next($request);
    }
}