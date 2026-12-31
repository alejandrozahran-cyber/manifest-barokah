<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Token bearer untuk aplikasi Flutter Barokah Manifest (role: Admin saja).
 *
 * Pengganti Sanctum: Sanctum tidak bisa diinstall di lingkungan build saat
 * ini (packagist tidak terjangkau), jadi token diterbitkan sendiri dengan
 * pola yang sama amannya — token acak 64 karakter, yang disimpan di DB
 * hanya hash SHA-256-nya, ada masa berlaku, dan bisa di-revoke (logout).
 */
class ApiToken extends Model
{
    /** Masa berlaku token sejak login. */
    public const LIFETIME_DAYS = 30;

    /** Maksimal token aktif per user; terbit baru mencabut yang terlama. */
    public const MAX_PER_USER = 10;

    /** Scope minimal token APK (semua endpoint memang khusus admin). */
    public const ABILITIES = ['manifest:admin'];

    protected $fillable = ['user_id', 'name', 'token_hash', 'abilities', 'last_used_at', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'abilities' => 'array',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Terbitkan token baru; kembalikan [model, token asli (sekali tampil)]. */
    public static function issue(User $user, ?string $name = null): array
    {
        $plain = 'bm_'.Str::random(64);

        return DB::transaction(function () use ($user, $name, $plain) {
            // Kunci baris user: dua login bersamaan tidak sama-sama
            // melewati batas jumlah token.
            User::whereKey($user->id)->lockForUpdate()->first();
            $existing = static::where('user_id', $user->id)
                // Tanpa expires_at = kedaluwarsa: cabut paling dulu.
                ->orderByRaw('case when expires_at is null or expires_at < ? then 0 else 1 end', [now()])
                ->orderBy('id')->get();
            // Sisakan ruang untuk token baru: cabut kedaluwarsa dulu,
            // lalu yang terlama.
            $excess = $existing->count() - (self::MAX_PER_USER - 1);
            if ($excess > 0) {
                static::whereIn('id', $existing->take($excess)->pluck('id'))->delete();
            }
            $attributes = [
                'user_id' => $user->id,
                'name' => $name ?: 'Barokah Manifest (Flutter)',
                'token_hash' => hash('sha256', $plain),
                'expires_at' => now()->addDays(self::LIFETIME_DAYS),
            ];
            if (Schema::hasColumn('api_tokens', 'abilities')) {
                $attributes['abilities'] = self::ABILITIES;
            }
            $token = static::create($attributes);

            return [$token, $plain];
        });
    }

    /**
     * Fail-closed: token lama tanpa abilities (null/kosong, sebelum
     * migrasi scope) TIDAK full-access — ditolak, wajib login ulang
     * supaya dapat token baru ber-abilities + expires_at.
     */
    public function can(string $ability): bool
    {
        $abilities = $this->abilities;

        return is_array($abilities) && $abilities !== []
            && (in_array('*', $abilities, true)
                || in_array($ability, $abilities, true));
    }

    /** Tanpa expires_at = kedaluwarsa (token lama), sama seperti findByPlainText(). */
    public function isExpired(): bool
    {
        return ! $this->expires_at || $this->expires_at->isPast();
    }

    /**
     * Benar-benar bisa dipakai autentikasi: belum kedaluwarsa DAN
     * punya abilities yang dituntut middleware. Token lama tanpa
     * expires_at/abilities ditolak middleware, jadi tidak boleh
     * tampil "Aktif" di daftar sesi.
     */
    public function isActive(): bool
    {
        return ! $this->isExpired() && $this->can('manifest:admin');
    }

    /** Cari token dari teks asli header Authorization: Bearer ... */
    public static function findByPlainText(?string $plain): ?static
    {
        if (! $plain) {
            return null;
        }

        $token = static::with('user')
            ->where('token_hash', hash('sha256', $plain))
            ->first();

        // Tanpa expires_at dianggap kedaluwarsa (token lama tak
        // boleh hidup selamanya); login ulang menerbitkan yang baru.
        if (! $token || ! $token->expires_at || $token->expires_at->isPast()) {
            return null;
        }

        return $token;
    }

    public function touchLastUsed(): void
    {
        if (! $this->last_used_at || $this->last_used_at->lt(now()->subMinute())) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
