<?php

namespace App\Support;

/**
 * Penulis CSV anti formula-injection: sel teks yang diawali
 * = + - @ tab/CR (termasuk setelah spasi) diberi prefix apostrof
 * supaya Excel/Sheets tidak menjalankannya sebagai rumus.
 * Nilai numerik asli tidak diubah.
 */
class Csv
{
    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }
        if (preg_match('/^[\s]*[=+\-@\t\r]/', $value) === 1) {
            return "'".$value;
        }
        // Nomor WA 08...: apostrof menjaga nol awal tidak dibuang Excel/Sheets.
        if (preg_match('/^0\d{8,14}$/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    /** @param resource $out */
    public static function put($out, array $row): void
    {
        fputcsv($out, array_map(fn ($v) => self::cell($v), $row));
    }
}
