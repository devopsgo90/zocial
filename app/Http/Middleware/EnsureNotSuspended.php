<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * TASK-248 — fixes finding F4: a user suspended by the owner while logged in
 * keeps a valid web session until it expires. This middleware (appended to
 * the web group) ends that session on the user's NEXT request: the
 * suspension takes effect immediately, the session store is flushed, and the
 * visitor lands on the login page with the reason.
 *
 * It only inspects the `web` guard; owner/admin requests carry no web user
 * (guards are fully separate) so the admin host is untouched.
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isSuspended()) {
            $reason = $user->suspension_reason ?: 'no reason recorded';

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('auth.login')
                ->with('error', 'Your account has been suspended: '.$reason);
        }

        return $next($request);
    }
}
