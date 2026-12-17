<?php

namespace App\Support;

use Illuminate\Database\QueryException;

/**
 * Nomor dokumen acak tetap bisa tabrakan saat dua request membuat
 * dokumen bersamaan: pengecekan "belum dipakai" di model tidak
 * atomik dengan INSERT. Unique index adalah penjaga terakhir;
 * tabrakan di kolom nomor dokumen dicoba ulang dengan nomor baru
 * (bukan 500), sedangkan pelanggaran unik lain tetap dilempar.
 */
class DocumentNumbers
{
    public static function retry(callable $operation, string $column, int $attempts = 5): mixed
    {
        $last = null;
        for ($attempt = 1; $attempt <= max(1, $attempts); $attempt++) {
            try {
                return $operation();
            } catch (QueryException $e) {
                if (! self::isUniqueViolation($e, $column)) {
                    throw $e;
                }
                $last = $e;
            }
        }

        throw $last;
    }

    public static function isUniqueViolation(QueryException $e, string $column): bool
    {
        $message = $e->getMessage();
        if (! str_contains($message, $column)) {
            return false;
        }
        $sqlState = (string) ($e->errorInfo[0] ?? '');

        return $sqlState === '23000'
            || stripos($message, 'unique') !== false
            || stripos($message, 'duplicate') !== false;
    }
}
