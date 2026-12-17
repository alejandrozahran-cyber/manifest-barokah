<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Backup Barokah Manifest — format JSON konsisten untuk semua
 * instalasi (SQLite/MySQL sama):
 * - tabel penting (password user, remember_token, token API TIDAK
 *   ikut; restore mempertahankan password user yang sudah ada);
 * - file foto trip + gambar TTD penanda tangan ikut (base64);
 * - terenkripsi AES-256-GCM dengan kunci turunan APP_KEY bila
 *   APP_KEY tersedia (tanpa sandi baru). Tanpa APP_KEY backup
 *   disimpan polos dan metadata menandainya jujur (encrypted=false);
 * - checksum SHA-256 + metadata pendamping; retensi 12 terakhir;
 * - restore terprogram: DatabaseBackup::restore() / perintah
 *   `php artisan backup:restore` (verifikasi checksum, dekripsi,
 *   transaksi, file ditulis kembali).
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
        'manual_invoices' => [],
        'manual_invoice_items' => [],
        'estimates' => [],
        'estimate_items' => [],
        'purchase_orders' => [],
        'purchase_order_items' => [],
        'inventory_items' => [],
        'inventory_movements' => [],
        'receipts' => [],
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
            [$data, $counts, $skipped] = self::exportTables();
            $files = self::collectFiles($data);
            $payload = [
                'app' => 'Barokah Manifest',
                'format' => 'json',
                'created_at' => now()->toIso8601String(),
                'data' => $data,
                'files' => $files,
            ];
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new \RuntimeException('Gagal mengenkode backup JSON.');
            }

            $encrypted = self::encryptionKey() !== null;
            if ($encrypted) {
                $target = self::directory()."/barokah-manifest-$stamp.json.enc";
                File::put($target, self::encrypt($json));
            } else {
                $target = self::directory()."/barokah-manifest-$stamp.json";
                File::put($target, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }

            $checksum = hash_file('sha256', $target);
            $meta = [
                'app' => 'Barokah Manifest',
                'created_at' => $payload['created_at'],
                'format' => 'json',
                'encrypted' => $encrypted,
                'encryption' => $encrypted ? 'AES-256-GCM (kunci turunan APP_KEY)' : null,
                'warning' => $encrypted
                    ? 'Backup terenkripsi dengan APP_KEY aplikasi ini; restore lewat aplikasi yang sama (backup:restore). Password user dan token API tidak ikut dibackup.'
                    : 'Backup TIDAK terenkripsi (APP_KEY tidak tersedia) dan berisi data peserta; simpan di tempat aman. Password user dan token API tidak ikut dibackup.',
                'tables' => $counts,
                'skipped_tables' => $skipped,
                'files' => array_map(fn ($f) => $f['path'], $files),
                'file' => basename($target),
                'sha256' => $checksum,
                'size' => File::size($target),
            ];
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
            $rows = DB::table($table)->select($columns)->get()
                ->map(fn ($row) => (array) $row)->all();
            $data[$table] = $rows;
            $counts[$table] = count($rows);
        }

        return [$data, $counts, $skipped];
    }

    /** Kumpulkan foto trip + TTD yang dirujuk data backup. */
    private static function collectFiles(array $data): array
    {
        $files = [];
        $add = function (string $kind, ?string $path, ?string $full) use (&$files) {
            if (! $path || ! $full || ! is_file($full)) {
                return;
            }
            foreach ($files as $existing) {
                if ($existing['path'] === $path) {
                    return;
                }
            }
            $bytes = file_get_contents($full);
            if ($bytes === false) {
                return;
            }
            $files[] = [
                'kind' => $kind,
                'path' => $path,
                'sha256' => hash('sha256', $bytes),
                'content_base64' => base64_encode($bytes),
            ];
        };

        foreach ($data['trips'] ?? [] as $trip) {
            $path = $trip['photo_path'] ?? null;
            if ($path && str_starts_with($path, 'images/trips/')) {
                $add('trip_photo', $path, public_path($path));
            }
        }
        foreach ($data['invoice_signers'] ?? [] as $signer) {
            $path = $signer['signature_path'] ?? null;
            if (! $path || str_starts_with($path, 'private-default/')) {
                continue; // TTD bawaan ikut kode aplikasi
            }
            if (str_starts_with($path, 'private/signatures/')) {
                $add('signature', $path, storage_path('app/'.str_replace('/', DIRECTORY_SEPARATOR, $path)));
            } elseif (str_starts_with($path, 'images/signatures/')) {
                $add('signature', $path, public_path($path));
            }
        }

        return $files;
    }

    private static function encryptionKey(): ?string
    {
        $appKey = (string) config('app.key');
        if ($appKey === '') {
            return null;
        }
        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded !== false && $decoded !== '') {
                $appKey = $decoded;
            }
        }

        return hash('sha256', 'barokah-manifest-backup:'.$appKey, true);
    }

    private static function encrypt(string $plain): string
    {
        $key = self::encryptionKey();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Enkripsi backup gagal.');
        }

        return json_encode([
            'app' => 'Barokah Manifest',
            'format' => 'encrypted-json',
            'cipher' => 'aes-256-gcm',
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'data' => base64_encode($cipher),
        ], JSON_PRETTY_PRINT);
    }

    private static function decrypt(string $envelopeJson): string
    {
        $envelope = json_decode($envelopeJson, true);
        if (! is_array($envelope) || ($envelope['format'] ?? null) !== 'encrypted-json') {
            throw new \RuntimeException('Format backup terenkripsi tidak dikenal.');
        }
        $key = self::encryptionKey();
        if ($key === null) {
            throw new \RuntimeException('APP_KEY tidak tersedia untuk membuka backup terenkripsi ini.');
        }
        $plain = openssl_decrypt(
            base64_decode((string) ($envelope['data'] ?? ''), true) ?: '',
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            base64_decode((string) ($envelope['iv'] ?? ''), true) ?: '',
            base64_decode((string) ($envelope['tag'] ?? ''), true) ?: ''
        );
        if ($plain === false) {
            throw new \RuntimeException('Backup tidak bisa didekripsi (APP_KEY berbeda atau file rusak).');
        }

        return $plain;
    }

    /** Baca isi backup (dekripsi bila perlu) menjadi array payload. */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw new \RuntimeException('File backup tidak ditemukan: '.$path);
        }
        if (self::verify($path) === false) {
            throw new \RuntimeException('Checksum backup TIDAK cocok — file mungkin rusak/diubah.');
        }
        $contents = File::get($path);
        $decoded = json_decode($contents, true);
        if (is_array($decoded) && ($decoded['format'] ?? null) === 'encrypted-json') {
            $decoded = json_decode(self::decrypt($contents), true);
        }
        if (! is_array($decoded) || ! isset($decoded['data']) || ! is_array($decoded['data'])) {
            throw new \RuntimeException('Isi backup tidak valid (bukan backup Barokah Manifest).');
        }

        return $decoded;
    }

    /**
     * Restore backup JSON (terenkripsi/polos) ke database saat ini.
     * Tabel dalam backup dikosongkan lalu diisi ulang dalam satu
     * transaksi; password user yang sudah ada dipertahankan, user
     * baru dari backup mendapat password acak (harus direset admin).
     * File foto trip/TTD ditulis kembali. Mengembalikan ringkasan.
     */
    public static function restore(string $path): array
    {
        $payload = self::read($path);
        $data = $payload['data'];

        // Password user saat ini dipertahankan (tidak ada di backup).
        $existingPasswords = [];
        if (Schema::hasTable('users')) {
            foreach (DB::table('users')->get(['id', 'username', 'email', 'password']) as $user) {
                $existingPasswords['id:'.$user->id] = $user->password;
                if ($user->username) {
                    $existingPasswords['username:'.$user->username] = $user->password;
                }
                if ($user->email) {
                    $existingPasswords['email:'.$user->email] = $user->password;
                }
            }
        }

        $counts = [];
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($data, $existingPasswords, &$counts) {
                foreach (array_reverse(array_keys(self::TABLES)) as $table) {
                    if (array_key_exists($table, $data) && Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }
                foreach (self::TABLES as $table => $exclude) {
                    if (! array_key_exists($table, $data) || ! Schema::hasTable($table)) {
                        continue;
                    }
                    $columns = Schema::getColumnListing($table);
                    $rows = [];
                    foreach ($data[$table] as $row) {
                        $row = array_intersect_key((array) $row, array_flip($columns));
                        if ($table === 'users' && ! array_key_exists('password', $row)) {
                            $row['password'] = $existingPasswords['id:'.($row['id'] ?? '')]
                                ?? $existingPasswords['username:'.($row['username'] ?? '')]
                                ?? $existingPasswords['email:'.($row['email'] ?? '')]
                                ?? Hash::make(Str::random(32));
                        }
                        $rows[] = $row;
                    }
                    foreach (array_chunk($rows, 200) as $chunk) {
                        if ($chunk !== []) {
                            DB::table($table)->insert($chunk);
                        }
                    }
                    $counts[$table] = count($rows);
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $filesWritten = self::restoreFiles($payload['files'] ?? []);
        AuditLog::record('backup.restored',
            'Backup dipulihkan dari '.basename($path).' ('.array_sum($counts).' baris, '
            .$filesWritten.' file).');

        return ['tables' => $counts, 'files' => $filesWritten];
    }

    private static function restoreFiles(array $files): int
    {
        $written = 0;
        foreach ($files as $file) {
            $path = (string) ($file['path'] ?? '');
            $bytes = base64_decode((string) ($file['content_base64'] ?? ''), true);
            if ($bytes === false || $path === '' || str_contains($path, '..')) {
                continue;
            }
            if (isset($file['sha256']) && ! hash_equals((string) $file['sha256'], hash('sha256', $bytes))) {
                continue;
            }
            if (($file['kind'] ?? null) === 'trip_photo' && str_starts_with($path, 'images/trips/')) {
                $target = public_path('images/trips/'.basename($path));
            } elseif (($file['kind'] ?? null) === 'signature'
                && (str_starts_with($path, 'private/signatures/')
                    || str_starts_with($path, 'images/signatures/'))) {
                // TTD selalu dipulihkan ke penyimpanan privat.
                $target = storage_path('app/private/signatures/'.basename($path));
                if (str_starts_with($path, 'images/signatures/') && Schema::hasTable('invoice_signers')) {
                    DB::table('invoice_signers')->where('signature_path', $path)
                        ->update(['signature_path' => 'private/signatures/'.basename($path)]);
                }
            } else {
                continue;
            }
            File::ensureDirectoryExists(dirname($target));
            if (file_put_contents($target, $bytes) !== false) {
                $written++;
            }
        }

        return $written;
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
                    'encrypted' => (bool) ($meta['encrypted'] ?? str_ends_with($f->getFilename(), '.enc')),
                ];
            })->values()->all();
    }
}
