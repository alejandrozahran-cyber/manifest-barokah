<?php

use App\Http\Middleware\ApiIdempotency;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SanitizeScalarQuery;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the stateless public read-only JSON-RPC endpoint is CSRF-exempt.
        $middleware->preventRequestForgery(except: ['mcp']);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(SanitizeScalarQuery::class);
        // Proxy HANYA dipercaya bila IP-nya didaftarkan eksplisit di
        // TRUSTED_PROXIES (daftar IP/CIDR dipisah koma). Default '*'
        // berbahaya: siapa pun bisa memalsukan X-Forwarded-For untuk
        // melewati throttle login per IP dan meracuni audit log.
        // Di belakang Hostinger/Cloudflare, isi TRUSTED_PROXIES dengan
        // IP proxy-nya supaya skema/host asli (signed URL, cookie
        // secure) tetap konsisten.
        $trustedProxies = array_values(array_filter(array_map('trim',
            explode(',', (string) env('TRUSTED_PROXIES', '')))));
        $middleware->trustProxies(
            at: $trustedProxies,
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->alias([
            'api.token' => AuthenticateApiToken::class,
            'api.idempotency' => ApiIdempotency::class,
            'role' => EnsureRole::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
        // Redirect auth eksplisit + relatif (path saja, host yang sama):
        // guest -> GET /login (route 'login'), user yang sudah login
        // -> daftar trip '/'. Tanpa ini default Laravel mengandalkan
        // route 'login' untuk guest dan '/home' untuk user — '/home'
        // tidak ada di aplikasi ini (404) bila middleware guest kelak
        // dipakai, dan URL absolut bisa salah host di belakang proxy.
        $middleware->redirectGuestsTo(fn () => route('login', [], false));
        // User yang sudah login diarahkan ke beranda role-nya:
        // marketing ke Pusat Konten, operasional ke Daftar Trip.
        $middleware->redirectUsersTo(
            fn () => route(auth()->user()?->homeRouteName() ?? 'trips.index', [], false));
        // Auth token API jalan sebelum route-model binding: request tanpa
        // token selalu 401, bukan 404 yang membocorkan ada/tidaknya ID.
        // API limiter must see the authenticated user, not an IP
        // fallback (or the previous request's guard in test workers).
        $middleware->prependToPriorityList(
            ThrottleRequests::class,
            AuthenticateApiToken::class,
        );
        // Role dicek sebelum binding DAN sebelum idempotency:
        // akun marketing yang menembak endpoint operasional selalu
        // 403, bukan 404 dari ID tebakan dan bukan replay respons
        // tersimpan dari saat role-nya masih boleh. Urutan
        // prependToPriorityList di bawah menghasilkan prioritas
        // AuthenticateApiToken -> EnsureRole -> ApiIdempotency ->
        // SubstituteBindings (yang di-prepend terakhir duduk paling
        // dekat sebelum binding).
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            EnsureRole::class,
        );
        // Password awal harus diganti sebelum respons idempotent
        // yang tersimpan dapat diputar ulang.
        $middleware->prependToPriorityList(
            EnsureRole::class,
            EnsurePasswordChanged::class,
        );
        // Idempotency API sesudah auth + role (kunci terikat user),
        // sebelum binding.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ApiIdempotency::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
