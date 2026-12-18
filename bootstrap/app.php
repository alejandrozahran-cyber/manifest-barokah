<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\SanitizeScalarQuery;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->append(SanitizeScalarQuery::class);
        // Di belakang proxy/HTTPS terminator (Hostinger/Cloudflare),
        // skema+host asli datang dari X-Forwarded-*; tanpa ini signed
        // URL TTD invoice & cookie secure tidak konsisten (kadang
        // http, kadang https). Batasi lewat TRUSTED_PROXIES (daftar IP
        // dipisah koma) bila IP proxy diketahui; default produksi
        // mempercayai proxy terdekat saja lewat '*'.
        $trustedProxies = array_filter(array_map('trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))));
        $middleware->trustProxies(at: $trustedProxies !== []
            ? $trustedProxies
            : (env('APP_ENV') === 'production' ? '*' : []));
        $middleware->alias([
            'api.token' => AuthenticateApiToken::class,
        ]);
        // Auth token API jalan sebelum route-model binding: request tanpa
        // token selalu 401, bukan 404 yang membocorkan ada/tidaknya ID.
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            AuthenticateApiToken::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
