<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use App\Support\SecureImageUpload;
use Illuminate\Support\Facades\URL;

/**
 * Profil penanda tangan invoice (nama + gambar TTD), bisa di-custom admin:
 * upload PNG transparan tanda tangan sendiri, simpan sebagai profil
 * (mis. Syifa Indah, admin lain), lalu dipilih saat menerbitkan invoice.
 */
class InvoiceSigner extends Model
{
    protected $fillable = ['name', 'signature_path', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    /** Profil default bawaan: Syifa Indah + TTD dari contoh invoice asli. */
    public static function ensureDefault(): static
    {
        return \Illuminate\Support\Facades\DB::transaction(function () {
            $default = static::where('is_default', true)->lockForUpdate()->first();
            if ($default) {
                return $default;
            }
            $syifa = static::firstOrCreate(
                ['name' => 'Syifa Indah'],
                ['signature_path' => 'private-default/tanda-tangan-syifa.jpg']
            );
            // Path lama yang publik diarahkan ke berkas privat bawaan.
            if ($syifa->signature_path === 'images/tanda-tangan-syifa.jpg') {
                $syifa->update(['signature_path' => 'private-default/tanda-tangan-syifa.jpg']);
            }
            static::where('id', '!=', $syifa->id)->update(['is_default' => false]);
            $syifa->update(['is_default' => true]);

            return $syifa;
        });
    }

    public static function defaultSigner(): static
    {
        return static::ensureDefault();
    }

    /**
     * Satu-satunya aturan memilih penanda tangan invoice (dipakai
     * invoice peserta & Invoice Lanjutan): profil tersimpan menang
     * bila nama manual kosong/sama dengan profil; nama manual yang
     * beda melepas profil supaya TTD orang lain tidak ikut tercetak.
     * Mengembalikan snapshot [id, name, signature_path], atau null
     * bila tidak ada pilihan (penanda tangan lama dipertahankan).
     *
     * @return array{id:?int,name:string,signature_path:?string}|null
     */
    public static function resolveSelection(?int $signerId, ?string $manualName): ?array
    {
        $manualName = $manualName !== null ? trim($manualName) : null;
        if ($signerId) {
            $profile = static::findOrFail($signerId);
            if ($manualName === null || $manualName === '' || $manualName === $profile->name) {
                return ['id' => $profile->id, 'name' => $profile->name,
                    'signature_path' => $profile->signature_path];
            }
        }
        if ($manualName !== null && $manualName !== '') {
            return ['id' => null, 'name' => $manualName, 'signature_path' => null];
        }

        return null;
    }

    /** Nama penanda tangan bawaan bila invoice belum memilih profil. */
    public static function fallbackName(): string
    {
        // Tanpa menulis: profil default dibaca saja, tidak dibuat di
        // sini. Di-memo per request supaya daftar invoice tidak N+1.
        static $name = null;

        return $name ??= static::where('is_default', true)->value('name')
            ?: InvoiceSetting::query()->value('signer_name')
            ?: 'Syifa Indah';
    }

    public function makeDefault(): void
    {
        // Atomik: tidak ada jendela tanpa/dua default, dan nama di
        // pengaturan invoice berubah dalam transaksi yang sama.
        \Illuminate\Support\Facades\DB::transaction(function () {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            static::where('id', '!=', $locked->id)->update(['is_default' => false]);
            $locked->update(['is_default' => true]);
            InvoiceSetting::current()->update(['signer_name' => $locked->name]);
            $this->forceFill($locked->getAttributes());
        });
    }

    /**
     * Signed URL untuk snapshot path TTD invoice lama. File wajib
     * ada; path di luar whitelist tidak pernah disajikan.
     */
    public static function signatureUrlForPath(?string $path, ?int $signerId = null): ?string
    {
        if (! $path) {
            return null;
        }
        $probe = new static(['signature_path' => $path]);
        if ($probe->privateSignatureFile() === null) {
            return null;
        }
        if ($signerId) {
            return URL::temporarySignedRoute(
                'invoice-signers.signature', now()->addDays(30),
                ['signer' => $signerId, 'snapshot' => $path]);
        }
        // Profil sudah dihapus: snapshot tetap disajikan lewat
        // route signed khusus (path tidak bisa diubah klien).
        return URL::temporarySignedRoute(
            'invoice-signers.signature-snapshot', now()->addDays(30),
            ['snapshot' => $path]);
    }

    /**
     * URL gambar TTD. Upload baru disimpan PRIVAT di
     * storage/app/private/signatures/ dan disajikan lewat route
     * bertanda tangan sementara (7 hari) supaya invoice print di web
     * maupun aplikasi Flutter tetap bisa memuatnya tanpa file-nya
     * bisa diakses publik selamanya. TTD bawaan Syifa juga privat:
     * berkasnya di resources/private (di luar docroot) dan hanya
     * disajikan lewat signed URL yang sama.
     */
    public function signatureUrl(): ?string
    {
        if (! $this->signature_path) {
            return null;
        }
        if (str_starts_with($this->signature_path, 'private/signatures/')
            || str_starts_with($this->signature_path, 'private-default/')
            || $this->signature_path === 'images/tanda-tangan-syifa.jpg'
            || str_starts_with($this->signature_path, 'images/signatures/')) {
            // File hilang (mis. TTD bawaan belum terpasang di server)
            // = null, bukan signed URL yang 404 jadi gambar rusak.
            if ($this->privateSignatureFile() === null) {
                return null;
            }

            return URL::temporarySignedRoute('invoice-signers.signature', now()->addDays(30), ['signer' => $this->id]);
        }

        return null;
    }

    /** Path absolut file TTD privat, atau null bila tidak ada. */
    public function privateSignatureFile(): ?string
    {
        if (! $this->signature_path) {
            return null;
        }
        if (str_starts_with($this->signature_path, 'private/signatures/')) {
            $full = storage_path('app/'.str_replace('/', DIRECTORY_SEPARATOR, $this->signature_path));
        } elseif (str_starts_with($this->signature_path, 'private-default/')
            || $this->signature_path === 'images/tanda-tangan-syifa.jpg') {
            $full = resource_path('private/tanda-tangan-syifa.jpg');
        } elseif (str_starts_with($this->signature_path, 'images/signatures/')) {
            // Upload lama di public/: tetap disajikan lewat signed URL
            // (file fisik lama sebaiknya dipindah admin ke privat).
            $full = public_path($this->signature_path);
        } else {
            return null;
        }

        return is_file($full) ? $full : null;
    }

    /**
     * Simpan upload gambar TTD ke storage privat. Ekstensi akhir dari
     * MIME server (isi file), bukan nama file klien; nama acak.
     */
    public static function storeSignature(UploadedFile $file): string
    {
        return 'private/signatures/'.SecureImageUpload::store(
            $file, storage_path('app/private/signatures'), 'signature'
        );
    }

    /**
     * Hapus file TTD upload-an (file bawaan Syifa tidak dihapus).
     * File yang masih dirujuk snapshot invoice lama dipertahankan.
     */
    public function deleteSignatureFile(?string $path = null): void
    {
        $path ??= $this->signature_path;
        if (! $path || self::pathStillReferenced($path)) {
            return;
        }
        if (str_starts_with($path, 'private/signatures/')) {
            $full = storage_path('app/'.str_replace('/', DIRECTORY_SEPARATOR, $path));
        } elseif (str_starts_with($path, 'images/signatures/')) {
            $full = public_path($path);
        } else {
            return; // file bawaan, jangan dihapus
        }
        if (is_file($full)) {
            @unlink($full);
        }
    }

    private static function pathStillReferenced(string $path): bool
    {
        foreach (['participants' => 'invoice_signature_path',
            'manual_invoices' => 'signer_signature_path',
            'estimates' => 'signer_signature_path'] as $table => $column) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)
                && \Illuminate\Support\Facades\Schema::hasColumn($table, $column)
                && \Illuminate\Support\Facades\DB::table($table)->where($column, $path)->exists()) {
                return true;
            }
        }

        return false;
    }
}
