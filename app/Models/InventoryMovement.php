<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat stok masuk/keluar/penyesuaian inventory. */
class InventoryMovement extends Model
{
    protected $fillable = [
        'inventory_item_id', 'type', 'qty', 'stock_after', 'note', 'created_by',
    ];

    protected $casts = ['qty' => 'decimal:2', 'stock_after' => 'decimal:2'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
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
        $qty = (float) $this->qty;
        $after = (float) $this->stock_after;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'qty' => floor($qty) === $qty ? (int) $qty : $qty,
            'stock_after' => floor($after) === $after ? (int) $after : $after,
            'note' => $this->note,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
