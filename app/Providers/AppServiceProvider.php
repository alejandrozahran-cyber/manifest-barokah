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

        // Kunci bucket per user terautentikasi (bukan per IP/token):
        // admin sekantor berbagi IP tidak saling mengunci, dan ganti
        // token tidak memberi bucket baru. Tanpa user fallback per IP.
        $byUser = fn (Request $request) => $request->user()
            ? 'user:'.$request->user()->getAuthIdentifier()
            : 'ip:'.$request->ip();

        // Throttle umum API (Flutter): cukup longgar untuk polling
        // notifikasi, menahan scraping/brute-force endpoint data.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)->by($byUser($request)));

        // Kuota AI per user: batas per menit + kuota harian supaya
        // satu akun tidak menghabiskan kuota/kredit provider.
        // Percobaan gagal ikut terhitung (dihitung di pintu masuk).
        RateLimiter::for('ai-chat', fn (Request $request) => [
            Limit::perMinute(10)->by($byUser($request)),
            Limit::perDay(max(1, (int) config('services.ai.daily_chat_quota', 200)))->by($byUser($request)),
        ]);
        RateLimiter::for('ai-image', fn (Request $request) => [
            Limit::perMinute(3)->by($byUser($request)),
            Limit::perDay(max(1, (int) config('services.ai.daily_image_quota', 50)))->by($byUser($request)),
        ]);

        // Endpoint web sensitif/berat: import CSV, prompt video,
        // unduh gambar promo.
        RateLimiter::for('sensitive-web', fn (Request $request) => Limit::perMinute(20)->by($byUser($request)));

        // Unduh backup = eksfiltrasi database utuh: jauh lebih ketat.
        RateLimiter::for('backup-download', fn (Request $request) => Limit::perHour(10)->by($byUser($request)));

        // Verifikasi APK membaca file besar; unduh dibatasi per akun.
        RateLimiter::for('staff-app-page', fn (Request $request) => Limit::perMinute(5)->by($byUser($request)));
        RateLimiter::for('staff-app-download', fn (Request $request) => [
            Limit::perMinute(2)->by($byUser($request)),
            Limit::perHour(6)->by($byUser($request)),
        ]);
    }
}
