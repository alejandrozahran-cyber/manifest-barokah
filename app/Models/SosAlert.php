<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tombol SOS bahaya dari tour leader di lapangan. */
class SosAlert extends Model
{
    protected $fillable = [
        'user_id', 'trip_id', 'latitude', 'longitude', 'accuracy',
        'message', 'status', 'acknowledged_by', 'acknowledged_at',
        'resolved_at', 'location_recorded_at', 'location_source', 'event_version',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy' => 'float',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
        'location_recorded_at' => 'datetime',
        'event_version' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class)->withTrashed();
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function isActive(): bool
    {
        return $this->status !== 'selesai';
    }

    /** SOS creation time is not the age of the displayed coordinate. */
    public function locationMetadata(): array
    {
        $hasFix = $this->latitude !== null && $this->longitude !== null;
        $source = ! $hasFix ? 'unavailable' : ($this->location_source ?? 'legacy_unknown');
        $fix = $this->location_recorded_at;
        $age = $fix ? (int) max(0, $fix->diffInSeconds(now(), false)) : null;
        $stale = ! $hasFix || $source !== 'gps' || $age === null || $age > TourLeaderLocation::MAX_FIX_AGE_SECONDS;
        $label = match ($source) {
            'gps' => $stale ? 'Lokasi GPS lama — verifikasi posisi' : 'Lokasi GPS terakhir',
            'last_known' => 'Lokasi terakhir yang diketahui — belum tentu posisi saat ini',
            'last_known_server_received' => 'Lokasi terakhir — waktu GPS tidak diketahui',
            'server_received', 'legacy_unknown' => 'Koordinat tersedia, waktu GPS tidak diketahui',
            default => 'Lokasi GPS belum tersedia',
        };

        return [
            'location_source' => $source,
            'location_recorded_at' => $fix?->toIso8601String(),
            'location_age_seconds' => $age,
            'location_stale' => $stale,
            'location_label' => $label,
            'event_version' => (int) ($this->event_version ?? 1),
        ];
    }

    public function mapsUrl(): ?string
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return 'https://www.google.com/maps?q='.$this->latitude.','.$this->longitude;
    }
}
