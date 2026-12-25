<?php

namespace App\Http\Middleware;

use App\Models\OwnerAccount;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * TASK-208: password re-authentication gate for sensitive owner actions.
 *
 * Passes when the session carries a password confirmation inside
 * config('admin.password_reauth_window') (default 600 s = 10 minutes).
 * Otherwise the request must include a valid current_password field (the
 * sensitive forms carry one) — then the confirmation is recorded in the
 * session and the request proceeds. Missing/wrong password: generic error
 * back to the form, failure audit, and a per-owner lockout (5 / 10 min,
 * mirroring the 2FA challenge lock) so repeated guessing is throttled.
 *
 * Applied to: POST /2fa/recovery-codes/regenerate, POST /2fa/reset, and any
 * future allowlist-management route. Note: the IP allowlist itself is
 * env/config-based (config admin.ip_allowlist) with no in-app editing
 * surface yet — any allowlist edit route must use this middleware.
 */
class EnsureOwnerReauth
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 600;

    public function handle(Request $request, Closure $next): Response
    {
        $owner = Auth::guard('owner')->user();

        if (! $owner instanceof OwnerAccount) {
            return redirect()->route('admin.login');
        }

        if (self::hasFreshReauth($request)) {
            return $next($request);
        }

        $key = 'owner-reauth:'.$owner->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            AuditLogger::record('owner.password.reauth.locked', $owner, 'owner', null, [
                'retry_after_seconds' => RateLimiter::availableIn($key),
            ]);

            return back()->withErrors(['current_password' => 'Too many attempts. Try again later.']);
        }

        $password = $request->input('current_password');

        if (! is_string($password) || $password === '') {
            $this->hitFailure($owner, 'missing');

            return back()->withErrors(['current_password' => 'Please confirm your password to continue.']);
        }

        if (! Hash::check($password, $owner->password)) {
            $this->hitFailure($owner, 'incorrect');

            return back()->withErrors(['current_password' => 'Please confirm your password to continue.']);
        }

        $request->session()->put('owner_password_confirmed_at', now());
        RateLimiter::clear($key);

        AuditLogger::record('owner.password.reauth', $owner, 'owner', null, ['source' => 'request']);

        return $next($request);
    }

    /** Is the session confirmation still inside the reauth window? */
    public static function hasFreshReauth(Request $request): bool
    {
        $at = $request->session()->get('owner_password_confirmed_at');

        $moment = match (true) {
            $at instanceof \DateTimeInterface => $at,
            is_string($at) => self::parseMarker($at),
            default => null,
        };

        return $moment !== null
            && $moment->gt(now()->subSeconds((int) config('admin.password_reauth_window', 600)));
    }

    /** Markers may be DateTimeInterface or ISO strings; garbage = stale. */
    private static function parseMarker(string $value): ?\DateTimeInterface
    {
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function hitFailure(OwnerAccount $owner, string $reason): void
    {
        $key = 'owner-reauth:'.$owner->id;
        RateLimiter::hit($key, self::LOCK_SECONDS);

        AuditLogger::record('owner.password.reauth.failed', $owner, 'owner', null, ['reason' => $reason]);
    }
}
