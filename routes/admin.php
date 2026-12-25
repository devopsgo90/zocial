<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\OwnerSessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

Route::get('/ping', fn () => ['pong' => true, 'guard' => auth('owner')->check()])->name('ping');

Route::middleware('guest:owner')->group(function (): void {
    Route::get('/login', [OwnerSessionController::class, 'show'])->name('login');
    Route::post('/login', [OwnerSessionController::class, 'store'])
        ->middleware('throttle:admin-login')
        ->name('login.attempt');

    // TASK-204: TOTP/recovery challenge.
    Route::get('/2fa/challenge', fn () => response('owner-2fa-challenge-stub', 501))->name('2fa.challenge');
});

Route::middleware('auth:owner')->group(function (): void {
    Route::post('/logout', [OwnerSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', fn () => view('admin.dashboard'))->name('dashboard');

    // TASK-204: forced TOTP enrollment.
    Route::get('/2fa/enroll', fn () => response('owner-2fa-enroll-stub', 501))->name('2fa.enroll');

    Route::get('/__me', fn (Request $request) => [
        'id' => $request->user()?->getAuthIdentifier(),
    ])->name('me');
});
