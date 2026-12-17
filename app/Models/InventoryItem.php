<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        $stock = (float) $this->stock;

        return floor($stock) === $stock ? (int) $stock : $stock;
    }

    public function minStockValue(): int|float
    {
        $min = (float) $this->min_stock;

        return floor($min) === $min ? (int) $min : $min;
    }

    public function lowStock(): bool
    {
        return (float) $this->stock <= (float) $this->min_stock;
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }
        $like = '%'.$search.'%';

        return $query->where(fn (Builder $q) => $q
            ->where('name', 'like', $like)->orWhere('sku', 'like', $like));
    }

    public function toApiArray(bool $withMovements = true): array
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
            'movements' => [],
        ];
        if ($withMovements) {
            $this->loadMissing('movements');
            $data['movements'] = $this->movements
                ->map(fn (InventoryMovement $m) => $m->toApiArray())->values()->all();
        }

        return $data;
    }
}
