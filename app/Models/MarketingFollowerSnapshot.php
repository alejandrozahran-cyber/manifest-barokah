<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Snapshot total follower satu platform pada satu tanggal (diisi manual admin dari insight platform). */
class MarketingFollowerSnapshot extends Model
{
    protected $fillable = ['platform', 'followers', 'recorded_at'];

    protected $casts = ['followers' => 'integer', 'recorded_at' => 'date'];

    // DATE columns should contain a calendar date on both SQLite and
    // MySQL. Eloquent's default date cast writes a timestamp on SQLite.
    public function setRecordedAtAttribute($value): void
    {
        $this->attributes['recorded_at'] = $this->asDateTime($value)->toDateString();
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform,
            'followers' => (int) $this->followers,
            'recorded_at' => $this->recorded_at?->toDateString(),
        ];
    }

    /** Snapshot terbaru per platform, untuk laporan marketing. */
    public static function latestPerPlatform(?string $until = null): array
    {
        if (! Schema::hasTable('marketing_follower_snapshots')) {
            return [];
        }

        return static::query()
            ->when($until, fn ($q) => $q->whereDate('recorded_at', '<=', $until))
            ->orderByDesc('recorded_at')->orderByDesc('id')
            ->get()
            ->unique('platform')
            ->map(fn (self $s) => $s->toApiArray())
            ->values()->all();
    }
}
