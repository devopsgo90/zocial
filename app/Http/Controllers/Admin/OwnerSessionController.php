<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OwnerAccount;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * ADM-04/ADM-07/ADM-11: owner login with mandatory TOTP/recovery verification
 * (the challenge/enroll step lives in TwoFactorController), and logout.
 *
 * The owner is NOT authenticated until the second factor is verified: during
 * that step the session carries only a pending owner id, so a stolen password
 * is still not enough to reach any admin route.
 */
class OwnerSessionController extends Controller
{
    public function show()
    {
        return Inertia::render('Admin/Login', [
            'title' => 'Sign in',
            // Task-207: the React login page renders these as form props
            // (regular form POST → back() → GET /login).
            'errors' => session('errors')?->toArray(),
            'old' => session('_old_input'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureNotThrottled($request);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = mb_strtolower($credentials['email']);
        $lockKey = 'owner-password:'.$email;

        // Per-account password lock (10 failures / 15 min), checked BEFORE
        // attempting so a correct password cannot slip through while locked.
        if (RateLimiter::tooManyAttempts($lockKey, 10)) {
            AuditLogger::record('owner.login.locked', null, 'owner', null, ['retry_after_seconds' => RateLimiter::availableIn($lockKey)]);

            return back()->withInput(['email' => $credentials['email']])
                ->withErrors(['credentials' => 'Too many failed attempts. Try again later.']);
        }

        $owner = OwnerAccount::query()->where('email', $email)->first();

        $verified = false;

        try {
            $verified = $owner !== null && Hash::check($credentials['password'], $owner->password);
        } catch (\Throwable $e) {
            report($e);
            AuditLogger::record('owner.login.failed', null, 'owner', null, ['reason' => 'exception']);

            return back()->withInput(['email' => $credentials['email']])
                ->withErrors(['credentials' => 'These credentials do not match our records.']);
        }

        if (! $verified) {
            RateLimiter::hit($lockKey, 900);
            AuditLogger::record('owner.login.failed', null, 'owner', null, ['email' => $email]);

            return back()->withInput(['email' => $credentials['email']])
                ->withErrors(['credentials' => 'These credentials do not match our records.']);
        }

        RateLimiter::clear($lockKey);

        if ($owner->two_factor_secret !== null) {
            // Password verified; second factor still pending. Stay unauthenticated.
            $request->session()->regenerate();
            $request->session()->put('owner_2fa_pending_id', $owner->id);

            AuditLogger::record('owner.password_verified_pending_2fa', $owner, 'owner', null, [
                'next' => $owner->two_factor_confirmed_at ? 'challenge' : 'enroll',
            ]);

            return redirect()->route($owner->two_factor_confirmed_at ? 'admin.2fa.challenge' : 'admin.2fa.enroll');
        }

        Auth::guard('owner')->login($owner, false);
        $request->session()->regenerate();

        // Session markers consumed by EnsureOwner (ADM-08): absolute start,
        // last activity (refreshed per request), and the 2FA flag (null when
        // the account has no secret — middleware skips that check then).
        $request->session()->put([
            'owner_login_at' => now(),
            'owner_last_activity' => now(),
            'owner_2fa_verified_at' => null,
        ]);

        $owner->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        AuditLogger::record('owner.login', $owner, 'owner', null, ['method' => 'password']);

        return redirect()->intended('/dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $owner = Auth::guard('owner')->user();

        if ($owner) {
            AuditLogger::record('owner.logout', $owner);
        }

        Auth::guard('owner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function ensureNotThrottled(Request $request): void
    {
        $key = 'admin-login-'.mb_strtolower((string) $request->input('email')).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts('admin-login:'.$key, 5)) {
            throw ValidationException::withMessages([
                'credentials' => 'Too many login attempts. Try again in '.RateLimiter::availableIn('admin-login:'.$key).' seconds.',
            ]);
        }
    }
}
