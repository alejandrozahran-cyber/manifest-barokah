<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ContentIdea extends Model
{
    protected $fillable = [
        'title', 'type', 'category', 'description', 'audio_name', 'source_url', 'status',
    ];

    public const TYPES = ['ide' => 'Ide Konten', 'hook' => 'Hook', 'audio' => 'Audio Trending'];

    public const STATUSES = ['baru' => 'Baru', 'dipakai' => 'Sudah Dipakai', 'arsip' => 'Arsip'];

    public const CATEGORIES = [
        'Open Trip', 'Dokumentasi Trip', 'Relatable / Lucu', 'Edukasi Wisata',
        'Promo', 'Company Outing / Gathering', 'Study Tour', 'Sewa Bus', 'Lainnya',
    ];

    public function contentItems(): HasMany
    {
        return $this->hasMany(ContentItem::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /**
     * Ubah bank ide/hook/audio ini jadi item kalender konten (draft).
     * Hook masuk ke awal script, audio dicatat di catatan konten.
     */
    public function convertToContentItem(array $overrides = []): ContentItem
    {
        // Anti-duplikat: ide yang sudah dipakai mengembalikan item
        // hasil convert pertama (klik dobel/retry tidak membuat
        // konten kembar). Baris ide dikunci selama convert.
        return DB::transaction(function () use ($overrides) {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $existing = $locked->contentItems()->oldest('id')->first();
            if ($locked->status === 'dipakai' && $existing) {
                return $existing;
            }
            $item = ContentItem::create(array_merge([
                'title' => $this->title,
                'platform' => 'Instagram',
                'idea' => $this->type === 'ide' ? $this->description : null,
                'script' => $this->type === 'hook' ? $this->description : null,
                'notes' => $this->type === 'audio'
                    ? 'Audio trending: '.trim(($this->audio_name ?: $this->title).' '.($this->source_url ?? ''))
                    : null,
                'status' => 'draft',
                'content_idea_id' => $this->id,
            ], $overrides, ['content_idea_id' => $locked->id]));

            $locked->update(['status' => 'dipakai']);
            $this->status = 'dipakai';

            return $item;
        });
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type,
            'type_label' => $this->typeLabel(),
            'category' => $this->category,
            'description' => $this->description,
            'audio_name' => $this->audio_name,
            'source_url' => $this->source_url,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
        ];
    }
}
