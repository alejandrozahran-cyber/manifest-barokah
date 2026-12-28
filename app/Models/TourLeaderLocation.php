<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sharelock live tour leader: posisi terakhir per tour leader
 * per trip. Hanya tampil di peta pantau (Pak Rizal + Teh Syifa)
 * selama sharing aktif; berhenti berbagi menyembunyikannya.
 */
class TourLeaderLocation extends Model
{
    protected $fillable = [
        'user_id', 'trip_id', 'latitude', 'longitude',
        'accuracy', 'sharing', 'recorded_at',
    ];

    protected $casts = [
        'sharing' => 'boolean',
        'recorded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class)->withTrashed();
    }

    public function mapsUrl(): string
    {
        return 'https://www.google.com/maps?q='.$this->latitude.','.$this->longitude;
    }

    /** Posisi dianggap basi bila tidak ada kabar > 10 menit. */
    public function isStale(): bool
    {
        return ! $this->recorded_at
            || $this->recorded_at->lt(now()->subMinutes(10));
    }
}
