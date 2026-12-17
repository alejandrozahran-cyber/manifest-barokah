<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Inventory/stok ala InvoiceTemple: item, stok, stok menipis. */
class InventoryItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'sku', 'unit', 'stock', 'min_stock',
        'purchase_price', 'selling_price', 'notes',
    ];

    protected $casts = [
        'stock' => 'decimal:2', 'min_stock' => 'decimal:2',
        'purchase_price' => 'integer', 'selling_price' => 'integer',
    ];

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)->latest('id');
    }

    public function stockValue(): int|float
    {
        $hundredths = ManualInvoiceItem::qtyHundredths((string) $this->stock);

        return $hundredths % 100 === 0 ? intdiv($hundredths, 100) : $hundredths / 100;
    }

    public function minStockValue(): int|float
    {
        $hundredths = ManualInvoiceItem::qtyHundredths((string) $this->min_stock);

        return $hundredths % 100 === 0 ? intdiv($hundredths, 100) : $hundredths / 100;
    }

    public function lowStock(): bool
    {
        return ManualInvoiceItem::qtyHundredths((string) $this->stock)
            <= ManualInvoiceItem::qtyHundredths((string) $this->min_stock);
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return LikePattern::search($query, ['name', 'sku'], $search);
    }

    public function toApiArray(bool $withMovements = true, int $movementLimit = 50): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'unit' => $this->unit,
            'stock' => $this->stockValue(),
            'min_stock' => $this->minStockValue(),
            'purchase_price' => (int) $this->purchase_price,
            'selling_price' => (int) $this->selling_price,
            'low_stock' => $this->lowStock(),
            'notes' => $this->notes,
            'movements_count' => $this->movements_count ?? null,
            'movements' => [],
        ];
        if ($withMovements) {
            // Riwayat dibatasi: daftar inventory tidak boleh memuat
            // seluruh mutasi sepanjang masa untuk setiap item.
            $movements = $this->relationLoaded('movements')
                ? $this->movements->take(max(1, $movementLimit))
                : $this->movements()->limit(max(1, $movementLimit))->get();
            $data['movements'] = $movements
                ->map(fn (InventoryMovement $m) => $m->toApiArray())->values()->all();
        }

        return $data;
    }
}
