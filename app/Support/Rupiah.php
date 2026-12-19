<?php

namespace App\Support;

class Rupiah
{
    public static function format(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * Qty/desimal tampil koma Indonesia tanpa nol ekor:
     * 10 -> "10", 100 -> "100", 10.50 -> "10,5", 0.25 -> "0,25".
     * Format 2 desimal dulu baru rtrim: rtrim langsung pada "10"
     * akan memakan nol bilangan bulatnya ("10" -> "1").
     */
    public static function formatQty(int|float|string $qty): string
    {
        $text = number_format((float) str_replace(',', '.', (string) $qty), 2, ',', '');

        return rtrim(rtrim($text, '0'), ',');
    }
}
