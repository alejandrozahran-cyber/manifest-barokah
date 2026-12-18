<?php

namespace App\Http\Middleware;

use App\Support\Idempotency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Semua mutasi API (POST/PUT/PATCH/DELETE) menghormati header
 * Idempotency-Key, bukan hanya endpoint yang membungkusnya manual:
 * retry swap kursi / buat signer / marketing dll dengan kunci sama
 * mengembalikan respons pertama, bukan mengeksekusi ulang
 * (swap tidak bertukar balik). Tanpa kunci, perilaku lama.
 */
class ApiIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }
        $scope = 'api:'.$request->method().':'
            .($request->route()?->getName() ?? $request->path());

        return Idempotency::api($request, $scope, fn () => $next($request));
    }
}
