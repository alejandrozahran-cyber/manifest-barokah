<?php

namespace App\Models;

use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/**
 * Purchase Order ke vendor ala InvoiceTemple: status
 * draft/sent/received; convert jadi purchase record
 * (status received + converted_at, stok inventory bertambah
 * untuk item yang terhubung). Rumus sama dengan invoice:
 * amount = qty x rate, subtotal, discount, tax, total,
 * sisa = total - paid.
 */
class PurchaseOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'po_no', 'vendor_name', 'vendor_whatsapp', 'category',
        'order_date', 'expected_date', 'subtotal',
        'discount_percent', 'discount_amount', 'tax_percent', 'tax_amount',
        'total', 'paid_amount', 'paid_date', 'status', 'converted_at',
        'notes', 'issued_by',
    ];

    protected $casts = [
        'order_date' => 'date', 'expected_date' => 'date',
        'paid_date' => 'date', 'converted_at' => 'datetime',
        'subtotal' => 'integer', 'discount_percent' => 'decimal:2',
        'discount_amount' => 'integer', 'tax_percent' => 'decimal:2',
        'tax_amount' => 'integer', 'total' => 'integer',
        'paid_amount' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (PurchaseOrder $po) {
            $po->po_no ??= static::generateNo();
            $po->order_date ??= now()->toDateString();
            $po->status ??= 'draft';
        });
        static::saving(function (PurchaseOrder $po) {
            if ((int) $po->paid_amount > (int) $po->total) {
                throw ValidationException::withMessages([
                    'paid' => 'Jumlah dibayar tidak boleh melebihi total purchase order.',
                ]);
            }
        });
    }

    public static function generateNo(): string
    {
        do {
            $candidate = 'PO-'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('po_no', $candidate)->exists());

        return $candidate;
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function paid(): int
    {
        return (int) $this->paid_amount;
    }

    public function balanceDue(): int
    {
        return max(0, (int) $this->total - $this->paid());
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'sent' => 'Sent',
            'received' => 'Received (Purchase Record)',
            default => 'Draft',
        };
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }
        $like = '%'.$search.'%';

        return $query->where(fn (Builder $q) => $q
            ->where('vendor_name', 'like', $like)
            ->orWhere('po_no', 'like', $like)
            ->orWhere('category', 'like', $like)
            ->orWhere('vendor_whatsapp', 'like', $like));
    }

    public function poText(): string
    {
        $this->loadMissing('items');
        $lines = [
            "Halo {$this->vendor_name},", '',
            '*PURCHASE ORDER*', 'Barokah Tour Indonesia',
            'PO No: '.$this->po_no,
            'Tanggal: '.($this->order_date?->translatedFormat('d F Y') ?? '-'),
        ];
        if ($this->expected_date) {
            $lines[] = 'Diharapkan tiba: '.$this->expected_date->translatedFormat('d F Y');
        }
        $lines[] = '';
        $lines[] = 'Rincian pesanan:';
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
        $lines[] = 'Total: '.Rupiah::format((int) $this->total);
        $lines[] = 'Sudah dibayar: '.Rupiah::format($this->paid());
        $lines[] = 'Sisa: '.Rupiah::format($this->balanceDue());
        if ($this->notes) {
            $lines[] = '';
            $lines[] = 'Catatan: '.$this->notes;
        }
        $lines[] = '';
        $lines[] = '— Barokah Tour Indonesia';

        return implode("\n", $lines);
    }

    public function poLink(): ?string
    {
        return Estimate::waLink($this->vendor_whatsapp, $this->poText());
    }

    public function toApiArray(): array
    {
        $this->loadMissing('items');

        return [
            'id' => $this->id,
            'po_no' => $this->po_no,
            'vendor_name' => $this->vendor_name,
            'vendor_whatsapp' => $this->vendor_whatsapp,
            'category' => $this->category,
            'order_date' => $this->order_date?->toDateString(),
            'expected_date' => $this->expected_date?->toDateString(),
            'items' => $this->items->map(fn (PurchaseOrderItem $i) => $i->toApiArray())->values()->all(),
            'subtotal' => (int) $this->subtotal,
            'discount_percent' => ManualInvoice::percentValue($this->discount_percent),
            'discount_amount' => (int) $this->discount_amount,
            'tax_percent' => ManualInvoice::percentValue($this->tax_percent),
            'tax_amount' => (int) $this->tax_amount,
            'total' => (int) $this->total,
            'paid' => $this->paid(),
            'paid_date' => $this->paid_date?->toDateString(),
            'balance_due' => $this->balanceDue(),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'converted_at' => $this->converted_at?->toIso8601String(),
            'notes' => $this->notes,
            'issued_by' => $this->issued_by,
            'po_text' => $this->poText(),
            'po_link' => $this->poLink(),
        ];
    }
}
