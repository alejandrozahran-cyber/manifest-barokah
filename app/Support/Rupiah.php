<?php

namespace App\Support;

class Rupiah
{
    public static function format(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * Kanoniskan hanya format rupiah yang tidak ambigu, tanpa float.
     * Sufiks desimal nol maksimal dua digit; 50,000 ambigu dan ditolak.
     * Input lain tetap utuh agar validator integer/min/max menolaknya.
     */
    public static function canonicalInput(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $text = preg_replace('/^Rp\.?\s*/i', '', trim($value));
        if (! preg_match('/\A(\d{1,3}(?:\.\d{3})+|\d+)(?:,0{1,2})?\z/D', $text, $match)) {
            return $value;
        }

        $digits = ltrim(str_replace('.', '', $match[1]), '0');

        return $digits === '' ? '0' : $digits;
    }

    /**
     * Qty/desimal tampil koma Indonesia tanpa nol ekor:
     * 10 -> "10", 100 -> "100", 10.50 -> "10,5", 0.25 -> "0,25".
     * Format 2 desimal dulu baru rtrim: rtrim langsung pada "10"
     * akan memakan nol bilangan bulatnya ("10" -> "1").
     */
    /** Terbilang rupiah untuk lembar invoice profesional. */
    public static function terbilang(int $amount): string
    {
        if ($amount === 0) {
            return 'Nol Rupiah';
        }
        $prefix = $amount < 0 ? 'Minus ' : '';
        $words = trim(self::spell(abs($amount)));

        return $prefix.ucfirst($words).' Rupiah';
    }

    private static function spell(int $n): string
    {
        $units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        if ($n < 12) {
            return $units[$n];
        }
        if ($n < 20) {
            return self::spell($n - 10).' belas';
        }
        if ($n < 100) {
            return trim(self::spell(intdiv($n, 10)).' puluh '.self::spell($n % 10));
        }
        if ($n < 200) {
            return trim('seratus '.self::spell($n - 100));
        }
        if ($n < 1000) {
            return trim(self::spell(intdiv($n, 100)).' ratus '.self::spell($n % 100));
        }
        if ($n < 2000) {
            return trim('seribu '.self::spell($n - 1000));
        }
        foreach ([1000000000000 => 'triliun', 1000000000 => 'miliar', 1000000 => 'juta', 1000 => 'ribu'] as $div => $label) {
            if ($n >= $div) {
                return trim(self::spell(intdiv($n, $div)).' '.$label.' '.self::spell($n % $div));
            }
        }

        return '';
    }

    public static function formatQty(int|float|string $qty): string
    {
        $text = number_format((float) str_replace(',', '.', (string) $qty), 2, ',', '');

        return rtrim(rtrim($text, '0'), ',');
    }
}
