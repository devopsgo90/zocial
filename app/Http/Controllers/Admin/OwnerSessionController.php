<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * ADM-04/ADM-07/ADM-11: owner login, TOTP staging (real challenge lands in
 * TASK-204), and logout. Fail-closed: on any exception the owner stays
 * unauthenticated and the attempt is audited.
 */
class OwnerSessionController extends Controller
{
    public function show()
    {
        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureNotThrottled($request);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('owner');

        // Per-account password lock (10 failures / 15 min), checked BEFORE
        // attempting so a correct password cannot slip through while locked.
        $lockKey = 'owner-password:'.mb_strtolower($credentials['email']);
        if (RateLimiter::tooManyAttempts($lockKey, 10)) {
            AuditLogger::record('owner.login.locked', null, 'owner', null, ['retry_after_seconds' => RateLimiter::availableIn($lockKey)]);

            return back()->withInput(['email' => $credentials['email']])
                ->withErrors(['credentials' => 'Too many failed attempts. Try again later.']);
        }

        try {
            $authenticated = $guard->attempt([
                'email' => mb_strtolower($credentials['email']),
                'password' => $credentials['password'],
            ], false);
        } catch (\Throwable $e) {
            report($e);
            AuditLogger::record('owner.login.failed', null, 'owner', null, ['reason' => 'exception']);

            return back()->withInput(['email' => $credentials['email']])
                ->withErrors(['credentials' => 'These credentials do not match our records.']);
        }

        if (! $authenticated) {
            RateLimiter::hit($lockKey, 900);
            AuditLogger::record('owner.login.failed', null, 'owner', null, ['email' => $credentials['email']]);

            return back()->withInput(['email' => $credentials['email']])
                ->withErrors(['credentials' => 'These credentials do not match our records.']);
        }

        RateLimiter::clear('owner-password:'.mb_strtolower($credentials['email']));

        $owner = $guard->user();
        $request->session()->regenerate();

        $owner->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        AuditLogger::record('owner.login', $owner);

        if (! $owner->hasTwoFactor()) {
            // TASK-204: forced enrollment page. Until then, log in fully —
            // the EnsureTwoFactor middleware (TASK-205) will gate routes once
            // a secret exists, and provisioning is a one-time shell action.
            return redirect()->intended('/dashboard');
        }

        // TASK-204: TOTP/recovery challenge.
        return redirect()->route('admin.2fa.challenge');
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
