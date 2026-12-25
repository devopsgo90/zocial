<?php

namespace App\Http\Middleware;

use App\Models\OwnerAccount;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ADM-08/ADM-12: owner session enforcement, runs after auth:owner on every
 * authenticated admin route:
 *
 *  - idle timeout       (config admin.idle_timeout, default 30 min)
 *  - absolute lifetime  (config admin.absolute_lifetime, default 12 h)
 *  - 2FA verification  (when the account has a secret, this session must
 *                       carry owner_2fa_verified_at set at login; fail
 *                       closed if the secret appeared mid-session)
 *
 * Violation = full logout + redirect to owner login. sessionValid() is the
 * single source of truth shared with the Gate (AppServiceProvider) so
 * Gate::allows('owner.access') can never drift from the HTTP enforcement.
 */
class EnsureOwner
{
    public function handle(Request $request, Closure $next)
    {
        $owner = Auth::guard('owner')->user();

        if (! $owner instanceof OwnerAccount) {
            return redirect()->route('admin.login');
        }

        if (! self::sessionValid($request, $owner)) {
            $this->destroy($request);

            return redirect()->route('admin.login')
                ->withErrors(['credentials' => 'Session expired. Please sign in again.']);
        }

        $request->session()->put('owner_last_activity', now());

        return $next($request);
    }

    /**
     * Is this session a fully authenticated, timeout-valid, 2FA-verified
     * owner session? Fail closed on missing markers (legacy/foreign).
     */
    public static function sessionValid(Request $request, OwnerAccount $owner): bool
    {
        $session = $request->session();

        $loginAt = self::marker($session->get('owner_login_at'));
        $lastActivity = self::marker($session->get('owner_last_activity'));

        if ($loginAt === null || $lastActivity === null) {
            return false; // fail closed: missing/unreadable markers
        }

        $now = now();

        if ($now->gt($loginAt->addSeconds((int) config('admin.absolute_lifetime', 43200)))) {
            return false;
        }

        if ($now->gt($lastActivity->addSeconds((int) config('admin.idle_timeout', 1800)))) {
            return false;
        }

        if ($owner->two_factor_secret !== null && $session->get('owner_2fa_verified_at') === null) {
            return false;
        }

        return true;
    }

    /**
     * Markers may arrive as DateTimeInterface (PHP serialization) or as
     * ISO-8601 strings (json session serialization). Unparseable = invalid.
     */
    private static function marker(mixed $value): ?\DateTimeInterface
    {
        if ($value instanceof \DateTimeInterface) {
            return $value;
        }

        if (is_string($value)) {
            try {
                return Carbon::parse($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function destroy(Request $request): void
    {
        Auth::guard('owner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
