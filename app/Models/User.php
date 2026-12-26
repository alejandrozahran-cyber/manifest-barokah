<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Hanya Digital Marketing (adminzahran). */
    public const ROLE_MARKETING = 'marketing';

    /** Semua operasional, tanpa Digital Marketing (adminsyifa). */
    public const ROLE_OPERASIONAL = 'operasional';

    /**
     * Role ternormalisasi (trim + huruf kecil), atau null bila
     * kosong/tidak dikenal. Role aneh TIDAK PERNAH dianggap
     * operasional (fail-safe): akun seperti itu tidak dapat akses
     * marketing maupun operasional sampai role-nya diperbaiki admin.
     */
    public function normalizedRole(): ?string
    {
        $role = strtolower(trim((string) ($this->role ?? '')));

        return in_array($role, [self::ROLE_MARKETING, self::ROLE_OPERASIONAL], true)
            ? $role
            : null;
    }

    public function hasValidRole(): bool
    {
        return $this->normalizedRole() !== null;
    }

    public function isMarketing(): bool
    {
        return $this->normalizedRole() === self::ROLE_MARKETING;
    }

    public function isOperasional(): bool
    {
        return $this->normalizedRole() === self::ROLE_OPERASIONAL;
    }

    /**
     * Beranda sesuai role: operasional mendarat di Dashboard
     * ringkasan (bukan langsung Daftar Trip), marketing di
     * Digital Marketing.
     * Role tidak valid diarahkan ke Ganti Password (route auth tanpa
     * middleware role) supaya tidak redirect loop ke halaman yang
     * juga menolaknya; dari sana bisa logout/ganti password.
     */
    public function homeRouteName(): string
    {
        return match ($this->normalizedRole()) {
            self::ROLE_MARKETING => 'marketing.index',
            self::ROLE_OPERASIONAL => 'dashboard',
            default => 'password.edit',
        };
    }

    public function roleLabel(): string
    {
        return match ($this->normalizedRole()) {
            self::ROLE_MARKETING => 'Digital Marketing',
            self::ROLE_OPERASIONAL => 'Operasional',
            default => 'Role tidak valid',
        };
    }

    /** Token API aplikasi Flutter Barokah Manifest. */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /**
     * Cabut sesi web lain (driver database) + remember-me cookie:
     * dipakai saat ganti password supaya perangkat lain wajib
     * login ulang. Sesi saat ini ($exceptSessionId) dipertahankan.
     */
    public function revokeOtherWebSessions(?string $exceptSessionId = null): int
    {
        $revoked = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
            $revoked = \Illuminate\Support\Facades\DB::table('sessions')
                ->where('user_id', $this->id)
                ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
                ->delete();
        }
        $this->forceFill(['remember_token' => null])->save();

        return $revoked;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'menu_preferences' => 'array',
        ];
    }
}
