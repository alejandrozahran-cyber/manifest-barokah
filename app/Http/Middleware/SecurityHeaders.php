<?php

namespace App\Http\Middleware;

use App\Support\PublicSite;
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
 * gambar data:/blob:, peta 2D ringan MapLibre GL (cdnjs) +
 * ubin jalan OpenStreetMap, satelit/label Esri 2D
 * (server.arcgisonline.com) di Status Sharelock + Pantau,
 * GPS sharelock + kamera foto bukti/profil
 * untuk origin sendiri saja. Worker MapLibre dari blob:.
 * X-Frame-Options SAMEORIGIN (bukan DENY)
 * karena pratinjau invoice memakai iframe satu origin yang sama.
 * Aplikasi admin tetap noindex (termasuk login); hanya halaman informasi publik boleh diindeks.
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
            "img-src 'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://server.arcgisonline.com https://cdnjs.cloudflare.com",
            "connect-src 'self' https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://server.arcgisonline.com",
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "form-action 'self'",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
        ];
        // These authenticated native print endpoints return only self-contained
        // HTML/data images, with no scripts, forms, external resources or frames.
        if ($response->isSuccessful() && $request->routeIs(
            'api.participants.invoice.print', 'api.manual-invoices.print',
            'api.estimates.print', 'api.purchase-orders.print', 'api.receipts.print'
        )) {
            $csp = ["default-src 'none'", 'img-src data:', "style-src 'unsafe-inline'",
                'font-src data:', "frame-ancestors 'none'", "form-action 'none'", "base-uri 'none'"];
        }
        if ($request->isSecure()) {
            $csp[] = 'upgrade-insecure-requests';
        }

        $canonical = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(self), payment=()',
            'Content-Security-Policy' => implode('; ', $csp),
            'X-Robots-Tag' => $response->isSuccessful()
                && (array_key_exists('/'.$request->path(), PublicSite::pages())
                    || ($request->path() === '/' && (! $request->user()
                        || str_starts_with((string) $headers->get('Content-Type'), 'text/markdown'))))
                ? 'index, follow' : 'noindex, nofollow',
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

        // Distribusi APK privat: juga jangan cache halaman/redirect/error.
        if ($request->is('aplikasi-android', 'aplikasi-android/*')) {
            $headers->set('Cache-Control', 'private, no-store, max-age=0');
            $headers->set('Pragma', 'no-cache');
            $headers->set('Expires', '0');
        }

        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        $headers->remove('X-Powered-By');

        return $response;
    }
}
