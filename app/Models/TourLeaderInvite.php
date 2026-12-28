<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Kode undangan sekali pakai untuk tour leader membuat akunnya
 * sendiri (nama + username + password, tanpa email). Admin
 * (owner/operasional) hanya membuat kodenya di Pantau lalu
 * menyampaikannya langsung ke tour leader; akun tidak
 * di-generate dari akun admin/orang lain, dan tiap tour leader
 * punya akun sendiri-sendiri. Kode asli tidak pernah disimpan,
 * hanya hash-nya.
 */
class TourLeaderInvite extends Model
{
    protected $fillable = [
        'code_hash', 'created_by', 'expires_at', 'used_at', 'used_by',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public static function ready(): bool
    {
        return Schema::hasTable('tour_leader_invites');
    }

    /** Buat kode baru; kode asli hanya dikembalikan sekali ini. */
    public static function issue(int $createdBy, int $validDays = 7): array
    {
        $code = 'TL-'.Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        $invite = static::create([
            'code_hash' => static::hashCode($code),
            'created_by' => $createdBy,
            'expires_at' => now()->addDays($validDays),
        ]);

        return [$invite, $code];
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', strtoupper(trim($code)));
    }

    /** Undangan yang masih bisa dipakai untuk kode ini, atau null. */
    public static function usableFor(string $code): ?static
    {
        if (! static::ready() || trim($code) === '') {
            return null;
        }

        return static::where('code_hash', static::hashCode($code))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }
}
