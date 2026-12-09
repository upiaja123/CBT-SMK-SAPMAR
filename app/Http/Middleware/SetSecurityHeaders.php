<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetSecurityHeaders
{
    /**
     * Handle an incoming request and set defense-in-depth HTTP security headers.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $isLocal = app()->environment('local');
        $viteHttpOrigins = $isLocal ? ' http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173' : '';
        $viteWsOrigins = $isLocal ? ' ws://localhost:5173 ws://127.0.0.1:5173 ws://[::1]:5173' : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net{$viteHttpOrigins}",
            "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://fonts.googleapis.com https://fonts.bunny.net{$viteHttpOrigins}",
            "font-src 'self' data: https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://fonts.gstatic.com https://fonts.bunny.net",
            "img-src 'self' data: blob: https://ui-avatars.com https://lh3.googleusercontent.com",
            "media-src 'self' blob: data:",
            "connect-src 'self' ws: wss: https:{$viteHttpOrigins}{$viteWsOrigins}",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self' https://accounts.google.com",
        ]);
        $response->headers->set('Content-Security-Policy', $csp);

        if ($request->is('exams/*/attempts*')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
