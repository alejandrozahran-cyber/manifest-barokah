<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Snapshot total follower satu platform pada satu tanggal (diisi manual admin dari insight platform). */
class MarketingFollowerSnapshot extends Model
{
    protected $fillable = ['platform', 'followers', 'recorded_at'];

    protected $casts = ['followers' => 'integer', 'recorded_at' => 'date'];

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
    public static function latestPerPlatform(?string $month = null): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('marketing_follower_snapshots')) {
            return [];
        }

        return static::query()
            ->when($month, fn ($q) => $q->where('recorded_at', '<',
                \Illuminate\Support\Carbon::parse($month.'-01')->addMonth()->toDateString()))
            ->orderByDesc('recorded_at')->orderByDesc('id')
            ->get()
            ->unique('platform')
            ->map(fn (self $s) => $s->toApiArray())
            ->values()->all();
    }
}
