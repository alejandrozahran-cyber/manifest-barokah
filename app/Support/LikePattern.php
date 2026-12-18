<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Pencarian LIKE yang aman: %, _ dan \ dari kata kunci pengguna
 * diperlakukan sebagai karakter biasa, bukan wildcard.
 * Klausa ESCAPE eksplisit supaya sama di MySQL dan SQLite
 * (SQLite tidak punya karakter escape bawaan).
 */
class LikePattern
{
    public static function contains(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }

    /** Escape karakter khusus LIKE (%, _, \\) tanpa wildcard tambahan. */
    public static function escape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    /**
     * WHERE kolom LIKE pola dengan ESCAPE eksplisit. Pola disusun
     * pemanggil dari escape() + wildcard yang disengaja (mis. prefix.'%').
     * Nama kolom hanya boleh konstanta dari kode, bukan input pengguna.
     */
    public static function whereLike(Builder $query, string $column, string $pattern): Builder
    {
        return $query->whereRaw($column.' like ? escape ?', [$pattern, '\\']);
    }

    /**
     * Tambahkan grup (kolom1 LIKE ? OR kolom2 LIKE ?) dengan escape.
     * Nama kolom hanya boleh konstanta dari kode, bukan input pengguna.
     *
     * @param  string[]  $columns
     */
    public static function search(Builder $query, array $columns, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '' || $columns === []) {
            return $query;
        }
        $like = self::contains($search);

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $i => $column) {
                $method = $i === 0 ? 'whereRaw' : 'orWhereRaw';
                $q->{$method}($column.' like ? escape ?', [$like, '\\']);
            }
        });
    }
}
