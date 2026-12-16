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
        $default = static::where('is_default', true)->first();
        if ($default) {
            return $default;
        }
        $syifa = static::firstOrCreate(
            ['name' => 'Syifa Indah'],
            ['signature_path' => 'images/tanda-tangan-syifa.jpg']
        );
        $syifa->update(['is_default' => true]);
        return $syifa;
    }

    public static function defaultSigner(): static
    {
        return static::ensureDefault();
    }

    public function makeDefault(): void
    {
        static::where('id', '!=', $this->id)->update(['is_default' => false]);
        $this->update(['is_default' => true]);
        // Nama penanda tangan default di pengaturan invoice ikut profil ini.
        InvoiceSetting::current()->update(['signer_name' => $this->name]);
    }

    /**
     * URL gambar TTD. Upload baru disimpan PRIVAT di
     * storage/app/private/signatures/ dan disajikan lewat route
     * bertanda tangan sementara (7 hari) supaya invoice print di web
     * maupun aplikasi Flutter tetap bisa memuatnya tanpa file-nya
     * bisa diakses publik selamanya. File lama di public/images/
     * (termasuk TTD bawaan Syifa) tetap tampil seperti sebelumnya.
     */
    public function signatureUrl(): ?string
    {
        if (! $this->signature_path) {
            return null;
        }
        if (str_starts_with($this->signature_path, 'private/signatures/')) {
            return URL::temporarySignedRoute('invoice-signers.signature', now()->addDays(7), ['signer' => $this->id]);
        }

        return asset($this->signature_path);
    }

    /** Path absolut file TTD privat, atau null bila bukan file privat. */
    public function privateSignatureFile(): ?string
    {
        if (! $this->signature_path || ! str_starts_with($this->signature_path, 'private/signatures/')) {
            return null;
        }
        $full = storage_path('app/'.str_replace('/', DIRECTORY_SEPARATOR, $this->signature_path));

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

    /** Hapus file TTD upload-an (file bawaan Syifa tidak dihapus). */
    public function deleteSignatureFile(): void
    {
        if (! $this->signature_path) {
            return;
        }
        if (str_starts_with($this->signature_path, 'private/signatures/')) {
            $full = storage_path('app/'.str_replace('/', DIRECTORY_SEPARATOR, $this->signature_path));
        } elseif (str_starts_with($this->signature_path, 'images/signatures/')) {
            $full = public_path($this->signature_path);
        } else {
            return; // file bawaan, jangan dihapus
        }
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
