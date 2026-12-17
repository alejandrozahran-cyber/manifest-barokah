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

    /**
     * Qty dalam per-seratus (qty kolom decimal(12,2)): "1.29" -> 129.
     * Parsing string, bukan float, supaya 0.29 tidak menjadi
     * 0.289999... dan amount meleset satu rupiah.
     */
    public static function qtyHundredths(float|int|string $qty): int
    {
        if (is_float($qty)) {
            $qty = sprintf('%.2F', $qty);
        }
        $qty = trim((string) $qty);
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $qty, $m) !== 1) {
            throw new \InvalidArgumentException('Qty harus bilangan dengan maksimal 2 angka desimal.');
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /** Per-seratus -> string desimal 2 angka untuk kolom decimal. */
    public static function hundredthsToDecimal(int $hundredths): string
    {
        $sign = $hundredths < 0 ? '-' : '';
        $abs = abs($hundredths);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * amount = qty x rate, dibulatkan setengah ke atas ke rupiah
     * penuh, dengan aritmetika integer eksak (tanpa float).
     * Batas tervalidasi qty <= 1.000.000 dan rate <= 999.999.999.999
     * membuat hasil antara tetap di dalam integer 64-bit:
     * rate dipecah per sejuta sebelum dikalikan.
     */
    public static function amountFor(float|int|string $qty, int $rate): int
    {
        $qtyHundredths = self::qtyHundredths($qty);
        if ($qtyHundredths > 100_000_000 || $rate < 0 || $rate > 999_999_999_999) {
            throw new \OverflowException('Qty/rate melebihi batas aman perhitungan amount.');
        }
        $rateHigh = intdiv($rate, 1_000_000);
        $rateLow = $rate % 1_000_000;

        // qty/100 * (rateHigh*1.000.000 + rateLow)
        // = qtyHundredths*rateHigh*10.000 + qtyHundredths*rateLow/100
        return $qtyHundredths * $rateHigh * 10_000
            + intdiv($qtyHundredths * $rateLow + 50, 100);
    }

    /** qty untuk JSON/tampilan: bilangan bulat bila utuh, desimal bila tidak. */
    public function qtyValue(): int|float
    {
        $hundredths = self::qtyHundredths((string) $this->qty);

        return $hundredths % 100 === 0 ? intdiv($hundredths, 100) : $hundredths / 100;
    }
}
