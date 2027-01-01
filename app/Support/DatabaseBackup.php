<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\TripExpense;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Backup Barokah Manifest — format JSON konsisten untuk semua
 * instalasi (SQLite/MySQL sama):
 * - tabel penting termasuk buku panduan (password user,
 *   remember_token, token API TIDAK ikut; restore mempertahankan
 *   password user yang sudah ada);
 * - file foto trip, foto buku panduan + gambar TTD penanda tangan
 *   ikut (base64), dari snapshot tabel yang sama;
 * - batas ukuran file SAMA saat create dan restore
 *   (MAX_FILE_BYTES per file, MAX_TOTAL_FILE_BYTES total): create
 *   menolak sebelum menulis bila batas terlampaui, jadi backup
 *   yang berhasil dibuat selalu bisa di-restore;
 * - foto/TTD yang dirujuk data tapi hilang di disk membuat create
 *   GAGAL dengan daftar path-nya (bukan backup sukses tidak
 *   lengkap); subfolder foto di bawah folder upload dipertahankan
 *   saat restore, traversal ditolak;
 * - terenkripsi AES-256-GCM dengan kunci turunan APP_KEY.
 *   APP_KEY kosong = backup DITOLAK (tidak pernah plaintext diam-diam);
 * - checksum SHA-256 + metadata pendamping (checksum BUKAN
 *   autentikasi; autentikasi dari tag AES-GCM kunci APP_KEY —
 *   backup plaintext lama DITOLAK saat restore);
 * - retensi 12 terakhir + satu per hari 30 hari terakhir;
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
        'trip_tour_leaders' => [],
        'tour_leader_reports' => [],
        'trip_expenses' => [],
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
        'inventory_items' => [],
        'purchase_order_items' => [],
        'inventory_movements' => [],
        'receipts' => [],
        'seat_maps' => [],
        'seat_assignments' => [],
        'content_ideas' => [],
        'content_items' => [],
        'marketing_monthly_stats' => [],
        'marketing_follower_snapshots' => [],
        'guidebooks' => [],
        // Modul Buat Paket (Elena): harga vendor, paket + item
        // snapshot-nya, dan memori AI ikut backup/restore.
        'vendor_prices' => [],
        'tour_packages' => [],
        'tour_package_items' => [],
        'ai_memories' => [],
        // Chat groups and text are encrypted in ordinary database backups.
        // Ephemeral Snap bytes and private filenames are deliberately excluded.
        'team_chat_groups' => [],
        'team_chat_members' => [],
        'team_chat_messages' => ['media_name', 'media_mime'],
        'team_chat_snap_recipients' => [],
        'audit_logs' => [],
    ];

    /** Batas satu file foto/TTD di backup (upload aplikasi maks 5 MB). */
    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    private const IMAGE_MIME_BY_EXT = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png', 'webp' => 'image/webp'];

    /**
     * Batas total semua file di satu backup. Dinaikkan dari 50 MB:
     * satu buku panduan saja bisa membawa 10 foto (2 cover, bus,
     * hotel, 6 crew), jadi 50 MB mudah terlampaui dan backup lama
     * jadi tidak bisa di-restore. Batas yang sama dicek saat create
     * (sebelum file dibaca ke memori) dan saat restore.
     */
    public const MAX_TOTAL_FILE_BYTES = 128 * 1024 * 1024;

    public static function directory(): string
    {
        return storage_path('app/backups');
    }

    /**
     * Lock file eksklusif anti-bentrok create/restore bersamaan.
     * Mengembalikan handle yang harus dilepas releaseLock().
     *
     * @return resource
     */
    private static function acquireLock()
    {
        File::ensureDirectoryExists(self::directory());
        $handle = fopen(self::directory().'/.backup.lock', 'c');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle !== false) {
                fclose($handle);
            }
            throw new \RuntimeException(
                'Backup/restore lain sedang berjalan; coba lagi sebentar.');
        }

        return $handle;
    }

    /** @param resource $handle */
    private static function releaseLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    public static function create(): string
    {
        $lock = self::acquireLock();
        try {
            return self::createLocked();
        } finally {
            self::releaseLock($lock);
        }
    }

    /**
     * Backup terjadwal menyelamatkan database dan media yang tersedia
     * walau ada bukti lama hilang. Cadangan parsial bukan backup lengkap.
     *
     * @return array{path:string, complete:bool, missing_files:int}
     */
    public static function createScheduled(): array
    {
        $lock = self::acquireLock();
        try {
            $path = self::createLocked(label: 'scheduled', tolerateMissingFiles: true);
            $meta = json_decode(File::get($path.'.meta.json'), true, flags: JSON_THROW_ON_ERROR);
            $missing = count($meta['missing_files'] ?? []);
            $skipped = count($meta['skipped_tables'] ?? []);

            return ['path' => $path, 'complete' => $missing === 0 && $skipped === 0,
                'missing_files' => $missing];
        } finally {
            self::releaseLock($lock);
        }
    }

    /**
     * Buat backup dengan lock sudah dipegang pemanggil (restore
     * memakainya untuk backup pra-restore tanpa deadlock lock).
     * $tolerateMissingFiles hanya untuk pra-restore/cadangan terjadwal: file yang
     * dirujuk data tapi sudah hilang/kegedean dicatat di
     * missing_files, bukan menggagalkan backup data-nya — keadaan
     * rusak justru saat restore paling dibutuhkan.
     */
    private static function createLocked(
        string $label = '', bool $tolerateMissingFiles = false, ?string $protectPath = null): string
    {
        if (self::encryptionKey() === null) {
            throw new \RuntimeException(
                'APP_KEY kosong: backup ditolak supaya data peserta '
                .'tidak tersimpan plaintext. Isi APP_KEY dulu.');
        }
        try {
            File::ensureDirectoryExists(self::directory());
            $stamp = ($label !== '' ? $label.'-' : '')
                .now()->format('Ymd-His').'-'.Str::lower(Str::random(6));
            [$data, $counts, $skipped] = self::exportTables();
            $missingFiles = [];
            $files = self::collectFiles($data, $tolerateMissingFiles, $missingFiles);
            if ($label === 'scheduled' && ($missingFiles !== [] || $skipped !== [])) {
                $label = 'scheduled-incomplete';
                $stamp = 'scheduled-incomplete-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6));
            }
            $payload = [
                'app' => 'Barokah Manifest',
                'format' => 'json',
                'created_at' => now()->toIso8601String(),
                'data' => $data,
                'files' => $files,
                'missing_files' => $missingFiles,
                'skipped_tables' => $skipped,
            ];
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new \RuntimeException('Gagal mengenkode backup JSON.');
            }
            // Bebaskan salinan data/file sebelum enkripsi membuat
            // salinan berikutnya; backup besar tidak menumpuk memori.
            $filePaths = array_map(fn ($f) => $f['path'], $files);
            $createdAt = $payload['created_at'];
            unset($payload, $data, $files);
            $encrypted = self::encrypt($json);
            unset($json);

            $target = self::directory()."/barokah-manifest-$stamp.json.enc";
            // Tulis ke file sementara lalu rename: backup yang
            // terlihat di daftar selalu utuh, tidak setengah tertulis.
            $temporary = $target.'.tmp-'.Str::lower(Str::random(8));
            self::writePrivate($temporary, $encrypted);
            unset($encrypted);
            $checksum = hash_file('sha256', $temporary);
            if (! is_string($checksum)) {
                File::delete($temporary);
                throw new \RuntimeException('Gagal menghitung checksum backup.');
            }
            $meta = [
                'app' => 'Barokah Manifest',
                'label' => $label !== '' ? $label : null,
                'missing_files' => $missingFiles,
                'created_at' => $createdAt,
                'format' => 'json',
                'encrypted' => true,
                'encryption' => 'AES-256-GCM (kunci turunan APP_KEY)',
                'warning' => 'Backup terenkripsi dengan APP_KEY aplikasi ini; restore lewat aplikasi yang sama (backup:restore). Password user dan token API tidak ikut dibackup.',
                'tables' => $counts,
                'skipped_tables' => $skipped,
                'files' => $filePaths,
                'file' => basename($target),
                'sha256' => $checksum,
                'size' => File::size($temporary),
            ];
            // Siapkan sidecar sebelum archive tampil di daftar.
            // Kegagalan disk tidak boleh melaporkan backup sukses.
            $temporaryMeta = $temporary.'.meta.json';
            $temporaryHash = $temporary.'.sha256';
            try {
                self::writePrivate($temporaryHash, $checksum.'  '.basename($target)."\n");
                self::writePrivate($temporaryMeta, json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                if (! rename($temporaryHash, $target.'.sha256')
                    || ! rename($temporaryMeta, $target.'.meta.json')
                    || ! rename($temporary, $target)
                    || ! self::verify($target)) {
                    throw new \RuntimeException('Gagal mempublikasikan cadangan secara lengkap.');
                }
            } catch (\Throwable $e) {
                File::delete([$target, $target.'.sha256', $target.'.meta.json',
                    $temporary, $temporaryHash, $temporaryMeta]);
                throw $e;
            }

            self::prune(protect: array_filter([$target, $protectPath]));

            return $target;
        } catch (\Throwable $e) {
            Log::error('Backup database gagal: '.$e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }

    private static function writePrivate(string $path, string $contents): void
    {
        // Archive dan metadata hanya untuk akun sistem aplikasi.
        $previousMask = umask(0077);
        try {
            if (File::put($path, $contents) !== strlen($contents)) {
                File::delete($path);
                throw new \RuntimeException('Penyimpanan cadangan tidak lengkap.');
            }
        } finally {
            umask($previousMask);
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
        // Satu transaksi baca: semua tabel dari snapshot yang sama,
        // bukan campuran keadaan sebelum/sesudah mutasi bersamaan
        // (mis. kwitansi baru tapi paid invoice lama).
        return DB::transaction(function () {
            $data = [];
            $counts = [];
            $skipped = [];
            foreach (self::TABLES as $table => $exclude) {
                if (! Schema::hasTable($table)) {
                    $skipped[] = $table;

                    continue;
                }
                $columns = array_values(array_diff(Schema::getColumnListing($table), $exclude));
                $query = DB::table($table)->select($columns);
                if (in_array('id', $columns, true)) {
                    $query->orderBy('id');
                }
                $rows = $query->get()->map(fn ($row) => (array) $row)->all();
                $data[$table] = $rows;
                $counts[$table] = count($rows);
            }

            return [$data, $counts, $skipped];
        });
    }

    /**
     * Kumpulkan foto trip, foto buku panduan + TTD yang dirujuk
     * data backup (snapshot tabel yang sama dengan exportTables).
     * Ukuran dicek dari filesize SEBELUM isi dibaca: file/total di
     * atas batas restore membuat create gagal dengan pesan jelas,
     * bukan menghasilkan backup yang tidak bisa di-restore.
     *
     * Foto/TTD yang dirujuk data tapi HILANG di disk (atau path-nya
     * tidak dikenal/tidak aman sehingga tidak bisa ikut backup)
     * juga membuat create GAGAL dengan daftar path-nya, sama
     * seperti file kegedean: UI menampilkan error-nya, CLI/
     * terjadwal gagal tercatat di log. Backup tidak pernah
     * "sukses" diam-diam tanpa foto yang dirujuk datanya —
     * backup seperti itu baru ketahuan tidak lengkap saat restore,
     * ketika file aslinya mungkin sudah tidak ada lagi.
     */
    private static function collectFiles(array $data, bool $tolerateMissing = false, array &$missingFiles = []): array
    {
        $files = [];
        $problems = [];
        $totalBytes = 0;
        $add = function (string $kind, ?string $path, ?string $full) use (&$files, &$problems, &$totalBytes, $tolerateMissing) {
            if (! $path || ! $full) {
                return;
            }
            foreach ($files as $existing) {
                if ($existing['path'] === $path) {
                    return;
                }
            }
            if (isset($problems[$path])) {
                return;
            }
            if (! is_file($full)) {
                $problems[$path] = $path.' (file tidak ditemukan di disk)';

                return;
            }
            $size = filesize($full);
            if ($size === false || $size > self::MAX_FILE_BYTES) {
                if ($tolerateMissing) {
                    $problems[$path] = $path.' (file melebihi batas backup, dilewati di backup pra-restore)';

                    return;
                }
                throw new \RuntimeException(
                    'Backup ditolak: file '.$path.' berukuran '
                    .round(($size ?: 0) / 1048576, 1).' MB, melebihi batas '
                    .(self::MAX_FILE_BYTES / 1048576).' MB per file supaya backup '
                    .'tetap bisa di-restore. Perkecil/ganti foto itu dulu.');
            }
            if ($totalBytes + $size > self::MAX_TOTAL_FILE_BYTES) {
                if ($tolerateMissing) {
                    $problems[$path] = $path.' (total file melebihi batas backup, dilewati di backup pra-restore)';

                    return;
                }
                throw new \RuntimeException(
                    'Backup ditolak: total foto/TTD melebihi batas '
                    .(self::MAX_TOTAL_FILE_BYTES / 1048576).' MB supaya backup '
                    .'tetap bisa di-restore. Hapus foto lama yang tidak dipakai dulu.');
            }
            $totalBytes += $size;
            $bytes = file_get_contents($full);
            if ($bytes === false) {
                if ($tolerateMissing) {
                    $problems[$path] = $path.' (file tidak bisa dibaca, dilewati di backup pra-restore)';

                    return;
                }
                throw new \RuntimeException('Backup ditolak: file '.$path.' tidak bisa dibaca.');
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $info = @getimagesizefromstring($bytes);
            if ($info === false || ! isset(self::IMAGE_MIME_BY_EXT[$ext])
                || ($info['mime'] ?? null) !== self::IMAGE_MIME_BY_EXT[$ext]) {
                // Simpan snapshot pemulihan database, bukan media rusak
                // yang akan ditolak oleh validator restore.
                $totalBytes -= $size;
                unset($bytes);
                if ($tolerateMissing) {
                    $problems[$path] = $path.' (isi gambar tidak valid)';

                    return;
                }

                throw new \RuntimeException('Backup ditolak: file '.$path.' bukan gambar valid.');
            }
            $files[] = [
                'kind' => $kind,
                'path' => $path,
                'sha256' => hash('sha256', $bytes),
                'content_base64' => base64_encode($bytes),
            ];
            unset($bytes);
        };

        foreach ($data['users'] ?? [] as $user) {
            $path = $user['photo_path'] ?? null;
            if ($path === null || $path === '') {
                continue;
            }
            if (is_string($path) && self::avatarRelative($path) !== null) {
                $full = public_path($path);
                // Match the profile endpoint: do not follow a user avatar symlink.
                if (! is_link($full) && ! is_link(dirname($full))) {
                    $add('user_avatar', $path, $full);

                    continue;
                }
            }
            $problems[(string) $path] = (string) $path.' (foto profil tidak tersedia atau path tidak aman)';
        }
        foreach ($data['trips'] ?? [] as $trip) {
            $path = $trip['photo_path'] ?? null;
            if (! is_string($path) || trim($path) === '') {
                continue;
            }
            if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
                continue; // referensi eksternal, bukan file di disk ini
            }
            if (self::relativeAfterPrefix($path, 'images/trips/') !== null) {
                $add('trip_photo', $path, public_path($path));
            } else {
                $problems[$path] = $path.' (path foto trip tidak dikenal/tidak aman)';
            }
        }
        foreach ($data['trip_expenses'] ?? [] as $expense) {
            $path = $expense['receipt_path'] ?? null;
            if ($path === null || $path === '') {
                continue;
            }
            if (is_string($path) && ($full = TripExpense::receiptFileFor($path)) !== null) {
                $add('expense_receipt', $path, $full);
            } else {
                $problems[(string) $path] = (string) $path.' (file struk tidak ditemukan atau path tidak aman)';
            }
        }
        foreach ($data['guidebooks'] ?? [] as $guidebook) {
            foreach (self::guidebookPhotoPaths($guidebook['content'] ?? null) as $path) {
                if (self::relativeAfterPrefix($path, 'images/guidebooks/') !== null) {
                    $add('guidebook_photo', $path, public_path($path));
                } else {
                    $problems[$path] = $path.' (path foto tidak aman)';
                }
            }
        }
        foreach ($data['tour_packages'] ?? [] as $package) {
            $path = $package['promo_image_path'] ?? null;
            if (! is_string($path) || trim($path) === '') {
                continue;
            }
            // Gambar promo Elena di disk privat: package-media/...
            // (file lama pra-privat masih mungkin di disk public).
            if (self::relativeAfterPrefix($path, 'package-media/') !== null) {
                $private = storage_path('app/private/'.$path);
                $add('package_promo', $path, is_file($private) ? $private : storage_path('app/public/'.$path));
            } else {
                $problems[$path] = $path.' (path gambar promo tidak dikenal/tidak aman)';
            }
        }
        $signaturePaths = [];
        foreach ($data['invoice_signers'] ?? [] as $signer) {
            $signaturePaths[] = $signer['signature_path'] ?? null;
        }
        foreach (['participants' => 'invoice_signature_path',
            'manual_invoices' => 'signer_signature_path',
            'estimates' => 'signer_signature_path'] as $table => $column) {
            foreach ($data[$table] ?? [] as $row) {
                $signaturePaths[] = $row[$column] ?? null;
            }
        }
        foreach ($signaturePaths as $path) {
            if (! is_string($path) || trim($path) === ''
                || str_starts_with($path, 'private-default/')
                || $path === 'images/tanda-tangan-syifa.jpg') {
                continue; // TTD bawaan ikut kode aplikasi
            }
            if (self::relativeAfterPrefix($path, 'private/signatures/') !== null) {
                $add('signature', $path, storage_path('app/'.str_replace('/', DIRECTORY_SEPARATOR, $path)));
            } elseif (self::relativeAfterPrefix($path, 'images/signatures/') !== null) {
                $add('signature', $path, public_path($path));
            } else {
                $problems[$path] = $path.' (path TTD tidak dikenal/tidak aman)';
            }
        }

        if ($problems !== [] && $tolerateMissing) {
            // Backup pra-restore: catat yang hilang, data tetap
            // ter-backup; restore backup ini nanti tahu file mana
            // yang memang sudah tidak ada sebelum restore.
            $missingFiles = array_keys($problems);
            $problems = [];
        }
        if ($problems !== []) {
            $daftar = array_values($problems);
            $tampil = implode('; ', array_slice($daftar, 0, 20));
            if (count($daftar) > 20) {
                $tampil .= '; dan '.(count($daftar) - 20).' lainnya';
            }
            throw new \RuntimeException(
                'Backup ditolak: '.count($daftar).' foto/TTD yang dirujuk data '
                .'tidak bisa ikut backup: '.$tampil.'. Backup tidak dibuat supaya '
                .'tidak ada backup "sukses" yang tidak lengkap — upload ulang '
                .'foto/TTD itu atau hapus referensinya dari data, lalu buat backup lagi.');
        }

        return $files;
    }

    /** Avatar memakai nama file satu tingkat di folder profil. */
    private static function avatarRelative(string $path): ?string
    {
        if (! preg_match('#\Aimages/foto-tour-leader/[a-zA-Z0-9_.-]+\.(?:jpe?g|png|webp)\z#i', $path)) {
            return null;
        }

        return self::relativeAfterPrefix($path, 'images/foto-tour-leader/');
    }

    /**
     * Sisa path sesudah prefix upload yang dikenal, subfolder
     * dipertahankan (mis. "sub/foto.jpg"), atau null bila path
     * tidak di bawah prefix itu / tidak aman: segmen kosong, '.'
     * atau '..' (traversal), backslash, atau byte null. Dipakai
     * saat backup (referensi data), restore (entri file backup),
     * dan pembersihan orphan supaya ketiganya sepakat soal path.
     */
    private static function relativeAfterPrefix(string $path, string $prefix): ?string
    {
        if (! str_starts_with($path, $prefix)
            || str_contains($path, '\\') || str_contains($path, "\0")) {
            return null;
        }
        $relative = substr($path, strlen($prefix));
        if ($relative === '') {
            return null;
        }
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $relative;
    }

    /**
     * Path foto buku panduan dari kolom content (JSON string dari
     * query builder, atau array): cover 1/2, bus, hotel, crew.
     * Hanya path upload aplikasi images/guidebooks/ yang diterima.
     *
     * @return string[]
     */
    private static function guidebookPhotoPaths(mixed $content): array
    {
        if (is_string($content)) {
            $content = json_decode($content, true);
        }
        if (! is_array($content)) {
            return [];
        }
        $paths = [];
        foreach (['cover_photo_1', 'cover_photo_2', 'bus_photo', 'hotel_photo'] as $key) {
            $paths[] = $content[$key] ?? null;
        }
        foreach ((array) ($content['crew_photos'] ?? []) as $path) {
            $paths[] = $path;
        }

        return array_values(array_filter($paths, fn ($path) => is_string($path)
            && str_starts_with($path, 'images/guidebooks/')
            && ! str_contains($path, '..') && ! str_contains($path, '\\')));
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
        if (self::verify($path) !== true) {
            throw new \RuntimeException(
                'Checksum backup tidak ada/tidak cocok — file mungkin rusak/diubah. '
                .'Restore ditolak (menghapus file .sha256 tidak melewati verifikasi).');
        }
        $contents = File::get($path);
        $envelope = json_decode($contents, true);
        // Plaintext (backup lama sebelum enkripsi) DITOLAK: checksum
        // sidecar bisa dibuat ulang siapa pun yang mengubah file,
        // jadi bukan autentikasi. Hanya envelope AES-GCM dengan tag
        // valid (kunci APP_KEY) yang diterima.
        if (! is_array($envelope) || ($envelope['format'] ?? null) !== 'encrypted-json') {
            throw new \RuntimeException(
                'Backup tidak terenkripsi ditolak demi keamanan. '
                .'Buat backup baru dari aplikasi ini lalu restore backup itu.');
        }
        $decoded = json_decode(self::decrypt($contents), true);
        if (! is_array($decoded) || ($decoded['app'] ?? null) !== 'Barokah Manifest'
            || ! isset($decoded['data']) || ! is_array($decoded['data'])) {
            throw new \RuntimeException('Isi backup tidak valid (bukan backup Barokah Manifest).');
        }
        if (isset($decoded['files']) && ! is_array($decoded['files'])) {
            throw new \RuntimeException('Isi backup tidak valid: daftar file rusak.');
        }

        return $decoded;
    }

    /**
     * Restore backup JSON terenkripsi ke database saat ini.
     * Semua tabel yang dikenal dikosongkan lalu diisi ulang dalam
     * satu transaksi — termasuk tabel yang tidak ada di backup lama
     * (mis. tabel Temple pada backup sebelum modul itu ada), supaya
     * tidak ada data yatim yang menunjuk ID hasil restore.
     * Password user yang sudah ada dipertahankan, user baru dari
     * backup mendapat password acak (harus direset admin).
     * Kunci idempotency dibersihkan: replay respons lama tidak
     * boleh menghidupkan data yang sudah di-restore.
     * File foto trip/buku panduan/TTD ditulis kembali, foto yatim
     * yang tidak dirujuk hasil restore dihapus. Mengembalikan ringkasan.
     */
    public static function restore(string $path, bool $allowIncomplete = false): array
    {
        $lock = self::acquireLock();
        try {
            return self::restoreLocked($path, $allowIncomplete);
        } finally {
            self::releaseLock($lock);
        }
    }

    private static function prepareRestore(string $path): array
    {
        $payload = self::read($path);
        $data = $payload['data'];
        self::assertRestoreDataValid($data);
        // Require field-table coverage even on an empty destination:
        // an omitted table is not evidence that it originally had no rows.
        foreach (['trip_tour_leaders', 'tour_leader_reports', 'trip_expenses'] as $table) {
            if (! array_key_exists($table, $data) && Schema::hasTable($table)) {
                throw new \RuntimeException('Backup lama tidak berisi '.$table
                    .'; restore ditolak karena kelengkapan data lapangan tidak dapat dipastikan.');
            }
        }
        // An older archive must not silently erase a populated private chat.
        foreach (['team_chat_groups', 'team_chat_members', 'team_chat_messages', 'team_chat_snap_recipients'] as $table) {
            if (! array_key_exists($table, $data) && Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new \RuntimeException('Backup lama belum mencakup obrolan tim; restore ditolak.');
            }
        }
        // File divalidasi + distaging SEBELUM database disentuh:
        // file .php/traversal/collision tidak pernah sampai disk tujuan.
        $stagedFiles = self::stageRestoreFiles($payload['files'] ?? []);
        // Gambar promo yang dirujuk data wajib ikut di backup
        // (kecuali tercatat missing_files di backup pra-restore,
        // artinya file itu memang sudah hilang sebelum restore).
        $stagedPaths = array_column($stagedFiles, 'path');
        $knownMissing = is_array($payload['missing_files'] ?? null) ? $payload['missing_files'] : [];
        if (! empty($payload['skipped_tables'])) {
            self::discardStagedFiles($stagedFiles);
            throw new \RuntimeException('Cadangan tidak mencakup semua tabel. Restore ditolak.');
        }
        // Check every application-managed file reference, not merely
        // field receipts. External trip photos and built-in signatures
        // are deliberately outside these archives.
        try {
            $required = [];
            foreach ($data['users'] ?? [] as $user) {
                $required[] = [$user['photo_path'] ?? null, ['images/foto-tour-leader/']];
            }
            foreach ($data['trips'] ?? [] as $trip) {
                $path = $trip['photo_path'] ?? null;
                if (is_string($path) && preg_match('~^https?://~i', $path)) {
                    continue;
                }
                $required[] = [$path, ['images/trips/']];
            }
            foreach ($data['guidebooks'] ?? [] as $guidebook) {
                foreach (self::guidebookPhotoPaths($guidebook['content'] ?? null) as $path) {
                    $required[] = [$path, ['images/guidebooks/']];
                }
            }
            foreach ($data['tour_packages'] ?? [] as $package) {
                $required[] = [$package['promo_image_path'] ?? null, ['package-media/']];
            }
            foreach ($data['trip_expenses'] ?? [] as $expense) {
                $required[] = [$expense['receipt_path'] ?? null, ['images/struk-biaya/']];
            }
            foreach (['invoice_signers' => 'signature_path',
                'participants' => 'invoice_signature_path',
                'manual_invoices' => 'signer_signature_path',
                'estimates' => 'signer_signature_path'] as $table => $column) {
                foreach ($data[$table] ?? [] as $row) {
                    $path = $row[$column] ?? null;
                    if (is_string($path) && (str_starts_with($path, 'private-default/')
                        || $path === 'images/tanda-tangan-syifa.jpg')) {
                        continue;
                    }
                    $required[] = [$path, ['private/signatures/', 'images/signatures/']];
                }
            }
            foreach ($required as [$path, $prefixes]) {
                if ($path === null || $path === '') {
                    continue;
                }
                $valid = false;
                foreach ($prefixes as $prefix) {
                    $valid = $valid || (is_string($path) && self::relativeAfterPrefix($path, $prefix) !== null);
                }
                if ($prefixes === ['images/struk-biaya/']) {
                    $valid = is_string($path) && TripExpense::receiptFilename($path) !== null;
                }
                if ($prefixes === ['images/foto-tour-leader/']) {
                    $valid = is_string($path) && self::avatarRelative($path) !== null;
                }
                if (! $valid || (! in_array($path, $stagedPaths, true) && ! in_array($path, $knownMissing, true))) {
                    $label = match ($prefixes[0]) {
                        'package-media/' => 'gambar promo',
                        'images/struk-biaya/' => 'foto struk biaya',
                        default => 'foto/TTD',
                    };
                    throw new \RuntimeException('Backup tidak lengkap: '.$label.' yang dirujuk tidak tersedia atau path tidak aman. Restore ditolak sebelum data disentuh.');
                }
            }
        } catch (\Throwable $e) {
            self::discardStagedFiles($stagedFiles);
            throw $e;
        }
        try {
            self::validateRestoreTargets($stagedFiles);
        } catch (\Throwable $e) {
            self::discardStagedFiles($stagedFiles);
            throw $e;
        }

        return [$data, $stagedFiles, $knownMissing];
    }

    /**
     * Validasi tanpa restore, tanpa perubahan DB/sesi/media aktif.
     * File hanya disiapkan sementara untuk cek checksum dan format.
     */
    public static function inspect(string $path): array
    {
        $lock = self::acquireLock();
        try {
            [$data, $files, $missing] = self::prepareRestore($path);
            try {
                return [
                    'tables' => array_map('count', $data),
                    'files' => count($files),
                    'missing_files' => count($missing),
                    'complete' => $missing === [],
                ];
            } finally {
                self::discardStagedFiles($files);
            }
        } finally {
            self::releaseLock($lock);
        }
    }

    private static function restoreLocked(string $path, bool $allowIncomplete): array
    {
        if (Schema::hasTable('sos_alerts') && DB::table('sos_alerts')->where('status', '!=', 'selesai')->exists()) {
            throw new \RuntimeException('Restore ditolak selama masih ada kejadian SOS yang belum selesai. Selesaikan penanganan terlebih dahulu.');
        }
        [$data, $stagedFiles, $missing] = self::prepareRestore($path);
        if (! $allowIncomplete && $missing !== []) {
            self::discardStagedFiles($stagedFiles);
            throw new \RuntimeException('Cadangan tidak lengkap. Restore otomatis ditolak; konsultasikan dengan pengelola data.');
        }
        // Restore itu destruktif (semua tabel dikosongkan): buat
        // backup keadaan saat ini DULU. Gagal membuat pra-backup =
        // restore dibatalkan sebelum apa pun dihapus. File yang
        // sudah hilang ditoleransi+dicatat (missing_files) supaya
        // keadaan rusak tetap bisa di-restore.
        try {
            $preRestoreBackup = self::createLocked(
                label: 'pre-restore', tolerateMissingFiles: true, protectPath: $path);
        } catch (\Throwable $e) {
            self::discardStagedFiles($stagedFiles);
            throw new \RuntimeException(
                'Restore dibatalkan: backup pra-restore gagal dibuat ('.$e->getMessage()
                .'). Data saat ini tidak disentuh.', 0, $e);
        }

        // Password user saat ini dipertahankan (tidak ada di backup).
        // Pencocokan identitas dulu: username/email ternormalisasi
        // (trim + huruf kecil). ID TIDAK pernah jadi kunci utama —
        // urutan ID bisa beda antar instalasi, dan memprioritaskan
        // ID menukar password antar akun. ID hanya dipakai bila
        // identitas baris backup memang cocok dengan user ber-ID
        // itu (lihat preservedPassword()).
        $existingUsers = [];
        if (Schema::hasTable('users')) {
            foreach (DB::table('users')->get(['id', 'username', 'email', 'password']) as $user) {
                $existingUsers[] = [
                    'id' => (int) $user->id,
                    'username' => self::normalizeIdentity($user->username ?? null),
                    'email' => self::normalizeIdentity($user->email ?? null),
                    'password' => $user->password,
                ];
            }
        }

        $counts = [];
        $filesWritten = 0;
        $journal = [];
        $filePhaseSucceeded = false;
        $rollbackFailed = false;
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($data, $existingUsers, &$counts, $stagedFiles, &$filesWritten, &$journal, &$filePhaseSucceeded, &$rollbackFailed) {
                // Invoice/estimate refer to each other. Insert invoices
                // first with the nullable back-reference deferred until
                // both sides exist, even when SQLite can't disable FK
                // checking in an outer transaction.
                $deferredEstimateReferences = [];
                foreach (array_reverse(array_keys(self::TABLES)) as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                    $counts[$table] = 0;
                }
                if (Schema::hasTable('idempotency_keys')) {
                    DB::table('idempotency_keys')->delete();
                }
                // Semua sesi web + token API dicabut: data hasil
                // restore tidak boleh diakses sesi/token lama.
                // Restore menonaktifkan FK sementara, sehingga cascade
                // device_tokens -> api_tokens tidak dapat diandalkan.
                if (Schema::hasTable('device_tokens')) {
                    DB::table('device_tokens')->delete();
                }
                if (Schema::hasTable('api_tokens')) {
                    DB::table('api_tokens')->delete();
                }
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->delete();
                }
                if (Schema::hasTable('password_reset_tokens')) {
                    DB::table('password_reset_tokens')->delete();
                }
                foreach (self::TABLES as $table => $exclude) {
                    if (! array_key_exists($table, $data) || ! Schema::hasTable($table)) {
                        continue;
                    }
                    $columns = Schema::getColumnListing($table);
                    $rows = [];
                    foreach ($data[$table] as $row) {
                        $row = array_intersect_key((array) $row, array_flip($columns));
                        // Kolom terkecuali (password/remember_token)
                        // tidak pernah diambil dari payload, apa pun isinya.
                        foreach ($exclude as $excluded) {
                            unset($row[$excluded]);
                        }
                        if ($table === 'users') {
                            // Role tidak pernah dipercaya mentah dari
                            // payload: backup lama tanpa role dan
                            // payload yang diubah tidak boleh membuat
                            // adminzahran kembali akses penuh atau
                            // adminsyifa dapat Digital Marketing.
                            // Identitas dikenali case-insensitive +
                            // trim, termasuk username kustom .env
                            // (ADMIN_ZAHRAN_USERNAME /
                            // ADMIN_SYIFA_USERNAME) dan email internal
                            // turunannya; role payload ' Marketing '
                            // dinormalisasi, bukan jatuh ke operasional.
                            // Identitas silang (username satu akun,
                            // email akun lain) selalu marketing (role
                            // lebih sempit), tidak pernah operasional.
                            $normal = fn ($v) => mb_strtolower(trim((string) ($v ?? '')));
                            $identitas = function (string $envKey, string $bawaan) use ($normal): array {
                                $kustom = $normal(env($envKey, $bawaan));

                                return [
                                    'username' => array_values(array_unique(array_filter([$kustom, $bawaan]))),
                                    'email' => array_values(array_unique(array_filter([
                                        $bawaan.'@barokahtour.local',
                                        $kustom !== '' ? $kustom.'@barokahtour.local' : '',
                                    ]))),
                                ];
                            };
                            $marketing = $identitas('ADMIN_ZAHRAN_USERNAME', 'adminzahran');
                            $operasional = $identitas('ADMIN_SYIFA_USERNAME', 'adminsyifa');
                            $username = $normal($row['username'] ?? '');
                            $email = $normal($row['email'] ?? '');
                            $rolePayload = $normal($row['role'] ?? '');
                            $row['role'] = match (true) {
                                in_array($username, $marketing['username'], true)
                                    || in_array($email, $marketing['email'], true) => 'marketing',
                                in_array($username, $operasional['username'], true)
                                    || in_array($email, $operasional['email'], true) => 'operasional',
                                in_array($rolePayload, ['marketing', 'operasional', 'tour_leader', 'owner'], true) => $rolePayload,
                                // Fail-safe: user tak dikenal dengan
                                // role kosong/tidak valid TIDAK dapat
                                // akses apa pun (bukan operasional)
                                // sampai role-nya diperbaiki admin.
                                // Kolom role string(20) non-nullable,
                                // jadi kosong '' yang dipakai.
                                default => '',
                            };
                            $row['password'] = self::preservedPassword(
                                $existingUsers, $username, $email, $row['id'] ?? null)
                                ?? Hash::make(Str::random(32));
                        }
                        if ($table === 'manual_invoices' && isset($row['source_estimate_id'])) {
                            $deferredEstimateReferences[] = [$row['id'], $row['source_estimate_id']];
                            $row['source_estimate_id'] = null;
                        }
                        // Samakan kunci semua baris supaya insert
                        // massal tidak gagal karena kolom hilang di
                        // backup lama.
                        $normalized = [];
                        foreach ($columns as $column) {
                            $normalized[$column] = $row[$column] ?? null;
                        }
                        if (($normalized['id'] ?? null) === null) {
                            unset($normalized['id']);
                        }
                        $rows[] = $normalized;
                    }
                    foreach (array_chunk($rows, 200) as $chunk) {
                        if ($chunk !== []) {
                            DB::table($table)->insert($chunk);
                        }
                    }
                    $counts[$table] = count($rows);
                }
                foreach ($deferredEstimateReferences as [$invoiceId, $estimateId]) {
                    DB::table('manual_invoices')->where('id', $invoiceId)
                        ->update(['source_estimate_id' => $estimateId]);
                }
                if (Schema::hasTable('users') && Schema::hasColumn('users', 'remember_token')) {
                    DB::table('users')->update(['remember_token' => null]);
                }
                // Mutasi DB dan pemasangan media harus berhasil bersama.
                // File lama dicadangkan sebelum ditimpa; bila pemasangan
                // atau update referensi gagal, pulihkan semuanya sebelum
                // transaksi DB dibatalkan.
                try {
                    $filesWritten = self::commitStagedFiles($stagedFiles, $journal);
                    $filePhaseSucceeded = true;
                } catch (\Throwable $e) {
                    try {
                        self::rollbackInstalledFiles($journal);
                    } catch (\Throwable $rollback) {
                        $rollbackFailed = true;
                        throw new \RuntimeException('Restore dibatalkan tetapi pemulihan file gagal. '
                            .'Cadangan pra-restore dan jurnal file dipertahankan; periksa sebelum mencoba lagi.', 0, $rollback);
                    }
                    throw $e;
                }
            });
        } catch (\Throwable $e) {
            // Koneksi DB dapat terputus saat COMMIT: jangan tebak
            // apakah commit telah terjadi dan jangan membuang jurnal.
            if ($filePhaseSucceeded || $rollbackFailed) {
                throw new \RuntimeException('Status restore tidak dapat dipastikan. Cadangan pra-restore '
                    .basename($preRestoreBackup).' dan jurnal file '
                    .($stagedFiles === [] ? '(tanpa media)' : basename(dirname($stagedFiles[0]['staged'])))
                    .' dipertahankan. '
                    .'Jangan ulangi restore sebelum operator memeriksa data dan file.', 0, $e);
            }
            self::discardStagedFiles($stagedFiles);
            throw $e;
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        self::discardStagedFiles($stagedFiles);
        // Titik ini database+file SUDAH ter-commit. Kegagalan
        // langkah pasca-commit (orphan sweep, cache, audit) tidak
        // boleh dilaporkan sebagai restore gagal — pengguna akan
        // mengulang restore destruktif yang sebenarnya sukses.
        // Catat sebagai peringatan di hasil + log.
        $warnings = [];
        try {
            self::deleteOrphanRestoredFiles($data);
        } catch (\Throwable $e) {
            $warnings[] = 'Pembersihan file yatim gagal: '.$e->getMessage();
            Log::warning('Restore: orphan sweep gagal', ['exception' => $e]);
        }
        try {
            // Token idempotency web (cache) tidak bisa dienumerasi:
            // naikkan versi namespace-nya supaya token lama tidak berlaku.
            Cache::forever(
                'idem:web:version',
                (int) Cache::get('idem:web:version', 1) + 1);
        } catch (\Throwable $e) {
            $warnings[] = 'Invalidasi token idempotency gagal: '.$e->getMessage();
            Log::warning('Restore: cache idempotency gagal', ['exception' => $e]);
        }
        $auditRecorded = true;
        try {
            AuditLog::record('backup.restored',
                'Backup dipulihkan dari '.basename($path).' ('.array_sum($counts).' baris, '
                .$filesWritten.' file). Backup pra-restore: '.basename($preRestoreBackup).'.',
                details: ['file' => basename($path), 'tables' => $counts, 'files' => $filesWritten,
                    'pre_restore_backup' => basename($preRestoreBackup)],
                strict: true);
        } catch (\Throwable $e) {
            $auditRecorded = false;
            $warnings[] = 'Restore BERHASIL tetapi audit log gagal dicatat: '.$e->getMessage();
            Log::error('Restore berhasil, audit log gagal', ['exception' => $e]);
        }

        return ['tables' => $counts, 'files' => $filesWritten,
            'pre_restore_backup' => basename($preRestoreBackup),
            'audit_recorded' => $auditRecorded, 'warnings' => $warnings];
    }

    /** Normalisasi identitas user: trim + huruf kecil ('' bila kosong). */
    private static function normalizeIdentity(mixed $value): string
    {
        return mb_strtolower(trim((string) ($value ?? '')));
    }

    /**
     * Password user saat ini yang dipertahankan untuk satu baris
     * user backup, atau null (password acak) bila tidak ada yang
     * cocok. Urutan: username ternormalisasi, lalu email
     * ternormalisasi, terakhir ID — dan ID hanya bila identitas
     * baris backup cocok dengan username/email user ber-ID itu.
     * ID semata tidak cukup: urutan ID antar instalasi bisa beda
     * dan password akan tertukar antar akun. Bila username dan
     * email menunjuk dua akun berbeda (identitas silang), tidak
     * ada password yang dipertahankan — ambigu, jangan menebak.
     *
     * @param  array<int,array{id:int,username:string,email:string,password:string}>  $existingUsers
     */
    private static function preservedPassword(
        array $existingUsers, string $username, string $email, mixed $id): ?string
    {
        $byUsername = null;
        $byEmail = null;
        foreach ($existingUsers as $existing) {
            if ($username !== '' && $existing['username'] === $username) {
                $byUsername = $existing;
            }
            if ($email !== '' && $existing['email'] === $email) {
                $byEmail = $existing;
            }
        }
        if ($byUsername !== null && $byEmail !== null
            && $byUsername['id'] !== $byEmail['id']) {
            return null;
        }
        $match = $byUsername ?? $byEmail;
        if ($match !== null) {
            return $match['password'];
        }
        if ($id !== null && $id !== '') {
            foreach ($existingUsers as $existing) {
                if ($existing['id'] === (int) $id
                    && (($username !== '' && $existing['username'] === $username)
                        || ($email !== '' && $existing['email'] === $email))) {
                    return $existing['password'];
                }
            }
        }

        return null;
    }

    /**
     * Validasi isi backup sebelum data lama disentuh: bentuk tabel
     * dan referensi antar-tabel Temple/invoice harus utuh.
     */
    /** Tabel inti yang wajib ada di backup; tabel modul baru boleh absen (backup lama). */
    private const CORE_TABLES = [
        'users', 'trips', 'participants', 'payments',
        'invoice_settings', 'invoice_signers',
    ];

    private static function assertRestoreDataValid(array $data): void
    {
        // Payload kosong/tidak lengkap tidak boleh mengosongkan DB.
        foreach (self::CORE_TABLES as $core) {
            if (! array_key_exists($core, $data)) {
                throw new \RuntimeException(
                    'Backup tidak lengkap: tabel inti '.$core.' tidak ada. Restore ditolak.');
            }
        }
        foreach (array_keys($data) as $table) {
            if (! array_key_exists($table, self::TABLES)) {
                throw new \RuntimeException('Backup berisi tabel tidak dikenal: '.$table.'. Restore ditolak.');
            }
        }
        if (! is_array($data['users']) || $data['users'] === []) {
            throw new \RuntimeException(
                'Backup tidak berisi user admin; restore akan mengunci semua orang keluar. Ditolak.');
        }
        self::assertUserRowsValid($data['users']);
        foreach ($data as $table => $rows) {
            if (! is_array($rows)) {
                throw new \RuntimeException('Isi backup tidak valid: tabel '.$table.' bukan daftar baris.');
            }
            $seenIds = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new \RuntimeException('Isi backup tidak valid: baris tabel '.$table.' rusak.');
                }
                foreach ($row as $column => $value) {
                    if ($value !== null && ! is_scalar($value)) {
                        throw new \RuntimeException(
                            'Isi backup tidak valid: '.$table.'.'.$column.' bukan nilai sederhana.');
                    }
                }
                if (array_key_exists('id', $row) && $row['id'] !== null) {
                    if (! is_int($row['id']) && ! (is_string($row['id']) && ctype_digit($row['id']))) {
                        throw new \RuntimeException('Isi backup tidak valid: id '.$table.' rusak.');
                    }
                    if (isset($seenIds[(int) $row['id']])) {
                        throw new \RuntimeException(
                            'Backup tidak konsisten: id '.$table.' #'.$row['id'].' duplikat.');
                    }
                    $seenIds[(int) $row['id']] = true;
                }
            }
        }
        $ids = fn (string $table) => collect($data[$table] ?? [])
            ->pluck('id')->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)->flip();
        $references = [
            // tabel => [kolom, tabel tujuan]
            'trip_tour_leaders' => [['trip_id', 'trips'], ['user_id', 'users'], ['assigned_by', 'users']],
            'tour_leader_reports' => [['trip_id', 'trips'], ['user_id', 'users']],
            'trip_expenses' => [['trip_id', 'trips'], ['user_id', 'users'], ['report_id', 'tour_leader_reports']],
            'participants' => [['trip_id', 'trips'], ['invoice_signer_id', 'invoice_signers']],
            'payments' => [['participant_id', 'participants']],
            'participant_histories' => [
                ['participant_id', 'participants'],
                ['from_trip_id', 'trips'], ['to_trip_id', 'trips'],
            ],
            'participant_notes' => [['participant_id', 'participants']],
            'admin_notifications' => [
                ['user_id', 'users'], ['trip_id', 'trips'],
                ['participant_id', 'participants'],
            ],
            'seat_maps' => [['trip_id', 'trips']],
            'seat_assignments' => [
                ['seat_map_id', 'seat_maps'], ['participant_id', 'participants'],
            ],
            'content_items' => [['content_idea_id', 'content_ideas']],
            'team_chat_groups' => [['creator_id', 'users']],
            'team_chat_members' => [['group_id', 'team_chat_groups'], ['user_id', 'users']],
            'team_chat_messages' => [['group_id', 'team_chat_groups'], ['sender_id', 'users']],
            'team_chat_snap_recipients' => [['message_id', 'team_chat_messages'], ['user_id', 'users']],
            'audit_logs' => [['user_id', 'users']],
            'estimates' => [['converted_invoice_id', 'manual_invoices'], ['signer_id', 'invoice_signers']],
            'estimate_items' => [['estimate_id', 'estimates']],
            'manual_invoices' => [['signer_id', 'invoice_signers'], ['source_estimate_id', 'estimates']],
            'manual_invoice_items' => [['manual_invoice_id', 'manual_invoices']],
            'purchase_order_items' => [['purchase_order_id', 'purchase_orders'], ['inventory_item_id', 'inventory_items']],
            'inventory_movements' => [['inventory_item_id', 'inventory_items'], ['purchase_order_id', 'purchase_orders']],
            'receipts' => [['manual_invoice_id', 'manual_invoices']],
            'vendor_prices' => [['updated_by', 'users']],
            'tour_packages' => [['created_by', 'users']],
            'tour_package_items' => [
                ['tour_package_id', 'tour_packages'], ['vendor_price_id', 'vendor_prices'],
            ],
            'ai_memories' => [['user_id', 'users'], ['tour_package_id', 'tour_packages']],
        ];
        foreach ($references as $table => $columns) {
            if (! array_key_exists($table, $data)) {
                continue;
            }
            foreach ($columns as [$column, $target]) {
                // Tabel tujuan tidak ada di backup lama = akan
                // dikosongkan saat restore, jadi referensi ke sana
                // harus kosong juga.
                $targetIds = $ids($target);
                foreach ($data[$table] as $row) {
                    $value = $row[$column] ?? null;
                    if ($value !== null && ! $targetIds->has((int) $value)) {
                        throw new \RuntimeException(
                            'Backup tidak konsisten: '.$table.'.'.$column
                            .' menunjuk '.$target.' #'.$value.' yang tidak ada di backup.');
                    }
                }
            }
        }
    }

    /**
     * Baris user backup: wajib punya identitas, unik, TANPA password
     * (payload tidak boleh menimpa password user existing), dan
     * minimal satu user cocok dengan user saat ini supaya password
     * yang dipertahankan membuat admin tetap bisa login (anti-lockout).
     */
    private static function assertUserRowsValid(array $users): void
    {
        $seen = ['id' => [], 'username' => [], 'email' => []];
        foreach ($users as $row) {
            if (! is_array($row)) {
                throw new \RuntimeException('Isi backup tidak valid: baris user rusak.');
            }
            if (array_key_exists('password', $row) || array_key_exists('remember_token', $row)) {
                throw new \RuntimeException(
                    'Backup berisi password/remember_token user; restore ditolak demi keamanan.');
            }
            if (empty($row['name']) || (empty($row['username']) && empty($row['email']))) {
                throw new \RuntimeException(
                    'Isi backup tidak valid: user tanpa nama/username/email.');
            }
            foreach (['id', 'username', 'email'] as $key) {
                $value = $row[$key] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                $normalized = $key === 'id' ? (string) (int) $value : self::normalizeIdentity($value);
                if (isset($seen[$key][$normalized])) {
                    throw new \RuntimeException('Backup tidak konsisten: '.$key.' user duplikat.');
                }
                $seen[$key][$normalized] = true;
            }
        }
        if (Schema::hasTable('users')) {
            $existing = DB::table('users')->get(['id', 'username', 'email']);
            if ($existing->isNotEmpty()) {
                // Anti-lockout harus sejalan dengan preservedPassword():
                // cocok ID semata tidak mempertahankan password apa
                // pun, jadi tidak dihitung sebagai kecocokan.
                $existingUsers = $existing->map(fn ($current) => [
                    'id' => (int) $current->id,
                    'username' => self::normalizeIdentity($current->username ?? null),
                    'email' => self::normalizeIdentity($current->email ?? null),
                    'password' => 'x',
                ])->all();
                $matches = false;
                foreach ($users as $row) {
                    if (self::preservedPassword(
                        $existingUsers,
                        self::normalizeIdentity($row['username'] ?? null),
                        self::normalizeIdentity($row['email'] ?? null),
                        $row['id'] ?? null) !== null) {
                        $matches = true;
                        break;
                    }
                }
                if (! $matches) {
                    throw new \RuntimeException(
                        'Tidak ada user backup yang cocok dengan admin saat ini; '
                        .'restore akan mengunci semua orang keluar (password tidak ikut backup). Ditolak.');
                }
            }
        }
    }

    /**
     * Validasi + staging file backup sebelum DB disentuh.
     * Whitelist ekstensi gambar, path tanpa traversal/backslash,
     * tujuan unik (anti-collision), checksum wajib cocok, isi
     * benar-benar gambar sesuai ekstensi. Subfolder di bawah
     * folder upload DIPERTAHANKAN (images/trips/sub/foto.jpg
     * kembali ke sub/foto.jpg): meratakannya ke basename membuat
     * referensi path di data hasil restore menunjuk file yang
     * tidak ada, dan dua foto se-nama di subfolder berbeda
     * bertabrakan. Traversal tetap ditolak per segmen.
     *
     * @return array<int,array{target:string,staged:string,signature_from:?string,signature_to:?string}>
     */
    private static function stageRestoreFiles(array $files): array
    {
        $allowedExt = self::IMAGE_MIME_BY_EXT;
        $staged = [];
        $seenTargets = [];
        $totalBytes = 0;
        $stageDir = self::directory().'/.restore-stage-'.Str::lower(Str::random(8));
        try {
            foreach ($files as $file) {
                if (! is_array($file)) {
                    throw new \RuntimeException('Isi backup tidak valid: entri file rusak.');
                }
                $path = (string) ($file['path'] ?? '');
                $kind = (string) ($file['kind'] ?? '');
                if ($path === '' || str_contains($path, '..') || str_contains($path, '\\')
                    || str_starts_with($path, '/') || str_contains($path, "\0")) {
                    throw new \RuntimeException('Path file backup tidak aman: '.$path);
                }
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if (! isset($allowedExt[$ext])) {
                    throw new \RuntimeException(
                        'Ekstensi file backup tidak diizinkan: '.$path.' (hanya jpg/png/webp).');
                }
                $base = basename($path);
                if ($base === '' || $base !== basename(str_replace('\\', '/', $path))) {
                    throw new \RuntimeException('Nama file backup tidak aman: '.$path);
                }
                $signatureFrom = null;
                $signatureTo = null;
                $relative = null;
                $target = null;
                if ($kind === 'trip_photo'
                    && ($relative = self::relativeAfterPrefix($path, 'images/trips/')) !== null) {
                    $target = public_path('images/trips/'.$relative);
                } elseif ($kind === 'user_avatar'
                    && ($relative = self::avatarRelative($path)) !== null) {
                    $target = public_path('images/foto-tour-leader/'.$relative);
                } elseif ($kind === 'guidebook_photo'
                    && ($relative = self::relativeAfterPrefix($path, 'images/guidebooks/')) !== null) {
                    $target = public_path('images/guidebooks/'.$relative);
                } elseif ($kind === 'expense_receipt'
                    && ($relative = TripExpense::receiptFilename($path)) !== null) {
                    $target = storage_path('app/private/receipts/'.$relative);
                } elseif ($kind === 'package_promo'
                    && ($relative = self::relativeAfterPrefix($path, 'package-media/')) !== null) {
                    $target = storage_path('app/private/package-media/'.$relative);
                } elseif ($kind === 'signature'
                    && ($relative = self::relativeAfterPrefix($path, 'private/signatures/')) !== null) {
                    $target = storage_path('app/private/signatures/'.$relative);
                } elseif ($kind === 'signature'
                    && ($relative = self::relativeAfterPrefix($path, 'images/signatures/')) !== null) {
                    // TTD lama di public/ dipindah ke privat,
                    // subfoldernya dipertahankan; referensi data
                    // diperbarui di commitStagedFiles().
                    $target = storage_path('app/private/signatures/'.$relative);
                    $signatureFrom = $path;
                    $signatureTo = 'private/signatures/'.$relative;
                }
                if ($target === null) {
                    throw new \RuntimeException('Jenis/path file backup tidak dikenal: '.$path);
                }
                if (isset($seenTargets[$target])) {
                    throw new \RuntimeException(
                        'Dua file backup bertabrakan di tujuan yang sama: '.$path.'. Restore ditolak.');
                }
                $seenTargets[$target] = true;
                // Perkiraan ukuran hasil decode dicek SEBELUM
                // base64_decode mengalokasikan isinya: file raksasa
                // ditolak tanpa pernah dimuat utuh ke memori.
                $encoded = (string) ($file['content_base64'] ?? '');
                $approxBytes = intdiv(strlen($encoded) * 3, 4);
                if ($approxBytes > self::MAX_FILE_BYTES + 3
                    || $totalBytes + $approxBytes > self::MAX_TOTAL_FILE_BYTES + 3) {
                    throw new \RuntimeException(
                        'File backup terlalu besar: '.$path.' (batas '
                        .(self::MAX_FILE_BYTES / 1048576).' MB per file, total '
                        .(self::MAX_TOTAL_FILE_BYTES / 1048576).' MB).');
                }
                $bytes = base64_decode($encoded, true);
                unset($encoded);
                if ($bytes === false || $bytes === '') {
                    throw new \RuntimeException('Isi file backup rusak: '.$path);
                }
                $totalBytes += strlen($bytes);
                if (strlen($bytes) > self::MAX_FILE_BYTES
                    || $totalBytes > self::MAX_TOTAL_FILE_BYTES) {
                    throw new \RuntimeException('File backup terlalu besar: '.$path);
                }
                if (empty($file['sha256'])
                    || ! hash_equals((string) $file['sha256'], hash('sha256', $bytes))) {
                    throw new \RuntimeException('Checksum file backup tidak cocok: '.$path);
                }
                $info = @getimagesizefromstring($bytes);
                if ($info === false || ($info['mime'] ?? null) !== $allowedExt[$ext]) {
                    throw new \RuntimeException('File backup bukan gambar valid sesuai ekstensinya: '.$path);
                }
                File::ensureDirectoryExists($stageDir, 0700);
                $stagedPath = $stageDir.'/'.count($staged).'-'.$base;
                if (file_put_contents($stagedPath, $bytes) === false) {
                    throw new \RuntimeException('Gagal menyiapkan file restore: '.$path);
                }
                unset($bytes);
                $staged[] = [
                    'path' => $path,
                    'target' => $target, 'staged' => $stagedPath,
                    'signature_from' => $signatureFrom, 'signature_to' => $signatureTo,
                ];
            }
        } catch (\Throwable $e) {
            self::discardStagedFiles($staged);
            if (is_dir($stageDir)) {
                File::deleteDirectory($stageDir);
            }
            throw $e;
        }

        return $staged;
    }

    /** Cek konflik target (termasuk direktori/symlink) sebelum DB diubah. */
    private static function validateRestoreTargets(array $staged): void
    {
        foreach ($staged as $file) {
            $target = $file['target'];
            if (is_link($target) || (file_exists($target) && ! is_file($target))) {
                throw new \RuntimeException('Tujuan file restore bukan file biasa: '.basename($target).'.');
            }
            $directory = dirname($target);
            while (! is_dir($directory)) {
                if (file_exists($directory) || is_link($directory)) {
                    throw new \RuntimeException('Folder restore tidak valid: '.basename($directory).'.');
                }
                $parent = dirname($directory);
                if ($parent === $directory) {
                    throw new \RuntimeException('Folder tujuan restore tidak tersedia.');
                }
                $directory = $parent;
            }
            // Tolak symlink pada semua direktori tujuan sampai root.
            for ($parent = dirname($target); $parent !== dirname($parent); $parent = dirname($parent)) {
                if (is_link($parent)) {
                    throw new \RuntimeException('Folder restore tidak boleh berupa symlink.');
                }
            }
            if (! is_writable($directory)) {
                throw new \RuntimeException('Folder tujuan restore tidak dapat ditulis.');
            }
        }
    }

    /** Copy to a temporary sibling and rename atomically on the target filesystem. */
    private static function installRestoreFile(string $source, string $target): void
    {
        File::ensureDirectoryExists(dirname($target));
        $tmp = tempnam(dirname($target), '.restore-');
        if ($tmp === false) {
            throw new \RuntimeException('Gagal menyiapkan file di folder tujuan restore.');
        }
        try {
            if (dirname($tmp) !== dirname($target)
                || ! copy($source, $tmp)
                || ! chmod($tmp, str_starts_with($target, public_path().DIRECTORY_SEPARATOR) ? 0644 : 0600)
                || ! hash_equals(hash_file('sha256', $source), hash_file('sha256', $tmp))
                || ! rename($tmp, $target)) {
                throw new \RuntimeException('Gagal menulis file restore: '.basename($target).'.');
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /** Pemasangan file dan update referensi hanya di dalam transaksi DB. */
    private static function commitStagedFiles(array $staged, array &$journal): int
    {
        self::validateRestoreTargets($staged);
        $written = 0;
        foreach ($staged as $file) {
            $target = $file['target'];
            $previous = null;
            if (is_file($target)) {
                // Simpan file sebelum ditimpa dalam staging privat.
                $previous = $file['staged'].'.previous';
                if (! copy($target, $previous)
                    || ! chmod($previous, 0600)
                    || ! hash_equals(hash_file('sha256', $target), hash_file('sha256', $previous))) {
                    throw new \RuntimeException('Gagal mencadangkan file sebelum restore.');
                }
            }
            // Jurnal di memori hanya untuk proses hidup; pre-backup
            // dan salinan .previous tetap ada bila proses putus.
            $entry = ['target' => $target, 'previous' => $previous];
            $journal[] = $entry;
            // Write recovery mapping before publishing a file. The
            // directory is private and remains on uncertain commit.
            $journalPath = dirname($file['staged']).'/journal.json';
            if (file_put_contents($journalPath, json_encode($journal, JSON_THROW_ON_ERROR), LOCK_EX) === false
                || ! chmod($journalPath, 0600)) {
                throw new \RuntimeException('Gagal menyimpan jurnal pemulihan file.');
            }
            self::installRestoreFile($file['staged'], $target);
            $written++;
            if ($file['signature_from']) {
                foreach (['invoice_signers' => 'signature_path',
                    'participants' => 'invoice_signature_path',
                    'manual_invoices' => 'signer_signature_path',
                    'estimates' => 'signer_signature_path'] as $table => $column) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                        DB::table($table)
                            ->where($column, $file['signature_from'])
                            ->update([$column => $file['signature_to']]);
                    }
                }
            }
        }

        return $written;
    }

    private static function rollbackInstalledFiles(array $journal): void
    {
        // Pulihkan sebanyak mungkin; satu file yang gagal tidak
        // boleh menghalangi pengembalian file lainnya.
        $errors = [];
        foreach (array_reverse($journal) as $entry) {
            try {
                if ($entry['previous'] !== null) {
                    self::installRestoreFile($entry['previous'], $entry['target']);
                } elseif (is_file($entry['target']) && ! unlink($entry['target'])) {
                    throw new \RuntimeException('Gagal menghapus file restore baru.');
                }
            } catch (\Throwable $e) {
                $errors[] = basename($entry['target']);
            }
        }
        if ($errors !== []) {
            throw new \RuntimeException('Gagal mengembalikan '.count($errors).' file; jurnal dipertahankan.');
        }
    }

    private static function discardStagedFiles(array $staged): void
    {
        foreach ($staged as $file) {
            @unlink($file['staged']);
        }
        if ($staged !== []) {
            File::deleteDirectory(dirname($staged[0]['staged']));
        }
    }

    /**
     * Hapus foto trip/buku panduan/TTD lama yang tidak dirujuk data
     * hasil restore (orphan), hanya di folder upload aplikasi +
     * ekstensi gambar. Backup lama tanpa tabel guidebooks berarti
     * buku panduan memang dikosongkan, fotonya ikut dibersihkan
     * supaya keadaan hasil restore satu titik waktu.
     */
    private static function deleteOrphanRestoredFiles(array $data): void
    {
        // Yang dipertahankan dikenali dari path relatif terhadap
        // folder upload-nya, subfolder termasuk: foto
        // images/trips/sub/foto.jpg tidak melindungi yatim
        // images/trips/foto.jpg yang se-nama, dan sebaliknya.
        $referencedPhotos = [];
        foreach ($data['trips'] ?? [] as $trip) {
            $relative = is_string($trip['photo_path'] ?? null)
                ? self::relativeAfterPrefix($trip['photo_path'], 'images/trips/')
                : null;
            if ($relative !== null) {
                $referencedPhotos[$relative] = true;
            }
        }
        $referencedGuidebookPhotos = [];
        foreach ($data['guidebooks'] ?? [] as $guidebook) {
            foreach (self::guidebookPhotoPaths($guidebook['content'] ?? null) as $path) {
                $relative = self::relativeAfterPrefix($path, 'images/guidebooks/');
                if ($relative !== null) {
                    $referencedGuidebookPhotos[$relative] = true;
                }
            }
        }
        $referencedSignatures = [];
        $signaturePaths = [];
        foreach ($data['invoice_signers'] ?? [] as $signer) {
            $signaturePaths[] = $signer['signature_path'] ?? null;
        }
        // Snapshot TTD invoice lama juga merujuk file yang sama.
        foreach (['participants' => 'invoice_signature_path',
            'manual_invoices' => 'signer_signature_path',
            'estimates' => 'signer_signature_path'] as $table => $column) {
            foreach ($data[$table] ?? [] as $row) {
                $signaturePaths[] = $row[$column] ?? null;
            }
        }
        foreach ($signaturePaths as $path) {
            if (! is_string($path)) {
                continue;
            }
            // Path lama images/signatures/... hasil restore tinggal
            // di private/signatures/... dengan subfolder yang sama.
            $relative = self::relativeAfterPrefix($path, 'private/signatures/')
                ?? self::relativeAfterPrefix($path, 'images/signatures/');
            if ($relative !== null) {
                $referencedSignatures[$relative] = true;
            }
        }
        $sweep = function (string $dir, array $keep) {
            if (! is_dir($dir)) {
                return;
            }
            foreach (File::allFiles($dir) as $file) {
                $relative = str_replace(
                    DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
                if (! isset($keep[$relative])
                    && in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    @unlink($file->getPathname());
                }
            }
        };
        $referencedPromos = [];
        foreach ($data['tour_packages'] ?? [] as $package) {
            $relative = is_string($package['promo_image_path'] ?? null)
                ? self::relativeAfterPrefix($package['promo_image_path'], 'package-media/')
                : null;
            if ($relative !== null) {
                $referencedPromos[$relative] = true;
            }
        }
        $sweep(public_path('images/trips'), $referencedPhotos);
        $sweep(public_path('images/guidebooks'), $referencedGuidebookPhotos);
        $sweep(storage_path('app/private/signatures'), $referencedSignatures);
        $sweep(storage_path('app/private/package-media'), $referencedPromos);
        $sweep(storage_path('app/public/package-media'), $referencedPromos);
    }

    /** Verifikasi checksum file backup terhadap file .sha256 pendamping. */
    public static function verify(string $path): bool
    {
        if (! is_file($path) || ! is_file($path.'.sha256')) {
            return false; // tanpa checksum = tidak terverifikasi
        }
        $expected = trim(explode(' ', trim(File::get($path.'.sha256')))[0] ?? '');
        if ($expected === '' || ! hash_equals($expected, hash_file('sha256', $path))) {
            return false;
        }
        // Metadata pendamping (bila ada) harus sepakat soal checksum.
        if (is_file($path.'.meta.json')) {
            $meta = json_decode(File::get($path.'.meta.json'), true);
            if (is_array($meta) && ! empty($meta['sha256'])
                && ! hash_equals((string) $meta['sha256'], $expected)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Retensi: 12 backup terbaru + backup terbaru tiap hari selama
     * 30 hari terakhir. Membuat banyak backup dalam satu hari tidak
     * bisa menggeser keluar backup hari-hari sebelumnya.
     */
    public static function prune(int $keep = 12, array $protect = []): void
    {
        if (! File::exists(self::directory())) {
            return;
        }
        $backups = collect(File::files(self::directory()))
            ->reject(fn ($f) => self::isSidecarOrTemp($f->getFilename()))
            ->sortByDesc(fn ($f) => $f->getMTime())->values();
        $keepPaths = $backups->take($keep)->map(fn ($f) => $f->getPathname())->all();
        // Backup parsial harian tidak boleh menggeser dua cadangan
        // lengkap terakhir (checksum cocok). Dry-run tetap diperlukan.
        $protectedComplete = 0;
        foreach ($backups as $backup) {
            if (self::completeMetadata($backup->getPathname()) === true && self::verify($backup->getPathname())) {
                $keepPaths[] = $backup->getPathname();
                if (++$protectedComplete === 2) {
                    break;
                }
            }
        }
        // File yang sedang di-restore tidak boleh ter-prune oleh
        // pembuatan backup pra-restore.
        foreach ($protect as $protected) {
            $keepPaths[] = $protected;
            $real = realpath($protected);
            if ($real !== false) {
                $keepPaths[] = $real;
            }
        }
        $seenDays = [];
        $cutoff = now()->subDays(30)->timestamp;
        foreach ($backups as $f) {
            if ($f->getMTime() < $cutoff) {
                continue;
            }
            $day = date('Y-m-d', $f->getMTime());
            if (! isset($seenDays[$day])) {
                $seenDays[$day] = true;
                $keepPaths[] = $f->getPathname();
            }
        }
        foreach ($backups as $f) {
            if (! in_array($f->getPathname(), $keepPaths, true)) {
                File::delete([$f->getPathname(), $f->getPathname().'.sha256', $f->getPathname().'.meta.json']);
            }
        }
        // File sementara backup yang gagal tidak ikut daftar/retensi;
        // bersihkan yang sudah lebih dari sehari.
        foreach (File::files(self::directory()) as $f) {
            if (str_contains($f->getFilename(), '.tmp-')
                && $f->getMTime() < now()->subDay()->timestamp) {
                @unlink($f->getPathname());
            }
        }
        foreach (File::directories(self::directory()) as $dir) {
            if (str_starts_with(basename($dir), '.restore-stage-')
                && filemtime($dir) < now()->subDay()->timestamp) {
                File::deleteDirectory($dir);
            }
        }
    }

    private static function isSidecarOrTemp(string $name): bool
    {
        return str_ends_with($name, '.sha256')
            || str_ends_with($name, '.meta.json')
            || str_contains($name, '.tmp-')
            || str_starts_with($name, '.');
    }

    private static function completeMetadata(string $path): ?bool
    {
        if (! is_file($path.'.meta.json')) {
            return null;
        }
        $meta = json_decode(File::get($path.'.meta.json'), true);
        if (! is_array($meta) || ! is_array($meta['missing_files'] ?? null)
            || ! is_array($meta['skipped_tables'] ?? null)) {
            return null;
        }

        return $meta['missing_files'] === [] && $meta['skipped_tables'] === [];
    }

    /** Kandidat terbaru yang tercatat lengkap dan checksum cocok. Dry-run tetap wajib. */
    public static function latestComplete(): ?string
    {
        foreach (self::list() as $backup) {
            $path = self::directory().'/'.$backup['name'];
            if ($backup['complete'] === true && self::verify($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function list(): array
    {
        if (! File::exists(self::directory())) {
            return [];
        }

        return collect(File::files(self::directory()))
            ->reject(fn ($f) => self::isSidecarOrTemp($f->getFilename()))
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
                    'modified_at_epoch' => $f->getMTime(),
                    'sha256' => $meta['sha256'] ?? null,
                    'format' => $meta['format'] ?? pathinfo($f->getFilename(), PATHINFO_EXTENSION),
                    'encrypted' => (bool) ($meta['encrypted'] ?? str_ends_with($f->getFilename(), '.enc')),
                    'complete' => self::completeMetadata($f->getPathname()),
                    'missing_files_count' => is_array($meta['missing_files'] ?? null) ? count($meta['missing_files']) : null,
                ];
            })->values()->all();
    }
}
