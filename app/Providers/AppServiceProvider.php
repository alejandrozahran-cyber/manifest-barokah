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
        // Ganti password maks 5x/menit per user terautentikasi:
        // menahan tebak current_password tanpa mengunci admin lain
        // yang berbagi IP kantor. Kunci TIDAK boleh dari header
        // Authorization: di web user login via sesi, jadi header
        // Bearer acak yang diganti-ganti akan memberi bucket baru
        // tiap request dan throttle bisa dilewati. Di API,
        // middleware api.token sudah mengisi user sebelum throttle
        // ini, jadi user yang sama tetap satu bucket berapa pun
        // tokennya. Tanpa user (seharusnya tidak sampai sini:
        // route-nya di balik auth) fallback per IP.
        RateLimiter::for('change-password', fn (Request $request) => Limit::perMinute(5)->by(
            $request->user()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip()
        ));
    }
}
