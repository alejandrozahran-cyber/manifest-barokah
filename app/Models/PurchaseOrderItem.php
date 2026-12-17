<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris item purchase order: amount = qty x rate. */
class PurchaseOrderItem extends Model
{
    protected $fillable = ['purchase_order_id', 'inventory_item_id', 'description', 'qty', 'rate', 'amount', 'sort_order'];

    protected $casts = [
        'qty' => 'decimal:2', 'rate' => 'integer',
        'amount' => 'integer', 'sort_order' => 'integer',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function qtyValue(): int|float
    {
        $hundredths = ManualInvoiceItem::qtyHundredths((string) $this->qty);

        return $hundredths % 100 === 0 ? intdiv($hundredths, 100) : $hundredths / 100;
    }

    public function toApiArray(): array
    {
        return [
            'description' => $this->description,
            'qty' => $this->qtyValue(),
            'rate' => (int) $this->rate,
            'amount' => (int) $this->amount,
            'inventory_item_id' => $this->inventory_item_id,
        ];
    }
}
