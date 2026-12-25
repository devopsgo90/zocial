<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ADM-06 host boundary: admin routes answer only on the admin hostname,
 * and the admin hostname serves nothing else. A social session on
 * zocial.live is irrelevant here — on the production host split nginx
 * already isolates TLS+SNI; this middleware is the application-layer
 * guarantee that holds even behind a misrouted proxy or `php -S`.
 */
class EnforceHostBoundary
{
    public function handle(Request $request, Closure $next): Response
    {
        $isAdminHost = $request->getHost() === strtolower((string) config('admin.domain'));
        $name = $request->route()?->getName();
        $isAdminRoute = is_string($name) && str_starts_with($name, 'admin.');

        if ($isAdminHost !== $isAdminRoute) {
            abort(404);
        }

        return $next($request);
    }
}
