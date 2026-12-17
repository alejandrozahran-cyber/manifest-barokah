<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris item invoice Advance: amount = qty x rate. */
class ManualInvoiceItem extends Model
{
    protected $fillable = [
        'manual_invoice_id', 'description', 'qty', 'rate', 'amount', 'sort_order',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'rate' => 'integer',
        'amount' => 'integer',
        'sort_order' => 'integer',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ManualInvoice::class, 'manual_invoice_id');
    }

    /** amount = qty x rate, dibulatkan ke rupiah penuh. */
    public static function amountFor(float|int|string $qty, int $rate): int
    {
        return (int) round(((float) $qty) * $rate);
    }

    /** qty untuk JSON/tampilan: bilangan bulat bila utuh, desimal bila tidak. */
    public function qtyValue(): int|float
    {
        $qty = (float) $this->qty;

        return floor($qty) === $qty ? (int) $qty : $qty;
    }
}
