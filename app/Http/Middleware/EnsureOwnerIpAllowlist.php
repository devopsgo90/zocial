<?php

namespace App\Http\Middleware;

use Closure;
use App\Services\AdminRuntimeSettings;
use Illuminate\Http\Request;

/**
 * ADM-12: optional IP allowlist for the whole admin host (login pages
 * included — the portal is not reachable from unexpected networks at all).
 *
 * Disabled by default (empty config). Loopback is always implicitly
 * allowed (see config/admin.php comment) so local probes keep working.
 * On violation: 404 — indistinguishable from a non-existent route so the
 * portal's existence is not leaked.
 */
class EnsureOwnerIpAllowlist
{
    public function handle(Request $request, Closure $next)
    {
        $allowed = AdminRuntimeSettings::ipAllowlist();

        if ($allowed === []) {
            return $next($request);
        }

        $ip = $request->ip();

        $loopback = in_array($ip, ['127.0.0.1', '::1'], true);

        if (! $loopback && ! in_array($ip, $allowed, true)) {
            abort(404);
        }

        return $next($request);
    }
}
