<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class ContentItem extends Model
{
    protected $fillable = [
        'title', 'platform', 'format', 'idea', 'script', 'caption', 'status',
        'scheduled_at', 'posted_at', 'post_url',
        'views', 'likes', 'comments', 'shares', 'saves', 'new_followers',
        'notes', 'content_idea_id',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'posted_at' => 'datetime',
        'views' => 'integer', 'likes' => 'integer', 'comments' => 'integer',
        'shares' => 'integer', 'saves' => 'integer', 'new_followers' => 'integer',
    ];

    public const PLATFORMS = ['Instagram', 'TikTok', 'Facebook', 'YouTube'];

    public const FORMATS = ['Reels', 'Carousel', 'Story', 'Foto', 'Video', 'Live'];

    public const STATUSES = ['draft' => 'Draft', 'scheduled' => 'Terjadwal', 'posted' => 'Terposting'];

    /** Target KPI konten per bulan (jobdesk digital marketing). */
    public const KPI_MIN = 20;

    public const KPI_MAX = 25;

    public function ideaSource(): BelongsTo
    {
        return $this->belongsTo(ContentIdea::class, 'content_idea_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function engagement(): int
    {
        return $this->likes + $this->comments + $this->shares + $this->saves;
    }

    /** Tanggal yang dipakai kalender: jadwal posting, atau tanggal terposting. */
    public function calendarDate(): ?Carbon
    {
        return $this->scheduled_at ?? $this->posted_at;
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'posted'
            && $this->scheduled_at !== null
            && $this->scheduled_at->isPast()
            && ! $this->scheduled_at->isToday();
    }

    public function isDueToday(): bool
    {
        return $this->status !== 'posted'
            && $this->scheduled_at !== null
            && $this->scheduled_at->isToday();
    }

    /** Konten bulan tertentu (YYYY-MM) menurut jadwal/terposting. */
    public function scopeForMonth(Builder $query, string $month): Builder
    {
        [$year, $mon] = array_map('intval', explode('-', $month));
        $start = Carbon::create($year, $mon, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return $query->where(function (Builder $q) use ($start, $end) {
            $q->whereBetween('scheduled_at', [$start, $end])
                ->orWhere(function (Builder $q2) use ($start, $end) {
                    $q2->whereNull('scheduled_at')->whereBetween('posted_at', [$start, $end]);
                });
        });
    }

    /** Terposting pada bulan tertentu (YYYY-MM) — dasar hitung KPI & laporan. */
    public function scopePostedInMonth(Builder $query, string $month): Builder
    {
        [$year, $mon] = array_map('intval', explode('-', $month));
        $start = Carbon::create($year, $mon, 1)->startOfMonth();

        return $query->where('status', 'posted')
            ->whereBetween('posted_at', [$start, $start->copy()->endOfMonth()])
            // Terposting bertanggal masa depan (salah ketik) belum dihitung KPI.
            ->where('posted_at', '<=', now());
    }

    /** Pengingat: jadwal hari ini (belum terposting). */
    public function scopeDueToday(Builder $query): Builder
    {
        return $query->where('status', '!=', 'posted')
            ->whereDate('scheduled_at', today())
            ->orderBy('scheduled_at');
    }

    /** Pengingat: jadwal sudah lewat tapi belum terposting. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', '!=', 'posted')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', today()->startOfDay())
            ->orderBy('scheduled_at');
    }

    /** Progres KPI konten bulan ini dari target 20–25. */
    public static function kpiProgress(?string $month = null): array
    {
        $month ??= now()->format('Y-m');
        $posted = static::postedInMonth($month)->count();
        $planned = static::forMonth($month)->whereIn('status', ['scheduled', 'posted'])->count();

        return [
            'month' => $month,
            'posted' => $posted,
            'planned' => $planned,
            'target_min' => self::KPI_MIN,
            'target_max' => self::KPI_MAX,
            'percent_of_min' => min(100, (int) round($posted / self::KPI_MIN * 100)),
            'remaining_to_min' => max(0, self::KPI_MIN - $posted),
        ];
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'platform' => $this->platform,
            'format' => $this->format,
            'idea' => $this->idea,
            'script' => $this->script,
            'caption' => $this->caption,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'post_url' => $this->post_url,
            'views' => $this->views,
            'likes' => $this->likes,
            'comments' => $this->comments,
            'shares' => $this->shares,
            'saves' => $this->saves,
            'engagement' => $this->engagement(),
            'new_followers' => $this->new_followers,
            'notes' => $this->notes,
            'content_idea_id' => $this->content_idea_id,
            'is_due_today' => $this->isDueToday(),
            'is_overdue' => $this->isOverdue(),
        ];
    }
}
