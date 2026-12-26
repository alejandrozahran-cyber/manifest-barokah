<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Ganti password maks 5x/menit per token API / user web:
        // menahan tebak current_password tanpa mengunci admin lain
        // yang berbagi IP kantor. Kunci token di-hash, tidak disimpan
        // apa adanya di cache rate limiter.
        RateLimiter::for('change-password', fn (Request $request) => Limit::perMinute(5)->by(
            $request->bearerToken()
                ? 'token:'.hash('sha256', $request->bearerToken())
                : ($request->user()
                    ? 'user:'.$request->user()->getAuthIdentifier()
                    : 'ip:'.$request->ip())
        ));
    }
}
