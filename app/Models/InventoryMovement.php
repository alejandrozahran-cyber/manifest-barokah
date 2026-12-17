<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat stok masuk/keluar/penyesuaian inventory. */
class InventoryMovement extends Model
{
    protected $fillable = [
        'inventory_item_id', 'purchase_order_id', 'type', 'qty', 'stock_after', 'note', 'created_by',
    ];

    protected $casts = ['qty' => 'decimal:2', 'stock_after' => 'decimal:2'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'in' => 'Stok Masuk',
            'out' => 'Stok Keluar',
            default => 'Penyesuaian',
        };
    }

    public function toApiArray(): array
    {
        $qty = ManualInvoiceItem::qtyHundredths((string) $this->qty);
        $after = ManualInvoiceItem::qtyHundredths((string) $this->stock_after);

        return [
            'id' => $this->id,
            'type' => $this->type,
            'qty' => $qty % 100 === 0 ? intdiv($qty, 100) : $qty / 100,
            'stock_after' => $after % 100 === 0 ? intdiv($after, 100) : $after / 100,
            'note' => $this->note,
            'created_by' => $this->created_by,
            'purchase_order_id' => $this->purchase_order_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
