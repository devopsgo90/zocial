<?php

use App\Http\Middleware\ConfigureOwnerSession;
use App\Http\Middleware\EnforceHostBoundary;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsureOwnerIpAllowlist;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecureHeaders;
use App\Http\Middleware\TouchLastSeen;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        // TASK-258: /up is registered inside the web group (routes/web.php)
        // instead of the framework's middleware-free health shortcut, so the
        // host boundary can 404 it on the admin domain.
        health: null,
        then: function (): void {
            // Owner Admin Portal (ADM-05/ADM-06): admin.* names only ever
            // resolve on config('admin.domain'), and EnforceHostBoundary
            // (appended to `web`) rejects everything else on that host.
            Route::middleware(['owner.session', 'web', EnsureOwnerIpAllowlist::class])
                ->domain(config('admin.domain'))
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Boundary must run FIRST in the stack — before route-level auth —
        // so a guest hitting /feed on the admin host gets 404, not 302.
        $middleware->web(prepend: [
            EnforceHostBoundary::class,
        ]);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            TouchLastSeen::class,
            EnsureNotSuspended::class,
            SecureHeaders::class,
        ]);
        $middleware->alias([
            'owner.session' => ConfigureOwnerSession::class,
        ]);
        $middleware->api(prepend: [
            EnforceHostBoundary::class,
        ]);
        // TASK-149: cap the Sanctum/broadcast JSON surface at 60 req/min.
        $middleware->api(append: [
            ThrottleRequests::class.':api',
        ]);
        $middleware->redirectGuestsTo(fn (Request $request) => str_starts_with($request->route()?->getName() ?? '', 'admin.')
            ? route('admin.login')
            : route('auth.login'));
        $middleware->redirectUsersTo(fn (Request $request) => auth('owner')->check()
            ? route('admin.dashboard')
            : route('feed'));
        // Trust Cloudflare edge ranges so client IP / scheme come from the
        // CF-Connecting-IP / X-Forwarded-* headers Cloudflare sets.
        $middleware->trustProxies(at: [
            '127.0.0.1',
            '173.245.48.0/20',
            '103.21.244.0/22',
            '103.22.200.0/22',
            '103.31.4.0/22',
            '141.101.64.0/18',
            '108.162.192.0/18',
            '190.93.240.0/20',
            '188.114.96.0/20',
            '197.234.240.0/22',
            '198.41.128.0/17',
            '162.158.0.0/15',
            '104.16.0.0/13',
            '104.24.0.0/14',
            '172.64.0.0/13',
            '131.0.72.0/22',
            '2400:cb00::/32',
            '2606:4700::/32',
            '2803:f800::/32',
            '2405:b500::/32',
            '2405:8100::/32',
            '2a06:98c0::/29',
            '2c0f:f248::/32',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Render known HTTP errors as styled Inertia pages for browser traffic.
        $exceptions->renderable(function (Throwable $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            // TASK-207: the admin console has its own root view (admin.app)
            // and entry chunk; framework error pages stay default there so
            // site-entry components (Errors/Generic) never render on the
            // admin host.
            if ($request->getHost() === (string) config('admin.domain')) {
                return null;
            }

            // Let the framework's dedicated renderers handle these first:
            // validation redirects back with errors, authorization becomes
            // a 403, authentication redirects guests. Without this they get
            // swallowed into a generic 500 page whenever APP_DEBUG=false.
            if ($e instanceof ValidationException
                || $e instanceof AuthorizationException
                || $e instanceof AuthenticationException) {
                return null;
            }

            $status = null;
            if ($e instanceof HttpExceptionInterface) {
                $code = $e->getStatusCode();
                if (in_array($code, [403, 404, 503], true)) {
                    $status = $code;
                } elseif ($code >= 500 && ! config('app.debug')) {
                    $status = 500;
                }
            } elseif (! config('app.debug')) {
                $status = 500;
            }

            if ($status === null) {
                return null;
            }

            return Inertia::render('Errors/Generic', [
                'status' => $status,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
