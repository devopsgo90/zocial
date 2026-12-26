<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdvertisementController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\MetricsController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\ModerationMediaController;
use App\Http\Controllers\Admin\ModerationSettingsController;
use App\Http\Controllers\Admin\OwnerPasswordController;
use App\Http\Controllers\Admin\OwnerProfileMediaController;
use App\Http\Controllers\Admin\OwnerSessionController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SystemActivityController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\EnsureOwner;
use App\Http\Middleware\EnsureOwnerReauth;
use App\Services\AdminRuntimeSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Owner Admin Portal routes (ADM-05 … ADM-13)
|--------------------------------------------------------------------------
| Mounted by bootstrap/app.php under Route::domain(config('admin.domain')),
| the `admin.` name prefix, and the [owner.session, web] middleware stack.
| EnforceHostBoundary (web) makes these the ONLY routes callable on the
| admin host — and domain() makes them unreachable anywhere else.
|
| A2 scaffold: auth routes land in TASK-203; dashboard in TASK-216.
*/

Route::middleware('guest:owner')->group(function (): void {
    Route::get('/login', [OwnerSessionController::class, 'show'])->name('login');
    Route::post('/login', [OwnerSessionController::class, 'store'])
        ->middleware('throttle:admin-login')
        ->name('login.attempt');

    // TASK-204: TOTP enrollment (pending owner id) and login challenge.
    Route::get('/2fa/challenge', [TwoFactorController::class, 'showChallenge'])->name('2fa.challenge');
    Route::post('/2fa/challenge', [TwoFactorController::class, 'verifyChallenge'])->name('2fa.challenge.store');
    Route::get('/2fa/enroll', [TwoFactorController::class, 'showEnrollment'])->name('2fa.enroll');
    Route::post('/2fa/enroll', [TwoFactorController::class, 'storeEnrollment'])->name('2fa.enroll.store');
});

Route::middleware(['auth:owner', EnsureOwner::class])->group(function (): void {
    Route::post('/logout', [OwnerSessionController::class, 'destroy'])->name('logout');

    // TASK-205: /ping is part of the authenticated stack too (no unauthenticated
    // admin endpoint besides the login/2fa entry pages).
    Route::get('/ping', fn () => ['pong' => true, 'guard' => auth('owner')->check()])->name('ping');

    // TASK-215: JSON polling endpoints for the A3 dashboard. They are plain
    // GETs under the same auth:owner + EnsureOwner stack, no Inertia page,
    // and every response carries generated_at.
    Route::get('/api/summary', [MetricsController::class, 'summary'])->name('api.summary');
    Route::get('/api/live', [MetricsController::class, 'live'])->name('api.live');
    Route::get('/api/series', [MetricsController::class, 'series'])->name('api.series');

    // TASK-217/218: Overview (live counters) and Monitoring (charts).
    // poll is passed through so the client uses the same cadence as config.
    Route::get('/dashboard', fn () => Inertia::render('Admin/Overview', [
        'title' => 'Dashboard',
        'poll' => AdminRuntimeSettings::poll(),
    ]))->name('dashboard');

    Route::get('/monitoring', fn () => Inertia::render('Admin/Monitoring', [
        'title' => 'Monitoring',
        'poll' => AdminRuntimeSettings::poll(),
    ]))->name('monitoring');

    // TASK-204: recovery codes — display once (fresh session flag), dismiss,
    // and regenerate (re-entering a current TOTP code is required).
    Route::get('/2fa/recovery-codes', [TwoFactorController::class, 'showRecoveryCodes'])->name('2fa.recovery-codes');
    Route::post('/2fa/recovery-codes/dismiss', [TwoFactorController::class, 'dismissRecoveryCodes'])->name('2fa.recovery-codes.dismiss');
    // TASK-208: regeneration and full reset both require password
    // confirmation within the reauth window (or a current_password field
    // in the same request) — the session alone is not enough.
    Route::post('/2fa/recovery-codes/regenerate', [TwoFactorController::class, 'regenerateRecoveryCodes'])
        ->middleware(EnsureOwnerReauth::class)
        ->name('2fa.recovery-codes.regenerate');

    // TASK-208: revoke 2FA and force re-enrollment on the next login.
    Route::post('/2fa/reset', [TwoFactorController::class, 'resetTwoFactor'])
        ->middleware(EnsureOwnerReauth::class)
        ->name('2fa.reset');

    // TASK-208: password change (current password required) and the
    // standalone confirmation that opens the reauth window.
    Route::get('/password/reauth', [OwnerPasswordController::class, 'showReauth'])->name('password.reauth');
    Route::post('/password/reauth', [OwnerPasswordController::class, 'confirmReauth'])->name('password.reauth.store');
    Route::get('/settings/password', [OwnerPasswordController::class, 'showChangePassword'])->name('settings.password');
    Route::post('/settings/password', [OwnerPasswordController::class, 'updatePassword'])->name('settings.password.update');

    // TASK-231/232/233: moderation console. Static routes are registered
    // before the {moderation} wildcard so "history"/"settings" are never
    // treated as record IDs.
    Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');
    Route::get('/moderation/history', [ModerationController::class, 'history'])->name('moderation.history');
    Route::get('/moderation/settings', [ModerationSettingsController::class, 'index'])->name('moderation.settings');
    Route::post('/moderation/settings', [ModerationSettingsController::class, 'update'])
        ->name('moderation.settings.update');

    Route::get('/moderation/{moderation}', [ModerationController::class, 'show'])->name('moderation.show');
    Route::post('/moderation/{moderation}/approve', [ModerationController::class, 'approve'])
        ->name('moderation.approve');
    Route::post('/moderation/{moderation}/reject', [ModerationController::class, 'reject'])
        ->name('moderation.reject');
    Route::post('/moderation/{moderation}/remove', [ModerationController::class, 'remove'])
        ->name('moderation.remove');

    // Owner-only preview of private media for flagged content.
    Route::get('/moderation/media/{medium}', [ModerationMediaController::class, 'show'])
        ->name('moderation.media');

    // Owner-portal profile-art stream: the public /media/{path} is web-guard
    // authenticated, so portal pages must load avatars from this host
    // instead (fix: all admin avatars rendered broken).
    Route::get('/user-media/{path}', [OwnerProfileMediaController::class, 'show'])
        ->where('path', '(?:avatars|covers)/.+')
        ->name('user_media.show');

    // TASK-238: advertisement CRUD. The static /ads/create route is
    // registered before the {advertisement} wildcard routes; media is the
    // owner-only preview stream for the edit form.
    Route::get('/ads', [AdvertisementController::class, 'index'])->name('ads.index');
    Route::get('/ads/create', [AdvertisementController::class, 'create'])->name('ads.create');
    Route::post('/ads', [AdvertisementController::class, 'store'])->name('ads.store');
    Route::get('/ads/{advertisement}/edit', [AdvertisementController::class, 'edit'])->name('ads.edit');
    // Mutations are POST-only (audit-log convention in AuditLogTest); the UI
    // uses plain posts, not PUT/PATCH/DELETE.
    Route::post('/ads/{advertisement}', [AdvertisementController::class, 'update'])->name('ads.update');
    Route::post('/ads/{advertisement}/status', [AdvertisementController::class, 'updateStatus'])
        ->name('ads.status');
    Route::post('/ads/{advertisement}/delete', [AdvertisementController::class, 'destroy'])
        ->name('ads.destroy');
    Route::get('/ads/{advertisement}/media', [AdvertisementController::class, 'media'])
        ->name('ads.media');
    // TASK-242: performance report (impressions, clicks, CTR, day chart).
    Route::get('/ads/{advertisement}/performance', [AdvertisementController::class, 'performance'])
        ->name('ads.performance');

    // TASK-249/250/251: owner user management. List + detail are GETs;
    // suspend/reactivate are POST-only (audit convention) with confirm
    // dialogs and a required reason. There is deliberately NO delete or
    // edit route for users anywhere in the portal.
    Route::get('/users', UserController::class.'@index')->name('users.index');
    Route::get('/users/{user}', UserController::class.'@show')->whereNumber('user')->name('users.show');
    Route::post('/users/{user}/suspend', UserController::class.'@suspend')->whereNumber('user')->name('users.suspend');
    Route::post('/users/{user}/reactivate', UserController::class.'@reactivate')->whereNumber('user')->name('users.reactivate');

    // TASK-254: settings hub (intervals, online timeout, ad limits, IP
    // allowlist) — every save audited; password/2FA live on their own
    // reauth-protected routes and are linked from the page.
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

    // TASK-252/253: analytics + system activity.
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
    Route::get('/api/analytics', [AnalyticsController::class, 'data'])->name('api.analytics');
    Route::get('/system-activity', [SystemActivityController::class, 'index'])->name('system.index');
    Route::get('/api/system-health', [SystemActivityController::class, 'health'])->name('api.health');

    Route::get('/__me', fn (Request $request) => [
        'id' => $request->user()?->getAuthIdentifier(),
    ])->name('me');
});
