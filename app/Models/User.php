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

    public function isMarketing(): bool
    {
        return $this->role === self::ROLE_MARKETING;
    }

    public function isOperasional(): bool
    {
        return ! $this->isMarketing();
    }

    /** Beranda sesuai role: marketing tidak mendarat di Daftar Trip. */
    public function homeRouteName(): string
    {
        return $this->isMarketing() ? 'marketing.index' : 'trips.index';
    }

    public function roleLabel(): string
    {
        return $this->isMarketing() ? 'Digital Marketing' : 'Operasional';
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
        ];
    }
}
