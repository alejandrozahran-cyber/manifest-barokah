<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token FCM satu perangkat aplikasi Flutter milik satu user.
 * Dipakai FcmService untuk push SOS; token yang ditolak FCM
 * sebagai UNREGISTERED dihapus otomatis oleh service.
 */
class DeviceToken extends Model
{
    protected $fillable = [
        'user_id', 'token', 'platform', 'app_version', 'last_seen_at',
    ];

    protected $hidden = ['token'];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
