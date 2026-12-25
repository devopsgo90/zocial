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
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/**
 * TASK-208: owner password change (current password required) and the
 * standalone confirmation endpoint that opens the 10-minute reauth window
 * consumed by EnsureOwnerReauth on sensitive routes.
 *
 * The current password is verified with Hash::check against the owner
 * directly (the 'current_password' rule targets the default web guard and
 * would be wrong for the owner guard). Password fields are never echoed
 * back: old input is stripped before rendering.
 */
class OwnerPasswordController extends Controller
{
    private const MAX_CHANGE_ATTEMPTS = 10;

    private const CHANGE_LOCK_SECONDS = 900;

    public function showReauth(Request $request)
    {
        return Inertia::render('Admin/Settings/Reauth', [
            'title' => 'Confirm password',
            'errors' => session('errors')?->toArray(),
        ]);
    }

    public function confirmReauth(Request $request): RedirectResponse
    {
        $owner = Auth::guard('owner')->user();

        if (! $owner instanceof OwnerAccount) {
            return redirect()->route('admin.login');
        }

        if ($locked = $this->ensureNotLocked($owner, 'owner-reauth:'.$owner->id, 5)) {
            return $locked;
        }

        $request->validate(['current_password' => ['required', 'string']]);

        if (! Hash::check((string) $request->input('current_password'), $owner->password)) {
            $this->hitFailure($owner, 'owner-reauth:'.$owner->id, 'incorrect');

            return back()->withErrors(['current_password' => 'That password is not correct.']);
        }

        $request->session()->put('owner_password_confirmed_at', now());
        RateLimiter::clear('owner-reauth:'.$owner->id);

        AuditLogger::record('owner.password.reauth', $owner, 'owner', null, ['source' => 'page']);

        return redirect()->intended('/dashboard')->with('success', 'Password confirmed. You have 10 minutes to make sensitive changes.');
    }

    public function showChangePassword(Request $request)
    {
        return Inertia::render('Admin/Settings/Password', [
            'title' => 'Password',
            'errors' => session('errors')?->toArray(),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $owner = Auth::guard('owner')->user();

        if (! $owner instanceof OwnerAccount) {
            return redirect()->route('admin.login');
        }

        $key = 'owner-password-change:'.$owner->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_CHANGE_ATTEMPTS)) {
            AuditLogger::record('owner.password.changed.locked', $owner, 'owner', null, [
                'retry_after_seconds' => RateLimiter::availableIn($key),
            ]);

            return back()->withErrors(['current_password' => 'Too many attempts. Try again later.']);
        }

        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check((string) $request->input('current_password'), $owner->password)) {
            RateLimiter::hit($key, self::CHANGE_LOCK_SECONDS);
            AuditLogger::record('owner.password.changed.failed', $owner, 'owner', null, [
                'reason' => 'incorrect_current_password',
            ]);

            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }

        $owner->forceFill(['password' => (string) $request->input('password')])->save(); // 'hashed' cast

        // Fresh session id (fixation) — the guard's session key survives
        // regenerate(), so the owner stays authenticated with the new hash.
        $request->session()->regenerate();
        $request->session()->put('owner_password_confirmed_at', now());
        RateLimiter::clear($key);

        AuditLogger::record('owner.password.changed', $owner, 'owner', null);

        return redirect()->route('admin.settings.password')
            ->with('success', 'Password updated. Use the new password next time you sign in.');
    }

    private function ensureNotLocked(OwnerAccount $owner, string $key, int $max): ?RedirectResponse
    {
        if (! RateLimiter::tooManyAttempts($key, $max)) {
            return null;
        }

        AuditLogger::record('owner.password.reauth.locked', $owner, 'owner', null, [
            'retry_after_seconds' => RateLimiter::availableIn($key),
        ]);

        return back()->withErrors(['current_password' => 'Too many attempts. Try again later.']);
    }

    private function hitFailure(OwnerAccount $owner, string $key, string $reason): void
    {
        RateLimiter::hit($key, 600);

        AuditLogger::record('owner.password.reauth.failed', $owner, 'owner', null, ['reason' => $reason]);
    }
}
