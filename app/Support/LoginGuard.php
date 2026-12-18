<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Login web + API yang sama:
 * - username/email ambigu (username user A = email user B) ditolak,
 *   bukan memilih baris pertama secara acak;
 * - pencocokan tidak peka huruf besar/kecil di semua database;
 * - user tidak ditemukan tetap menjalankan Hash::check terhadap
 *   dummy hash (waktu respons tidak membocorkan username ada/tidak);
 * - lockout per username+IP (10 gagal/15 menit) dan per username
 *   (30 gagal/15 menit), di atas throttle per IP di route;
 * - login gagal dicatat audit TANPA user_id tebakan.
 */
class LoginGuard
{
    /** Hash bcrypt dummy (bukan kredensial siapa pun). */
    private const DUMMY_HASH = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public const MAX_PER_IP = 10;

    public const MAX_PER_USERNAME = 30;

    public const DECAY_SECONDS = 900;

    /**
     * Coba login. Mengembalikan [user|null, terkunci?].
     * Pemanggil membentuk respons gagalnya sendiri (redirect/JSON).
     *
     * @return array{0: ?User, 1: bool}
     */
    public static function attempt(Request $request, string $login, string $password, string $channel): array
    {
        $login = trim($login);
        $keys = self::keys($request, $login);
        if (RateLimiter::tooManyAttempts($keys['ip'], self::MAX_PER_IP)
            || RateLimiter::tooManyAttempts($keys['username'], self::MAX_PER_USERNAME)) {
            AuditLog::record('auth.login_locked',
                'Login '.$channel.' ditolak sementara (terlalu banyak percobaan gagal) untuk username "'
                .mb_substr($login, 0, 100).'".',
                null, null, $login !== '' ? $login : null);

            return [null, true];
        }

        $user = self::findUser($login);
        // Selalu verifikasi hash, ada user atau tidak.
        $passwordOk = Hash::check($password, $user?->password ?: self::DUMMY_HASH);

        if (! $user || ! $passwordOk) {
            RateLimiter::hit($keys['ip'], self::DECAY_SECONDS);
            RateLimiter::hit($keys['username'], self::DECAY_SECONDS);
            AuditLog::record('auth.login_failed',
                'Login '.$channel.' gagal untuk username "'.mb_substr($login, 0, 100).'".',
                null, null, $login !== '' ? $login : null);

            return [null, false];
        }

        RateLimiter::clear($keys['ip']);

        return [$user, false];
    }

    /** User untuk login ini, atau null bila tidak ada/ambigu. */
    private static function findUser(string $login): ?User
    {
        if ($login === '') {
            return null;
        }
        $needle = mb_strtolower($login);
        $byUsername = User::whereRaw('lower(username) = ?', [$needle])->first();
        $byEmail = User::whereRaw('lower(email) = ?', [$needle])->first();
        if ($byUsername && $byEmail && $byUsername->id !== $byEmail->id) {
            return null; // ambigu: jangan menebak akun mana
        }

        return $byUsername ?? $byEmail;
    }

    /** @return array{ip: string, username: string} */
    private static function keys(Request $request, string $login): array
    {
        $username = hash('sha256', mb_strtolower(trim($login)));

        return [
            'ip' => 'login:ip:'.$username.':'.hash('sha256', (string) $request->ip()),
            'username' => 'login:user:'.$username,
        ];
    }
}
