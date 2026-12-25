<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ADM-08: the owner portal runs on a dedicated, hardened session cookie.
 *
 * Runs BEFORE the web group's StartSession so the altered config governs
 * how the session cookie is created: a distinct name (a leaked
 * zocial.live cookie can never be replayed against the admin host, and
 * vice versa) and SameSite=Strict (top-level cross-site POSTs arrive
 * without the owner session).
 */
class ConfigureOwnerSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getHost() === strtolower((string) config('admin.domain'))) {
            config([
                'session.cookie' => 'zocial_owner_session',
                'session.same_site' => 'strict',
            ]);
        }

        return $next($request);
    }
}
