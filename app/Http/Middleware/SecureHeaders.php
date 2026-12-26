<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TASK-147/153: security response headers for every HTML/JSON reply.
 *
 * nginx already emits X-Frame-Options / X-Content-Type-Options /
 * Referrer-Policy (add_header in the zocial site); we skip any header the
 * upstream response already carries so nothing is duplicated, and add the
 * rest: CSP, HSTS (production over TLS), Permissions-Policy, X-XSS-Protection.
 */
class SecureHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $production = app()->environment('production');

        $csp = [
            "default-src 'self'",
            // 'unsafe-eval' only in dev: Vite HMR needs it.
            "script-src 'self'".($production ? '' : " 'unsafe-eval' http://127.0.0.1:5173 ws://127.0.0.1:5173"),
            // React sets style attributes inline; Vite injects one <style> tag in dev.
            "style-src 'self' 'unsafe-inline'".($production ? '' : ' http://127.0.0.1:5173'),
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "media-src 'self' blob:",
            "connect-src 'self'".($production ? '' : ' http://127.0.0.1:5173 ws://127.0.0.1:5173'),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];

        $headers = [
            'Content-Security-Policy' => implode('; ', $csp).($production && config('app.force_https') ? '; upgrade-insecure-requests' : ''),
            'X-XSS-Protection' => '0', // modern guidance: block reflected-XSS sniffer, rely on CSP
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()',
        ];

        if ($production && $request->secure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        // ADM-13 (TASK-258): the owner portal is never framed and never
        // indexed — on its own host these tighten past the social-site
        // defaults, and the probe script asserts exactly this.
        if ($request->getHost() === strtolower((string) config('admin.domain'))) {
            $headers['X-Frame-Options'] = 'DENY';
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
