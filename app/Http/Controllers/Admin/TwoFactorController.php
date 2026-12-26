<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureOwnerReauth;
use App\Models\OwnerAccount;
use App\Services\AuditLogger;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * ADM-04: forced TOTP enrollment (first login with a secret, unconfirmed)
 * and the login challenge (TOTP or single-use recovery code).
 *
 * Access rules:
 *  - challenge/enroll require a pending owner id in the session (set by
 *    OwnerSessionController after a correct password). No pending id -> login.
 *  - recovery-codes display requires a fully authenticated owner session.
 *  - regeneration requires a fresh TOTP code re-entry (session alone is not
 *    enough to rotate recovery codes).
 */
class TwoFactorController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 600;

    public function showChallenge(Request $request): View|RedirectResponse
    {
        $owner = $this->pendingOwner($request);

        if (! $owner) {
            return redirect()->route('admin.login');
        }

        return view('admin.2fa.challenge', ['email' => $owner->email]);
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $owner = $this->pendingOwner($request);

        if (! $owner) {
            return redirect()->route('admin.login');
        }

        if ($locked = $this->lockResponse($owner, 'admin.2fa.challenge')) {
            return $locked;
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $service = app(TwoFactorService::class);
        $method = null;

        if ($owner->two_factor_secret !== null && $service->verifyCode($owner->two_factor_secret, $data['code'])) {
            $method = 'totp';
        } elseif ($owner->two_factor_secret !== null && $service->verifyRecoveryCode($owner, $data['code'])) {
            $method = 'recovery';
        }

        if ($method === null) {
            $this->hitAttempt($owner);
            AuditLogger::record('owner.login.failed', $owner, 'owner', null, ['reason' => 'two_factor', 'method' => 'unknown']);

            return redirect()->route('admin.2fa.challenge')->withErrors(['code' => 'That code is not valid.']);
        }

        RateLimiter::clear($this->attemptKey($owner));
        $this->completeLogin($request, $owner, $method);

        // Fresh authentication via 2FA: go to the dashboard rather than a
        // stale pre-2FA "intended" URL left in the session.
        return redirect()->to('/dashboard');
    }

    public function showEnrollment(Request $request): View|RedirectResponse
    {
        $owner = $this->pendingOwner($request);

        if (! $owner) {
            return redirect()->route('admin.login');
        }

        if ($owner->two_factor_secret === null) {
            // Secret revoked (e.g. reset-2fa) mid-session: start over.
            return redirect()->route('admin.login');
        }

        if ($owner->two_factor_confirmed_at !== null) {
            // Pending session but account already confirmed (e.g. re-post to
            // enroll): resumes the login — audit it like any other success.
            AuditLogger::record('owner.login', $owner, 'owner', null, ['method' => 'enroll_resume']);
            Auth::guard('owner')->login($owner, false);
            $request->session()->regenerate();

            return redirect()->route('admin.dashboard');
        }

        $service = app(TwoFactorService::class);
        $secret = $owner->two_factor_secret; // decrypted by the model cast
        $uri = $service->otpauthUri($owner, $secret);

        return view('admin.2fa.enroll', [
            'secret' => $secret,
            'uri' => $uri,
            'qr' => $service->qrDataUri($uri),
        ]);
    }

    public function storeEnrollment(Request $request): RedirectResponse
    {
        $owner = $this->pendingOwner($request);

        if (! $owner) {
            return redirect()->route('admin.login');
        }

        if ($owner->two_factor_confirmed_at !== null) {
            // Pending session but account already confirmed (e.g. re-post to
            // enroll): resumes the login — audit it like any other success.
            AuditLogger::record('owner.login', $owner, 'owner', null, ['method' => 'enroll_resume']);
            Auth::guard('owner')->login($owner, false);
            $request->session()->regenerate();

            return redirect()->route('admin.dashboard');
        }

        if ($locked = $this->lockResponse($owner, 'admin.2fa.enroll')) {
            return $locked;
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        if ($owner->two_factor_secret === null
            || ! app(TwoFactorService::class)->verifyCode($owner->two_factor_secret, $data['code'])) {
            $this->hitAttempt($owner);
            AuditLogger::record('owner.2fa_enroll.failed', $owner, 'owner', null, ['reason' => 'invalid_code']);

            return redirect()->route('admin.2fa.enroll')->withErrors(['code' => 'That code is not valid. Check your authenticator app and try again.']);
        }

        $service = app(TwoFactorService::class);
        $plainCodes = $service->generateRecoveryCodes();

        $owner->forceFill(['two_factor_confirmed_at' => now()])->save();
        $service->storeRecoveryCodes($owner, $service->hashRecoveryCodes($plainCodes));

        $this->completeLogin($request, $owner, 'enroll');
        $request->session()->put('owner_2fa_new_codes', $plainCodes);

        AuditLogger::record('owner.2fa_enrolled', $owner, 'owner', null, ['recovery_codes' => TwoFactorService::RECOVERY_CODE_COUNT]);

        return redirect()->route('admin.2fa.recovery-codes');
    }

    public function showRecoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->pull('owner_2fa_new_codes');

        if (! is_array($codes) || $codes === []) {
            return redirect()->route('admin.dashboard');
        }

        // TASK-208: the regenerate form demands the account password unless a
        // reauth confirmation is still inside its window.
        return view('admin.2fa.recovery-codes', [
            'codes' => $codes,
            'require_password' => ! EnsureOwnerReauth::hasFreshReauth($request),
        ]);
    }

    /**
     * TASK-208: reset 2FA from the console. EnsureOwnerReauth (route
     * middleware) guarantees a fresh password confirmation — session window
     * or current_password in this request — before anything is revoked.
     *
     * Unlike the artisan zocial:owner:reset-2fa (full revocation of the
     * secret), this issues a NEW unconfirmed secret so the owner re-enrolls
     * on the next login instead of silently falling back to password-only.
     */
    public function resetTwoFactor(Request $request): RedirectResponse
    {
        $owner = Auth::guard('owner')->user();

        if (! $owner instanceof OwnerAccount) {
            return redirect()->route('admin.login');
        }

        $owner->forceFill([
            'two_factor_secret' => app(TwoFactorService::class)->generateSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        AuditLogger::record('owner.2fa.reset', $owner, 'owner', null);

        Auth::guard('owner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'Two-factor authentication has been reset. Sign in to set it up again.');
    }

    public function dismissRecoveryCodes(Request $request): RedirectResponse
    {
        $request->session()->forget('owner_2fa_new_codes');

        // TASK-255: every mutating admin route audits — dismissing the
        // one-time code display is recorded too.
        AuditLogger::record('owner.recovery_codes.dismissed', $request->attributes->get('owner', auth('owner')->user()), 'owner', null);

        return redirect()->route('admin.dashboard');
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse|View
    {
        $owner = Auth::guard('owner')->user();

        if (! $owner instanceof OwnerAccount) {
            return redirect()->route('admin.login');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        if ($owner->two_factor_secret === null
            || ! app(TwoFactorService::class)->verifyCode($owner->two_factor_secret, $data['code'])) {
            AuditLogger::record('owner.2fa_regenerate.failed', $owner, 'owner', null, ['reason' => 'invalid_code']);

            return back()->withErrors(['code' => 'That code is not valid.']);
        }

        $service = app(TwoFactorService::class);
        $plainCodes = $service->generateRecoveryCodes();
        $service->storeRecoveryCodes($owner, $service->hashRecoveryCodes($plainCodes));
        $request->session()->put('owner_2fa_new_codes', $plainCodes);

        AuditLogger::record('owner.2fa_recovery_codes_regenerated', $owner, 'owner', null);

        return redirect()->route('admin.2fa.recovery-codes');
    }

    private function pendingOwner(Request $request): ?OwnerAccount
    {
        $id = $request->session()->get('owner_2fa_pending_id');
        $owner = $id ? OwnerAccount::find($id) : null;

        if ($owner === null || $owner->id !== 1) {
            $request->session()->forget('owner_2fa_pending_id');

            return null;
        }

        return $owner;
    }

    private function attemptKey(OwnerAccount $owner): string
    {
        return 'owner-2fa:'.$owner->id;
    }

    private function hitAttempt(OwnerAccount $owner): void
    {
        RateLimiter::hit($this->attemptKey($owner), self::LOCK_SECONDS);
    }

    private function lockResponse(OwnerAccount $owner, string $route): ?RedirectResponse
    {
        if (! RateLimiter::tooManyAttempts($this->attemptKey($owner), self::MAX_ATTEMPTS)) {
            return null;
        }

        AuditLogger::record('owner.login.locked', $owner, 'owner', null, [
            'reason' => 'two_factor',
            'retry_after_seconds' => RateLimiter::availableIn($this->attemptKey($owner)),
        ]);

        return redirect()->route($route)->withErrors(['code' => 'Too many attempts. Try again later.']);
    }

    private function completeLogin(Request $request, OwnerAccount $owner, string $method): void
    {
        $request->session()->forget('owner_2fa_pending_id');

        Auth::guard('owner')->login($owner, false);
        $request->session()->regenerate();

        // Session markers consumed by EnsureOwner (ADM-08): second factor
        // verified in THIS session, absolute start, last activity.
        $request->session()->put([
            'owner_login_at' => now(),
            'owner_last_activity' => now(),
            'owner_2fa_verified_at' => now(),
        ]);

        $owner->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        AuditLogger::record('owner.login', $owner, 'owner', null, ['method' => $method]);
    }
}
