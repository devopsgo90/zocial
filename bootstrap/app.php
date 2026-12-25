<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\TouchLastSeen::class,
            \App\Http\Middleware\SecureHeaders::class,
        ]);
        // TASK-149: cap the Sanctum/broadcast JSON surface at 60 req/min.
        $middleware->api(append: [
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api',
        ]);
        $middleware->redirectGuestsTo(fn () => route('auth.login'));
        $middleware->redirectUsersTo(fn () => route('feed'));
        $middleware->trustProxies(at: ['127.0.0.1']);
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
