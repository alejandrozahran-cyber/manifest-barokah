<?php

namespace App\Models;

use App\Support\LikePattern;
use App\Support\ManifestRules;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Estimate / penawaran ala InvoiceTemple: dibuat sebelum invoice,
 * status open/closed, satu klik convert jadi invoice Advance.
 * Rumus sama: amount = qty x rate, subtotal, discount dari
 * subtotal, tax setelah discount, total.
 */
class Estimate extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'estimate_no', 'client_name', 'client_whatsapp', 'category',
        'estimate_date', 'expiry_date', 'subtotal',
        'discount_percent', 'discount_amount', 'tax_percent', 'tax_amount',
        'total', 'status', 'converted_invoice_id', 'notes', 'issued_by',
        'signer_id', 'signer_name', 'signer_signature_path',
    ];

    protected $casts = [
        'estimate_date' => 'date', 'expiry_date' => 'date',
        'subtotal' => 'integer', 'discount_percent' => 'decimal:2',
        'discount_amount' => 'integer', 'tax_percent' => 'decimal:2',
        'tax_amount' => 'integer', 'total' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Estimate $estimate) {
            $estimate->estimate_no ??= static::generateNo();
            $estimate->estimate_date ??= now()->toDateString();
            $estimate->status ??= 'open';
        });
    }

    public static function generateNo(): string
    {
        do {
            $candidate = 'EST-'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('estimate_no', $candidate)->exists());

        return $candidate;
    }

    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function convertedInvoice(): BelongsTo
    {
        return $this->belongsTo(ManualInvoice::class, 'converted_invoice_id');
    }

    public function signerProfile(): BelongsTo
    {
        return $this->belongsTo(InvoiceSigner::class, 'signer_id');
    }

    public function statusLabel(): string
    {
        return $this->status === 'closed' ? 'Closed' : 'Open';
    }

    /**
     * Kedaluwarsa hanya bila tanggal berlaku sudah LEWAT dari hari
     * ini: expiry_date adalah tanggal (bukan jam), jadi hari
     * terakhirnya masih berlaku penuh. (isPast() pada cast date
     * = tengah malam hari itu, salah menandai kedaluwarsa sejak
     * pagi di hari terakhir.)
     */
    public function isExpired(): bool
    {
        return $this->expiry_date !== null
            && $this->expiry_date->toDateString() < now()->toDateString();
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return LikePattern::search($query,
            ['client_name', 'estimate_no', 'category', 'client_whatsapp'], $search);
    }

    public function estimateText(): string
    {
        $this->loadMissing('items');
        $lines = [
            "Halo Kak {$this->client_name}, terima kasih 🙏", '',
            '*ESTIMATE / PENAWARAN HARGA*', 'Barokah Tour Indonesia',
            'Estimate No: '.$this->estimate_no,
        ];
        if ($this->category) {
            $lines[] = 'Jenis layanan: '.$this->category;
        }
        $lines[] = 'Tanggal: '.($this->estimate_date?->translatedFormat('d F Y') ?? '-');
        if ($this->expiry_date) {
            $lines[] = 'Berlaku sampai: '.$this->expiry_date->translatedFormat('d F Y');
        }
        $lines[] = '';
        $lines[] = 'Rincian:';
        foreach ($this->items as $item) {
            $lines[] = '- '.$item->description.' — '.$item->qtyValue()
                .' x '.Rupiah::format((int) $item->rate)
                .' = '.Rupiah::format((int) $item->amount);
        }
        $lines[] = '';
        $lines[] = 'Subtotal: '.Rupiah::format((int) $this->subtotal);
        if ((int) $this->discount_amount > 0) {
            $lines[] = 'Diskon: -'.Rupiah::format((int) $this->discount_amount);
        }
        if ((int) $this->tax_amount > 0) {
            $lines[] = 'Pajak: '.Rupiah::format((int) $this->tax_amount);
        }
        $lines[] = 'Total penawaran: '.Rupiah::format((int) $this->total);
        if ($this->notes) {
            $lines[] = '';
            $lines[] = 'Catatan: '.$this->notes;
        }
        $lines[] = '';
        $lines[] = '— Barokah Tour Indonesia';
        $lines[] = 'Ingat Liburan, Ingat Barokah Tour Indonesia! Barokah Tour? Barokallah!';

        return implode("\n", $lines);
    }

    public function estimateLink(): ?string
    {
        return self::waLink($this->client_whatsapp, $this->estimateText());
    }

    public static function waLink(?string $number, string $text): ?string
    {
        // Dipakai estimate, receipt, dan PO. 0062... mentah dari
        // form/data lama -> 62..., 08... -> 628...
        $number = ManifestRules::whatsappInternational($number);
        if ($number === '') {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.urlencode($text);
    }

    public function toApiArray(): array
    {
        $this->loadMissing('items');

        return [
            'id' => $this->id,
            'estimate_no' => $this->estimate_no,
            'client_name' => $this->client_name,
            'client_whatsapp' => $this->client_whatsapp,
            'category' => $this->category,
            'estimate_date' => $this->estimate_date?->toDateString(),
            'expiry_date' => $this->expiry_date?->toDateString(),
            'items' => $this->items->map(fn (EstimateItem $i) => $i->toApiArray())->values()->all(),
            'subtotal' => (int) $this->subtotal,
            'discount_percent' => ManualInvoice::percentValue($this->discount_percent),
            'discount_amount' => (int) $this->discount_amount,
            'tax_percent' => ManualInvoice::percentValue($this->tax_percent),
            'tax_amount' => (int) $this->tax_amount,
            'total' => (int) $this->total,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'notes' => $this->notes,
            'issued_by' => $this->issued_by,
            'converted_invoice_id' => $this->converted_invoice_id,
            'signer_id' => $this->signer_id,
            'signer_name' => $this->signer_name,
            'estimate_text' => $this->estimateText(),
            'estimate_link' => $this->estimateLink(),
        ];
    }
}
