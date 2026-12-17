<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons web + API.
 *
 * CSP: default-src 'self' dengan pengecualian seperlunya — inline
 * script/style yang sudah ada ('unsafe-inline'), font Google Fonts,
 * gambar data:/blob:. X-Frame-Options SAMEORIGIN (bukan DENY)
 * karena pratinjau invoice memakai iframe satu origin yang sama.
 * Seluruh aplikasi privat: X-Robots-Tag noindex (termasuk login).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: blob:",
            "connect-src 'self'",
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "form-action 'self'",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
        ]));
        $headers->set('X-Robots-Tag', 'noindex, nofollow');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        $headers->remove('X-Powered-By');

        return $response;
    }
}
