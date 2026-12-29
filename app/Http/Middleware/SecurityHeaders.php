<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons web + API (termasuk login
 * dan health check /up; file statis public/ ditangani .htaccess).
 *
 * Setiap header ditulis tepat satu kali: nilai lama dari
 * controller/server dibuang dulu, jadi tidak ada CSP/header
 * duplikat yang saling bertentangan.
 *
 * CSP: default-src 'self' dengan pengecualian seperlunya — inline
 * script/style yang sudah ada ('unsafe-inline'), font Google Fonts,
 * gambar data:/blob:, peta satelit 3D MapLibre GL (cdnjs) +
 * ubin OpenStreetMap, satelit/label Esri (server.arcgisonline.com),
 * dan terrain terrarium AWS (s3.amazonaws.com) di Status
 * Sharelock + Pantau, GPS sharelock + kamera foto struk/profil
 * untuk origin sendiri saja. Worker MapLibre dari blob:.
 * X-Frame-Options SAMEORIGIN (bukan DENY)
 * karena pratinjau invoice memakai iframe satu origin yang sama.
 * Seluruh aplikasi privat: X-Robots-Tag noindex (termasuk login).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $csp = [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: blob: https://*.tile.openstreetmap.org https://server.arcgisonline.com https://s3.amazonaws.com https://cdnjs.cloudflare.com",
            "connect-src 'self' https://*.tile.openstreetmap.org https://server.arcgisonline.com https://s3.amazonaws.com",
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "form-action 'self'",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
        ];
        if ($request->isSecure()) {
            $csp[] = 'upgrade-insecure-requests';
        }

        $canonical = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(self), payment=()',
            'Content-Security-Policy' => implode('; ', $csp),
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        foreach ($canonical as $name => $value) {
            $headers->remove($name);
            $headers->set($name, $value);
        }

        $headers->remove('Strict-Transport-Security');
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Halaman login, health check, dan API tidak boleh disimpan
        // cache bersama/perantara. Header Cache-Control yang sudah
        // ditetapkan controller (mis. denah publik) tidak ditimpa.
        if (($request->is('login') || $request->is('up') || $request->is('api/*'))
            && ! $headers->has('Cache-Control')) {
            $headers->set('Cache-Control', 'no-store');
        }

        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        $headers->remove('X-Powered-By');

        return $response;
    }
}
