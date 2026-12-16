<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Backup database Barokah Manifest.
 *
 * - SQLite file: snapshot konsisten via VACUUM INTO.
 * - Selain itu (termasuk :memory:): JSON berisi tabel-tabel penting.
 *   Password user, remember_token, dan token API TIDAK ikut dibackup.
 * - Setiap backup disertai file .sha256 (checksum) dan .meta.json
 *   (metadata: waktu, format, jumlah baris per tabel, checksum).
 * - Error tidak ditelan: dicatat ke log lalu dilempar ke pemanggil
 *   supaya admin melihat kegagalan, bukan mengira backup berhasil.
 * - Retensi: 12 backup terakhir (beserta file pendampingnya).
 *
 * Batas jujur: file backup TIDAK terenkripsi (format dipertahankan
 * supaya tetap bisa dibuka/dipulihkan manual). Isinya data peserta
 * dan pengaturan rekening — simpan unduhan di tempat aman.
 */
class DatabaseBackup
{
    /** Tabel penting untuk backup JSON: tabel => kolom yang dikecualikan. */
    public const TABLES = [
        'users' => ['password', 'remember_token'],
        'trips' => [],
        'participants' => [],
        'payments' => [],
        'participant_histories' => [],
        'participant_notes' => [],
        'admin_notifications' => [],
        'invoice_settings' => [],
        'invoice_signers' => [],
        'seat_maps' => [],
        'seat_assignments' => [],
        'content_items' => [],
        'content_ideas' => [],
        'marketing_monthly_stats' => [],
        'audit_logs' => [],
    ];

    public static function directory(): string
    {
        return storage_path('app/backups');
    }

    public static function create(): string
    {
        try {
            File::ensureDirectoryExists(self::directory());
            $stamp = now()->format('Ymd-His').'-'.Str::lower(Str::random(6));
            $conn = config('database.default');
            $dbPath = config("database.connections.$conn.database");
            $meta = [
                'app' => 'Barokah Manifest',
                'created_at' => now()->toIso8601String(),
                'warning' => 'Backup tidak terenkripsi dan berisi data peserta; simpan di tempat aman. Password user dan token API tidak ikut dibackup.',
            ];

            if ($conn === 'sqlite' && $dbPath && $dbPath !== ':memory:' && File::exists($dbPath)) {
                $target = self::directory()."/barokah-manifest-$stamp.sqlite";
                // VACUUM INTO = snapshot konsisten walau DB sedang dipakai.
                DB::statement("VACUUM INTO '".str_replace("'", "''", $target)."'");
                $meta['format'] = 'sqlite';
                $meta['note'] = 'Snapshot SQLite utuh (termasuk hash password di dalam file DB); perlakukan seperti file rahasia.';
            } else {
                $target = self::directory()."/barokah-manifest-$stamp.json";
                [$data, $counts, $skipped] = self::exportTables();
                $meta['format'] = 'json';
                $meta['tables'] = $counts;
                $meta['skipped_tables'] = $skipped;
                File::put($target, json_encode(
                    ['app' => 'Barokah Manifest', 'created_at' => $meta['created_at'], 'data' => $data],
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                ));
            }

            $checksum = hash_file('sha256', $target);
            $meta['file'] = basename($target);
            $meta['sha256'] = $checksum;
            $meta['size'] = File::size($target);
            File::put($target.'.sha256', $checksum.'  '.basename($target)."\n");
            File::put($target.'.meta.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            self::prune();

            return $target;
        } catch (\Throwable $e) {
            Log::error('Backup database gagal: '.$e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }

    /**
     * Ekspor tabel penting. Tabel yang belum ada (instalasi lama)
     * dicatat sebagai skipped; error query sungguhan dilempar.
     *
     * @return array{0: array, 1: array<string,int>, 2: string[]}
     */
    public static function exportTables(): array
    {
        $data = [];
        $counts = [];
        $skipped = [];
        foreach (self::TABLES as $table => $exclude) {
            if (! Schema::hasTable($table)) {
                $skipped[] = $table;
                continue;
            }
            $columns = array_values(array_diff(Schema::getColumnListing($table), $exclude));
            $rows = DB::table($table)->select($columns)->get();
            $data[$table] = $rows;
            $counts[$table] = $rows->count();
        }

        return [$data, $counts, $skipped];
    }

    /** Verifikasi checksum file backup terhadap file .sha256 pendamping. */
    public static function verify(string $path): ?bool
    {
        if (! is_file($path) || ! is_file($path.'.sha256')) {
            return null; // backup lama tanpa checksum
        }
        $expected = trim(explode(' ', trim(File::get($path.'.sha256')))[0] ?? '');

        return $expected !== '' && hash_equals($expected, hash_file('sha256', $path));
    }

    public static function prune(int $keep = 12): void
    {
        if (! File::exists(self::directory())) {
            return;
        }
        $backups = collect(File::files(self::directory()))
            ->reject(fn ($f) => str_ends_with($f->getFilename(), '.sha256')
                || str_ends_with($f->getFilename(), '.meta.json'))
            ->sortByDesc(fn ($f) => $f->getMTime())->values();
        foreach ($backups->slice($keep) as $f) {
            File::delete([$f->getPathname(), $f->getPathname().'.sha256', $f->getPathname().'.meta.json']);
        }
    }

    public static function list(): array
    {
        if (! File::exists(self::directory())) {
            return [];
        }

        return collect(File::files(self::directory()))
            ->reject(fn ($f) => str_ends_with($f->getFilename(), '.sha256')
                || str_ends_with($f->getFilename(), '.meta.json'))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->map(function ($f) {
                $meta = null;
                if (is_file($f->getPathname().'.meta.json')) {
                    $meta = json_decode(File::get($f->getPathname().'.meta.json'), true);
                }

                return [
                    'name' => $f->getFilename(),
                    'size' => $f->getSize(),
                    'modified' => date('d M Y H:i', $f->getMTime()),
                    'sha256' => $meta['sha256'] ?? null,
                    'format' => $meta['format'] ?? pathinfo($f->getFilename(), PATHINFO_EXTENSION),
                ];
            })->values()->all();
    }
}
