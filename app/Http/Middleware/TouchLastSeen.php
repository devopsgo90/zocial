<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * TASK-124: presence without socket traffic — bump last_seen_at at most
 * once per minute per user (Redis-backed cache lock per ADR resource
 * guardrails).
 */
class TouchLastSeen
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $ok = Cache::add('last-seen-throttle:'.$user->id, true, 60);
            if ($ok) {
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();
            }
        }

        return $next($request);
    }
}
