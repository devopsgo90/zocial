<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\OwnerSessionController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Middleware\EnsureOwner;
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

    // TASK-207: Inertia console shell placeholder (dashboard widgets: TASK-216).
    Route::get('/dashboard', fn () => Inertia::render('Admin/Dashboard', ['title' => 'Dashboard']))->name('dashboard');

    // TASK-204: recovery codes — display once (fresh session flag), dismiss,
    // and regenerate (re-entering a current TOTP code is required).
    Route::get('/2fa/recovery-codes', [TwoFactorController::class, 'showRecoveryCodes'])->name('2fa.recovery-codes');
    Route::post('/2fa/recovery-codes/dismiss', [TwoFactorController::class, 'dismissRecoveryCodes'])->name('2fa.recovery-codes.dismiss');
    Route::post('/2fa/recovery-codes/regenerate', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('2fa.recovery-codes.regenerate');

    Route::get('/__me', fn (Request $request) => [
        'id' => $request->user()?->getAuthIdentifier(),
    ])->name('me');
});
